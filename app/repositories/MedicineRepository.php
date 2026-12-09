<?php

namespace app\repositories;

use PDO;
use RuntimeException;
use Throwable;

class MedicineRepository
{

    private PDO $pdo;

    private const FORM_FILTERS = [
        'comprime' => ['label' => 'Comprimés', 'pattern' => '%comprimé%'],
        'gelule' => ['label' => 'Gélules', 'pattern' => '%gélule%'],
        'sirop' => ['label' => 'Sirops', 'pattern' => '%sirop%'],
        'injectable' => ['label' => 'Solutions injectables', 'pattern' => '%injectable%'],
        'suppositoire' => ['label' => 'Suppositoires', 'pattern' => '%suppositoire%'],
        'creme' => ['label' => 'Crèmes', 'pattern' => '%crème%'],
        'pommade' => ['label' => 'Pommades', 'pattern' => '%pommade%'],
        'collyre' => ['label' => 'Collyres', 'pattern' => '%collyre%'],
    ];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function fields(bool $editing): array
    {
        return [
            ['name' => 'code', 'label' => 'Code unique', 'type' => 'text', 'required' => true],
            ['name' => 'name', 'label' => 'Nom commercial', 'type' => 'text', 'required' => true],
            ['name' => 'category', 'label' => 'Catégorie', 'type' => 'text', 'required' => false],
            ['name' => 'active_ingredient', 'label' => 'Principe actif', 'type' => 'text', 'required' => false],
            ['name' => 'strength', 'label' => 'Dosage / concentration', 'type' => 'text', 'required' => false],
            ['name' => 'dosage_form', 'label' => 'Forme (comprimé, sirop…)', 'type' => 'text', 'required' => true],
            ['name' => 'base_unit', 'label' => 'Unité de base (comprimé, flacon…)', 'type' => 'text', 'required' => true, 'readonly' => $editing],
            ['name' => 'alert_threshold', 'label' => 'Seuil d’alerte du stock', 'type' => 'number', 'required' => false, 'default' => '0'],
        ];
    }

    public function getFormFilters(): array
    {
        $options = [];

        foreach (self::FORM_FILTERS as $key => $filter) {
            $options[$key] = $filter['label'];
        }

        return $options;
    }

    private function buildFilters(
        string $q,
        string $category,
        string $form,
        string $prescription,
        ?int $minPrice,
        ?int $maxPrice
    ): array {
        $conditions = ['m.deleted_at IS NULL'];
        $params = [];

        if ($q !== '') {
            $like = '%' . $q . '%';
            $conditions[] = "(
                m.name LIKE :name_q
                OR m.code LIKE :code_q
                OR m.active_ingredient LIKE :ingredient_q
                OR m.strength LIKE :strength_q
            )";
            $params[':name_q'] = $like;
            $params[':code_q'] = $like;
            $params[':ingredient_q'] = $like;
            $params[':strength_q'] = $like;
        }

        if ($category !== '') {
            $conditions[] = 'c.name = :category';
            $params[':category'] = $category;
        }

        if (isset(self::FORM_FILTERS[$form])) {
            $conditions[] = 'm.dosage_form LIKE :form COLLATE NOCASE';
            $params[':form'] = self::FORM_FILTERS[$form]['pattern'];
        }

        if ($prescription === 'oui' || $prescription === 'non') {
            $conditions[] = 'm.prescription_required = :prescription';
            $params[':prescription'] = $prescription === 'oui' ? 1 : 0;
        }

