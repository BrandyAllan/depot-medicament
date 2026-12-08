<?php

require_once __DIR__ . '/../models/OrderModel.php';

class OrderRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->pdo->exec('PRAGMA foreign_keys = ON;');
    }

    /**
     * Liste les commandes.
     * Si $createdByUserId est renseigné, limite aux commandes de cet utilisateur.
     */
    public function findAllOrders(?int $createdByUserId = null): array
    {
        $sql = '
            SELECT
                o.id,
                o.created_by,
                o.customer_id,
                o.total_ar,
                o.created_at,
                o.status,
                c.name AS customer_name,
                u.name AS created_by_name,
                COUNT(ol.id) AS lines_count
            FROM orders o
            LEFT JOIN customers c ON c.id = o.customer_id
            LEFT JOIN users u ON u.id = o.created_by
            LEFT JOIN order_lines ol ON ol.orders_id = o.id
        ';

        $params = [];
        if ($createdByUserId !== null) {
            $sql .= ' WHERE o.created_by = :created_by';
            $params[':created_by'] = $createdByUserId;
        }

        $sql .= '
            GROUP BY o.id
            ORDER BY o.created_at DESC, o.id DESC
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Liste les lignes d'une commande sous forme d'objets OrderLineModel.
     *
     * @return OrderLineModel[]
     */
    public function findLinesByOrderId(int $orderId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT
                id,
                orders_id,
                medicine_id,
                packaging_id,
                medicine_name_snapshot,
                packaging_label_snapshot,
                units_per_pack_snapshot,
                quantity_packs,
                unit_price_ar,
                line_total_ar
            FROM order_lines
            WHERE orders_id = :orders_id
            ORDER BY id ASC
        ');
        $stmt->execute([':orders_id' => $orderId]);

        $lines = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $lines[] = OrderLineModel::fromRow($row);
        }

        return $lines;
    }

    /**
     * Récupère les infos d'un médicament et de son conditionnement éventuel,
     * fige les champs *_snapshot et calcule line_total_ar côté serveur.
     */
    private function prepareOrderLine(int $orderId, OrderLineModel $line): OrderLineModel
    {
        if ($line->medicineId <= 0 || $line->quantityPacks <= 0) {
            throw new InvalidArgumentException('Médicament ou quantité invalide.');
        }

        $stmtMed = $this->pdo->prepare(
            'SELECT name FROM medicines WHERE id = :id LIMIT 1'
        );
        $stmtMed->execute([':id' => $line->medicineId]);
        $med = $stmtMed->fetch(PDO::FETCH_ASSOC);

        if (!$med) {
            throw new RuntimeException('Médicament introuvable.');
        }

        $line->ordersId = $orderId;
        $line->medicineNameSnapshot = (string) $med['name'];
        $line->packagingLabelSnapshot = 'Unité';
        $line->unitsPerPackSnapshot = 1;

        if ($line->packagingId !== null && $line->packagingId > 0) {
            $stmtPack = $this->pdo->prepare(
                'SELECT label, units_per_pack, price_ar FROM medicine_packagings WHERE id = :id LIMIT 1'
            );
            $stmtPack->execute([':id' => $line->packagingId]);
            $pack = $stmtPack->fetch(PDO::FETCH_ASSOC);

            if (!$pack) {
                throw new RuntimeException('Conditionnement introuvable.');
            }

            $line->packagingLabelSnapshot = (string) $pack['label'];
            $line->unitsPerPackSnapshot = (int) $pack['units_per_pack'];
            $line->unitPriceAr = (int) $pack['price_ar'];
        }

        $line->lineTotalAr = $line->computeLineTotalAr();
        return $line;
    }

    /**
     * Insère une ligne préparée dans order_lines.
     */
    private function insertOrderLine(OrderLineModel $line): void
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO order_lines (
                orders_id,
                medicine_id,
                packaging_id,
                medicine_name_snapshot,
                packaging_label_snapshot,
                units_per_pack_snapshot,
                quantity_packs,
                unit_price_ar,
                line_total_ar
            ) VALUES (
                :orders_id,
                :medicine_id,
                :packaging_id,
                :medicine_name_snapshot,
                :packaging_label_snapshot,
                :units_per_pack_snapshot,
                :quantity_packs,
                :unit_price_ar,
                :line_total_ar
            )
        ');

        $stmt->execute([
            ':orders_id'                => $line->ordersId,
            ':medicine_id'              => $line->medicineId,
            ':packaging_id'             => $line->packagingId,
            ':medicine_name_snapshot'   => $line->medicineNameSnapshot,
            ':packaging_label_snapshot' => $line->packagingLabelSnapshot,
            ':units_per_pack_snapshot'  => $line->unitsPerPackSnapshot,
            ':quantity_packs'           => $line->quantityPacks,
            ':unit_price_ar'            => $line->unitPriceAr,
            ':line_total_ar'            => $line->lineTotalAr,
        ]);
    }

    /**
     * Met à jour total_ar sur la commande.
     */
    private function updateOrderTotal(int $orderId, int $totalAr): void
    {
        $stmt = $this->pdo->prepare('UPDATE orders SET total_ar = :total_ar WHERE id = :id');
        $stmt->execute([
            ':total_ar' => $totalAr,
            ':id'       => $orderId,
        ]);
    }

    /**
     * Crée une commande et ses lignes dans une transaction, puis retourne l'ID créé.
     */
    public function createOrder(OrderModel $order): int
    {
        if (empty($order->lines)) {
            throw new InvalidArgumentException('Une commande doit contenir au moins une ligne.');
        }

        $status = in_array($order->status, OrderModel::ALLOWED_STATUSES, true)
            ? $order->status
            : OrderModel::STATUS_DRAFT;

        $this->pdo->beginTransaction();

        try {
            $stmtOrder = $this->pdo->prepare('
                INSERT INTO orders (created_by, customer_id, total_ar, status)
                VALUES (:created_by, :customer_id, 0, :status)
            ');
            $stmtOrder->execute([
                ':created_by'  => $order->createdBy,
                ':customer_id' => $order->customerId,
                ':status'      => $status,
            ]);

            $orderId = (int) $this->pdo->lastInsertId();
            $order->id = $orderId;
            $order->status = $status;

            $totalAr = 0;

            foreach ($order->lines as $line) {
                if (!$line instanceof OrderLineModel) {
                    throw new InvalidArgumentException('Chaque ligne doit être un OrderLineModel.');
                }

                $preparedLine = $this->prepareOrderLine($orderId, $line);
                $this->insertOrderLine($preparedLine);
                $totalAr += $preparedLine->lineTotalAr;
            }

            $order->totalAr = $totalAr;
            $this->updateOrderTotal($orderId, $totalAr);

            $this->pdo->commit();
            return $orderId;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    
}