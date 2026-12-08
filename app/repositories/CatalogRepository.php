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

    public function __construct(private PDO $pdo)
    {
    }

    private function availableWhere(string $q): array
    {
        $where = '
            m.is_active = 1
            AND COALESCE((
                SELECT SUM(sm.quantity_base)
                FROM stock_movements sm
                WHERE sm.medicine_id = m.id
            ), 0) > 0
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

        return [$where, $params];
    }

    public function countAvailableMedicines(string $q): int
    {
        [$where, $params] = $this->availableWhere($q);

        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM medicines m WHERE $where"
        );
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function getAvailableMedicines(
        string $q,
        int $page,
        int $limit,
        string $sort = 'name',
        string $dir = 'ASC'
    ): array {
        [$where, $params] = $this->availableWhere($q);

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
                    WHERE p.medicine_id = m.id
                      AND p.is_active = 1
                ) AS min_price
            FROM medicines m
            LEFT JOIN categories c ON c.id = m.category_id
            WHERE $where
            ORDER BY $orderBy $direction, m.name COLLATE NOCASE ASC
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->pdo->prepare($sql);

        foreach ($params as $placeholder => $value) {
            $stmt->bindValue($placeholder, $value, PDO::PARAM_STR);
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