        $priceSql = '(
            SELECT MIN(p.price_ar)
            FROM medicine_packagings p
            WHERE p.medicine_id = m.id AND p.is_active = 1
        )';

        if ($minPrice !== null) {
            $conditions[] = "$priceSql >= :min_price";
            $params[':min_price'] = $minPrice;
        }

        if ($maxPrice !== null) {
            $conditions[] = "$priceSql <= :max_price";
            $params[':max_price'] = $maxPrice;
        }

        return [
            $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '',
            $params,
        ];
    }

    public function getCategories(): array
    {
        $stmt = $this->pdo->query(
            'SELECT name FROM categories ORDER BY name COLLATE NOCASE'
        );

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function create(
        array $medicine,
        array $packagings,
        int $openingStock,
        int $createdBy
    ): int {
        $this->pdo->beginTransaction();

        try {
            $categoryId = $this->categoryId($medicine['category']);

            $stmt = $this->pdo->prepare(
                'INSERT INTO medicines (
                    code,
                    name,
                    active_ingredient,
                    strength,
                    dosage_form,
                    prescription_required,
                    base_unit,
                    category_id,
                    alert_threshold
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            $stmt->execute([
                $medicine['code'],
                $medicine['name'],
                $medicine['active_ingredient'],
                $medicine['strength'],
                $medicine['dosage_form'],
                $medicine['prescription_required'],
                $medicine['base_unit'],
                $categoryId,
                $medicine['alert_threshold'],
            ]);

            $medicineId = (int) $this->pdo->lastInsertId();

            $this->savePackagings($medicineId, $packagings);

            if ($openingStock > 0) {
                $stmt = $this->pdo->prepare(
                    "INSERT INTO stock_movements
                        (medicine_id, kind, quantity_base, note, created_by)
                    VALUES (?, 'opening', ?, 'Stock initial saisi manuellement', ?)"
                );

                $stmt->execute([$medicineId, $openingStock, $createdBy]);
            }

            $this->pdo->commit();

            return $medicineId;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $error;
        }
    }

    private function savePackagings(int $medicineId, array $packagings): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO medicine_packagings
                (medicine_id, label, units_per_pack, price_ar, is_active)
            VALUES (?, ?, ?, ?, 1)'
        );

        foreach ($packagings as $packaging) {
            $stmt->execute([
                $medicineId,
                $packaging['label'],
                $packaging['units_per_pack'],
                $packaging['price_ar'],
            ]);
        }
    }

    public function countMedicines(
        string $q,
        string $category = '',
        string $form = '',
        string $prescription = '',
        ?int $minPrice = null,
        ?int $maxPrice = null
    ): int {
        [$where, $params] = $this->buildFilters(
            $q,
            $category,
            $form,
            $prescription,
            $minPrice,
            $maxPrice
        );

        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM medicines m
            LEFT JOIN categories c ON c.id = m.category_id
            $where
        ");

        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function getMedicines(
        string $q,
        int $page,
        int $limit,
        string $sort,
        string $dir,
        string $category = '',
        string $form = '',
        string $prescription = '',
        ?int $minPrice = null,
        ?int $maxPrice = null
    ): array {
        $columns = [
            'name' => 'm.name COLLATE NOCASE',
            'category' => 'c.name COLLATE NOCASE',
            'form' => "m.dosage_form || ' ' || COALESCE(m.strength, '')",
            'prescription' => 'm.prescription_required',
            'stock' => 'stock',
            'price' => 'min_price',
        ];

        $orderBy = $columns[$sort] ?? $columns['name'];
        $direction = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';
        $limit = max(1, $limit);
        $offset = (max(1, $page) - 1) * $limit;

        [$where, $params] = $this->buildFilters(
            $q,
            $category,
            $form,
            $prescription,
            $minPrice,
            $maxPrice
        );

        $sql = "
            SELECT
                m.*,
                c.name AS category,
                COALESCE((
                    SELECT SUM(sm.quantity_base)
                    FROM stock_movements sm
                    WHERE sm.medicine_id = m.id
                ), 0) AS stock,
                (
                    SELECT MIN(p.price_ar)
                    FROM medicine_packagings p
                    WHERE p.medicine_id = m.id AND p.is_active = 1
                ) AS min_price
            FROM medicines m
            LEFT JOIN categories c ON c.id = m.category_id
            $where
            ORDER BY $orderBy $direction, m.name COLLATE NOCASE ASC
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->pdo->prepare($sql);

        foreach ($params as $placeholder => $value) {
            $type = is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR;
            $stmt->bindValue($placeholder, $value, $type);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getMedicineById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT m.*,c.name category, COALESCE((SELECT SUM(quantity_base) FROM stock_movements WHERE medicine_id=m.id),0) stock FROM medicines m LEFT JOIN categories c ON c.id=m.category_id WHERE m.id=?');
        $stmt->execute([$id]);
        $medicine = $stmt->fetch(PDO::FETCH_ASSOC);
        return $medicine ?: null;
    }

    private function categoryId(string $name): ?int
    {
        if ($name === '') return null;
        $this->pdo->prepare('INSERT INTO categories(name) VALUES(?) ON CONFLICT(name) DO NOTHING')->execute([$name]);
        $stmt = $this->pdo->prepare('SELECT id FROM categories WHERE name=?');
        $stmt->execute([$name]);
        return (int)$stmt->fetchColumn();
    }

    public function update(int $id, string $code, string $name, string $activeIngredient, string $strength, string $dosageForm, bool $prescriptionRequired, string $category, int $alertThreshold): bool {
        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare(
                'SELECT base_unit FROM medicines WHERE id = ?'
            );
            $stmt->execute([$id]);
            $baseUnit = $stmt->fetchColumn();

            if ($baseUnit === false) {
                throw new RuntimeException('Médicament introuvable.');
            }

            $categoryId = $this->categoryId($category);

            $stmt = $this->pdo->prepare(
                'UPDATE medicines
                SET code = ?, name = ?, active_ingredient = ?, strength = ?,
                    dosage_form = ?, prescription_required = ?, base_unit = ?,
                    category_id = ?, alert_threshold = ?
                WHERE id = ?'
            );

            $success = $stmt->execute([
                $code,
                $name,
                $activeIngredient,
                $strength,
                $dosageForm,
                (int) $prescriptionRequired,
                $baseUnit,
                $categoryId,
                max(0, $alertThreshold),
                $id,
            ]);

            $this->pdo->commit();

            return $success;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $error;
        }
    }

    public function updateStock(int $id, int $newStock, int $userId): void
    {
        if ($newStock < 0) {
            throw new \InvalidArgumentException('Le stock ne peut pas être négatif.');
        }

        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare(
                'SELECT COALESCE(SUM(sm.quantity_base), 0)
                FROM medicines m
                LEFT JOIN stock_movements sm ON sm.medicine_id = m.id
                WHERE m.id = ?
                GROUP BY m.id'
            );
            $stmt->execute([$id]);
            $currentStock = $stmt->fetchColumn();

            if ($currentStock === false) {
                throw new \RuntimeException('Médicament introuvable.');
            }

            $difference = $newStock - (int) $currentStock;

            if ($difference !== 0) {
                $stmt = $this->pdo->prepare(
                    "INSERT INTO stock_movements
                        (medicine_id, kind, quantity_base, note, created_by)
                    VALUES (?, 'adjustment', ?, 'Ajustement manuel du stock', ?)"
                );
                $stmt->execute([$id, $difference, $userId]);
            }

            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $error;
        }
    }

    public function getPackagingsByMedicineId(int $medicineId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM medicine_packagings WHERE medicine_id=? AND is_active=1 ORDER BY units_per_pack');
        $stmt->execute([$medicineId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findIdByCode(string $code): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT id FROM medicines WHERE code = ? COLLATE NOCASE'
        );
        $stmt->execute([$code]);

        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    public function createFromImport(array $row): int
    {
        $categoryId = $this->categoryId(trim($row['category'] ?? ''));

        $stmt = $this->pdo->prepare(
            'INSERT INTO medicines (
                code, name, active_ingredient, strength, dosage_form,
                prescription_required, base_unit, category_id, alert_threshold
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $requiresPrescription = in_array(
            strtolower($row['requires_prescription'] ?? ''),
            ['1', 'oui', 'yes', 'true'],
            true
        ) ? 1 : 0;

        $stmt->execute([
            trim($row['code']),
            trim($row['name']),
            trim($row['active_ingredient'] ?? ''),
            trim($row['strength'] ?? ''),
            trim($row['dosage_form']),
            $requiresPrescription,
            trim($row['base_unit']),
            $categoryId,
            max(0, (int) ($row['alert_threshold'] ?? 0)),
        ]);

        $medicineId = (int) $this->pdo->lastInsertId();

        $packagingStmt = $this->pdo->prepare(
            'INSERT INTO medicine_packagings
                (medicine_id, label, units_per_pack, price_ar)
            VALUES (?, ?, ?, ?)'
        );

        for ($number = 1; $number <= 10; $number++) {
            $label = trim($row["pack{$number}_label"] ?? '');

            if ($label === '') {
                continue;
            }

            $units = filter_var(
                $row["pack{$number}_units"] ?? null,
                FILTER_VALIDATE_INT
            );
            $price = filter_var(
                $row["pack{$number}_price_ar"] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($units === false || $units < 1 || $price === false || $price < 0) {
                throw new \RuntimeException("Conditionnement {$number} invalide.");
            }

            $packagingStmt->execute([$medicineId, $label, $units, $price]);
        }

        return $medicineId;
    }

    public function createImportBatch(string $kind, string $filename, int $userId): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO import_batches (kind, filename, imported_by) VALUES (?, ?, ?)'
        );
        $stmt->execute([$kind, $filename, $userId]);

        return (int) $this->pdo->lastInsertId();
    }

    public function addImportedStock(
        int $medicineId,
        string $kind,
        int $quantity,
        int $batchId,
        int $userId
    ): void {
        if ($quantity <= 0) {
            return;
        }

        $movementKind = $kind === 'initial' ? 'opening' : 'restock';

        $stmt = $this->pdo->prepare(
            'INSERT INTO stock_movements
                (medicine_id, kind, quantity_base, import_batch_id, created_by)
            VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$medicineId, $movementKind, $quantity, $batchId, $userId]);
    }

    public function finishImportBatch(int $batchId, int $rowsOk, int $rowsError): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE import_batches SET rows_ok = ?, rows_error = ? WHERE id = ?'
        );
        $stmt->execute([$rowsOk, $rowsError, $batchId]);
    }

    public function delete(int $id) {
        $stmt = $this->pdo->prepare(
            'UPDATE medicines
            SET deleted_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND deleted_at IS NULL'
        );
        $stmt->execute([(int) $id]);

        flash(
            $stmt->rowCount() ? 'success' : 'info',
            $stmt->rowCount()
                ? 'Médicament supprimé du catalogue.'
                : 'Médicament introuvable ou déjà supprimé.'
        );
    }
}
