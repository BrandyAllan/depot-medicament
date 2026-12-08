<?php

namespace app\repositories;

use PDO;

class CatalogRepository
{
    private const SORT_COLUMNS = [
        'name' => 'm.name COLLATE NOCASE',
        'category' => 'c.name COLLATE NOCASE',
        'form' => "m.dosage_form || ' ' || COALESCE(m.strength, '')",
        'prescription' => 'm.prescription_required',
        'stock' => 'stock',
        'price' => 'min_price',
    ];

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

    public function __construct(private PDO $pdo)
    {
    }

    public function getFormFilters(): array
    {
        $options = [];

        foreach (self::FORM_FILTERS as $key => $filter) {
            $options[$key] = $filter['label'];
        }

        return $options;
    }

    public function getAvailableCategories(): array
    {
        $stmt = $this->pdo->query("
            SELECT DISTINCT c.name
            FROM categories c
            JOIN medicines m ON m.category_id = c.id
            WHERE m.is_active = 1
            AND COALESCE((
                SELECT SUM(sm.quantity_base)
                FROM stock_movements sm
                WHERE sm.medicine_id = m.id
            ), 0) > 0
            ORDER BY c.name
        ");

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
    private function availableWhere(string $q, $category, $form, $prescription, $minPrice, $maxPrice): array
    {
        $where = '
            m.is_active = 1
            AND COALESCE((
                SELECT SUM(sm.quantity_base)
                FROM stock_movements sm
                WHERE sm.medicine_id = m.id
            ), 0) > 0 
            AND m.deleted_at IS NULL
        ';

        $params = [];

        if ($q !== '') {
            $where .= "
                AND (
                    m.name LIKE :name_q COLLATE NOCASE
                    OR m.code LIKE :code_q COLLATE NOCASE
                    OR COALESCE(m.active_ingredient, '') LIKE :ingredient_q COLLATE NOCASE
                    OR COALESCE(m.strength, '') LIKE :strength_q COLLATE NOCASE
                )
            ";

            $like = '%' . $q . '%';

            $params = [
                ':name_q' => $like,
                ':code_q' => $like,
                ':ingredient_q' => $like,
                ':strength_q' => $like,
            ];
        }

        if ($category !== '') {
            $where .= ' AND c.name = :category';
            $params[':category'] = $category;
        }

        if (isset(self::FORM_FILTERS[$form])) {
            $where .= ' AND m.dosage_form LIKE :form COLLATE NOCASE';
            $params[':form'] = self::FORM_FILTERS[$form]['pattern'];
        }

        if ($prescription === 'oui' || $prescription === 'non') {
            $where .= ' AND m.prescription_required = :prescription';
            $params[':prescription'] = $prescription === 'oui' ? 1 : 0;
        }

        $priceSql = '(SELECT MIN(p.price_ar)
                    FROM medicine_packagings p
                    WHERE p.medicine_id = m.id AND p.is_active = 1)';

        if ($minPrice !== null) {
            $where .= " AND $priceSql >= :min_price";
            $params[':min_price'] = $minPrice;
        }

        if ($maxPrice !== null) {
            $where .= " AND $priceSql <= :max_price";
            $params[':max_price'] = $maxPrice;
        }

        return [$where, $params];
    }

    public function countAvailableMedicines(
        string $q,
        string $category = '',
        string $form = '',
        string $prescription = '',
        ?int $minPrice = null,
        ?int $maxPrice = null
    ): int {
        [$where, $params] = $this->availableWhere(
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
            WHERE $where
        ");
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function getAvailableMedicines(
        string $q,
        int $page,
        int $limit,
        string $sort = 'name',
        string $dir = 'ASC',
        string $category = '',
        string $form = '',
        string $prescription = '',
        ?int $minPrice = null,
        ?int $maxPrice = null
    ): array {
        [$where, $params] = $this->availableWhere(
            $q,
            $category,
            $form,
            $prescription,
            $minPrice,
            $maxPrice
        );

        $orderBy = self::SORT_COLUMNS[$sort] ?? self::SORT_COLUMNS['name'];
        $direction = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';
        $limit = max(1, $limit);
        $offset = (max(1, $page) - 1) * $limit;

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
            WHERE $where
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

    public function getAvailableMedicineById(int $id): array|false
    {
        $stmt = $this->pdo->prepare('
            SELECT
                m.*,
                c.name AS category,
                COALESCE((
                    SELECT SUM(sm.quantity_base)
                    FROM stock_movements sm
                    WHERE sm.medicine_id = m.id
                ), 0) AS stock
            FROM medicines m
            LEFT JOIN categories c ON c.id = m.category_id
            WHERE m.id = ?
              AND m.is_active = 1
              AND COALESCE((
                  SELECT SUM(sm2.quantity_base)
                  FROM stock_movements sm2
                  WHERE sm2.medicine_id = m.id
              ), 0) > 0
        ');

        $stmt->execute([$id]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getActivePackagings(int $medicineId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT *
            FROM medicine_packagings
            WHERE medicine_id = ?
              AND is_active = 1
            ORDER BY units_per_pack
        ');

        $stmt->execute([$medicineId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}