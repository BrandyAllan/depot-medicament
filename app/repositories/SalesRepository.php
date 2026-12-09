<?php

class SalesRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Recherche les médicaments actifs avec leur stock et leurs conditionnements actifs.
     */
    public function searchMedicinesWithPackagings(string $query): array
    {
        $like = '%' . trim($query) . '%';

        $stmt = $this->pdo->prepare(
            "SELECT
                m.id,
                m.name,
                m.code,
                m.base_unit,
                COALESCE((SELECT SUM(quantity_base) FROM stock_movements WHERE medicine_id = m.id), 0) AS stock
             FROM medicines m
             WHERE m.is_active = 1
               AND (m.name LIKE ? OR m.code LIKE ? OR m.active_ingredient LIKE ?)
             ORDER BY m.name
             LIMIT 15"
        );
        $stmt->execute([$like, $like, $like]);
        $items = $stmt->fetchAll();

        $packStmt = $this->pdo->prepare(
            'SELECT id, label, units_per_pack, price_ar
             FROM medicine_packagings
             WHERE medicine_id = ? AND is_active = 1
             ORDER BY units_per_pack'
        );

        foreach ($items as &$item) {
            $packStmt->execute([$item['id']]);
            $item['packagings'] = $packStmt->fetchAll();
        }
        unset($item);

        return $items;
    }

    /**
     * Compte le nombre total de ventes correspondant aux filtres.
     */
    public function countSales(string $from, string $to, bool $onlyDue): int
    {
        [$whereSql, $params] = $this->buildSalesFilters($from, $to, $onlyDue);

        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM orders s' . $whereSql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Récupère une page de ventes filtrées et triées.
     */
    public function findSalesPage(
        string $from,
        string $to,
        bool $onlyDue,
        string $orderBySql,
        int $limit,
        int $offset
    ): array 
    {
        [$whereSql, $params] = $this->buildSalesFilters($from, $to, $onlyDue);

        $sql = 'SELECT
                    s.*,
                    u.full_name AS cashier,
                    c.full_name AS customer_name,
                    c.contact,
                    COALESCE((SELECT SUM(p.amount_ar) FROM payments p WHERE p.orders_id = s.id), 0) AS paid
                FROM orders s
                JOIN users u ON u.id = s.created_by
                LEFT JOIN customers c ON c.id = s.customer_id'
            . $whereSql
            . ' ORDER BY ' . $orderBySql
            . ' LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Récupère un médicament actif et son conditionnement actif associé.
     */
    public function findActiveMedicinePackaging(int $medicineId, int $packagingId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                m.id,
                m.name,
                m.base_unit,
                m.is_active,
                p.id AS packaging_id,
                p.label,
                p.units_per_pack,
                p.price_ar
             FROM medicines m
             JOIN medicine_packagings p ON p.medicine_id = m.id
             WHERE m.id = ? AND p.id = ? AND m.is_active = 1 AND p.is_active = 1'
        );
        $stmt->execute([$medicineId, $packagingId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Récupère tous les conditionnements actifs d'un médicament.
     */
    public function findPackagingsByMedicineId(int $medicineId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, label, units_per_pack, price_ar
             FROM medicine_packagings
             WHERE medicine_id = ? AND is_active = 1
             ORDER BY units_per_pack'
        );
        $stmt->execute([$medicineId]);

        return $stmt->fetchAll();
    }
    
    /**
     * Enregistre une vente complète (client éventuel, vérification du stock, vente, lignes, mouvements et paiement).
     *
     * @param array<int, array<string, mixed>> $lines
     */
    public function createSaleTransaction(
        int $userId,
        array $lines,
        int $totalAr,
        int $paidAr,
        string $paymentMethod,
        string $customerName = '',
        string $customerContact = ''
    ): int 
    {
        $this->pdo->beginTransaction();

        try {
            $customerId = null;
            if ($customerName !== '') {
                $customerId = $this->findOrCreateCustomer($customerName, $customerContact);
            }

            $demanded = [];
            foreach ($lines as $line) {
                $medId = (int) $line['id'];
                $demanded[$medId]['qty'] = ($demanded[$medId]['qty'] ?? 0) + ((int) $line['qty'] * (int) $line['units_per_pack']);
                $demanded[$medId]['name'] = $line['name'];
            }

            foreach ($demanded as $medId => $need) {
                if (stock_for($this->pdo, (int) $medId) < $need['qty']) {
                    throw new RuntimeException('Stock insuffisant pour ' . $need['name'] . '.');
                }
            }

            $stmt = $this->pdo->prepare('INSERT INTO orders(created_by, customer_id, total_ar) VALUES(?, ?, ?)');
            $stmt->execute([$userId, $customerId, $totalAr]);
            $saleId = (int) $this->pdo->lastInsertId();

            $insertLineStmt = $this->pdo->prepare(
                'INSERT INTO order_lines(
                    orders_id, medicine_id, packaging_id,
                    medicine_name_snapshot, packaging_label_snapshot, units_per_pack_snapshot,
                    quantity_packs, unit_price, line_total
                ) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            $insertMovementStmt = $this->pdo->prepare(
                "INSERT INTO stock_movements(medicine_id, kind, quantity_base, orderline_id, created_by)
                 VALUES(?, 'sale', ?, ?, ?)"
            );

            foreach ($lines as $line) {
                $insertLineStmt->execute([
                    $saleId,
                    $line['id'],
                    $line['packaging_id'],
                    $line['name'],
                    $line['label'],
                    $line['units_per_pack'],
                    $line['qty'],
                    $line['price_ar'],
                    $line['line_total'],
                ]);
                $lineId = (int) $this->pdo->lastInsertId();

                $insertMovementStmt->execute([
                    $line['id'],
                    -((int) $line['qty'] * (int) $line['units_per_pack']),
                    $lineId,
                    $userId,
                ]);
            }

            if ($paidAr > 0) {
                $this->insertPayment($saleId, $userId, $paidAr, $paymentMethod);
            }

            $this->pdo->commit();
            return $saleId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Récupère une vente par ID, ou null si introuvable.
     */
    public function findSaleById(int $saleId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                s.*,
                u.full_name AS cashier,
                c.full_name AS customer,
                c.contact,
                COALESCE((SELECT SUM(amount_ar) FROM payments WHERE orders_id = s.id), 0) AS paid
             FROM orders s
             JOIN users u ON u.id = s.created_by
             LEFT JOIN customers c ON c.id = s.customer_id
             WHERE s.id = ?'
        );
        $stmt->execute([$saleId]);
        $sale = $stmt->fetch();

        return $sale ?: null;
    }

    /**
     * Récupère les lignes d'une vente.
     */
    public function findLinesBySaleId(int $saleId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM order_lines WHERE orders_id = ?');
        $stmt->execute([$saleId]);

        return $stmt->fetchAll();
    }

    /**
     * Récupère l'historique des paiements d'une vente.
     */
    public function findPaymentsBySaleId(int $saleId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, u.full_name
             FROM payments p
             JOIN users u ON u.id = p.received_by
             WHERE p.orders_id = ?
             ORDER BY p.received_at'
        );
        $stmt->execute([$saleId]);

        return $stmt->fetchAll();
    }

    /**
     * Enregistre un paiement complémentaire sur une vente existante.
     */
    public function addPaymentToSale(int $saleId, int $userId, int $amountAr, string $method): void
    {
        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare(
                'SELECT s.total_ar, COALESCE(SUM(p.amount_ar), 0) AS paid
                 FROM orders s
                 LEFT JOIN payments p ON p.orders_id = s.id
                 WHERE s.id = ?
                 GROUP BY s.id'
            );
            $stmt->execute([$saleId]);
            $sale = $stmt->fetch();

            if (!$sale) {
                throw new RuntimeException('Vente introuvable.');
            }

            $balance = (int) $sale['total_ar'] - (int) $sale['paid'];
            if ($amountAr < 1 || $amountAr > $balance) {
                throw new RuntimeException('Le paiement dépasse le solde restant.');
            }

            $this->insertPayment($saleId, $userId, $amountAr, $method);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function findOrCreateCustomer(string $fullName, string $contact): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT id FROM customers WHERE full_name = ? COLLATE NOCASE AND contact = ? LIMIT 1'
        );
        $stmt->execute([$fullName, $contact]);
        $customerId = $stmt->fetchColumn();

        if ($customerId) {
            return (int) $customerId;
        }

        $stmt = $this->pdo->prepare('INSERT INTO customers(full_name, contact) VALUES(?, ?)');
        $stmt->execute([$fullName, $contact]);

        return (int) $this->pdo->lastInsertId();
    }

    private function insertPayment(int $saleId, int $userId, int $amountAr, string $method): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO payments(orders_id, received_by, amount_ar, method) VALUES(?, ?, ?, ?)'
        );
        $stmt->execute([$saleId, $userId, $amountAr, $method]);
    }

    /**
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function buildSalesFilters(string $from, string $to, bool $onlyDue): array
    {
        $where = [];
        $params = [];

        if ($from !== '') {
            $where[] = 'date(s.created_at) >= date(?)';
            $params[] = $from;
        }

        if ($to !== '') {
            $where[] = 'date(s.created_at) <= date(?)';
            $params[] = $to;
        }

        if ($onlyDue) {
            $where[] = 's.total_ar > COALESCE((SELECT SUM(p.amount_ar) FROM payments p WHERE p.orders_id = s.id), 0)';
        }

        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$whereSql, $params];
    }
}