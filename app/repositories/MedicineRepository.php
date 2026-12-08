<?php

namespace app\repositories;

use PDO;
use RuntimeException;
use Throwable;

class MedicineRepository
{

    private PDO $pdo;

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

    private function searchCondition(string $q): array
    {
        if ($q === '') {
            return ['', []];
        }

        $like = '%' . $q . '%';

        return [
            " WHERE (
                m.name LIKE ? COLLATE NOCASE
                OR m.code LIKE ? COLLATE NOCASE
                OR COALESCE(m.active_ingredient, '') LIKE ? COLLATE NOCASE
                OR COALESCE(m.strength, '') LIKE ? COLLATE NOCASE
            )",
            [$like, $like, $like, $like]
        ];
    }

    public function countMedicines(string $q): int
    {
        [$where, $params] = $this->searchCondition($q);

        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM medicines m' . $where
        );

        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function getMedicines(string $q, int $page, int $limit, string $sort, string $dir): array {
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
        $offset = (max(1, $page) - 1) * $limit;

        $sql = "
            SELECT
                m.*,
                c.name AS category,
                COALESCE((
                    SELECT SUM(quantity_base)
                    FROM stock_movements
                    WHERE medicine_id = m.id
                ), 0) AS stock,
                (
                    SELECT MIN(price_ar)
                    FROM medicine_packagings
                    WHERE medicine_id = m.id AND is_active = 1
                ) AS min_price
            FROM medicines m
            LEFT JOIN categories c ON c.id = m.category_id
            WHERE m.name LIKE ? OR m.code LIKE ?
            ORDER BY $orderBy $direction
            LIMIT ? OFFSET ?
        ";

        $like = '%' . $q . '%';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$like, $like, $limit, $offset]);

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
}
