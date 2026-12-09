<?php

class DashboardRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Évolution des ventes regroupée par période (semaine, mois, année).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSalesSeries(string $period, int $limit = 12): array
    {
        $formats = [
            'week'  => '%Y-W%W',
            'month' => '%Y-%m',
            'year'  => '%Y',
        ];
        $group = $formats[$period] ?? $formats['month'];
        $safeLimit = max(1, min(60, $limit));

        $stmt = $this->pdo->prepare(
            "SELECT
                strftime('$group', o.created_at) AS bucket,
                COUNT(*) AS count,
                COALESCE(SUM(o.total_ar), 0) AS revenue
             FROM orders o
             GROUP BY bucket
             ORDER BY bucket DESC
             LIMIT " . $safeLimit
        );
        $stmt->execute();

        return array_reverse($stmt->fetchAll());
    }

    /**
     * Retourne les indicateurs globaux du tableau de bord.
     *
     * @return array<string, int>
     */
    public function getSummaryMetrics(): array
    {
        $todayOrders = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM orders WHERE date(created_at) = date('now', 'localtime')"
        )->fetchColumn();

        $totalSales = (int) $this->pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();

        $totalRevenue = (int) $this->pdo->query('SELECT COALESCE(SUM(total_ar), 0) FROM orders')->fetchColumn();

        $received = (int) $this->pdo->query('SELECT COALESCE(SUM(amount_ar), 0) FROM payments')->fetchColumn();

        $outstanding = (int) $this->pdo->query(
            'SELECT COALESCE(SUM(o.total_ar - COALESCE(p.paid, 0)), 0)
             FROM orders o
             LEFT JOIN (
                 SELECT orders_id, SUM(amount_ar) AS paid
                 FROM payments
                 GROUP BY orders_id
             ) p ON p.orders_id = o.id'
        )->fetchColumn();

        $pendingOrders = (int) $this->pdo->query(
            'SELECT COUNT(*)
             FROM orders o
             LEFT JOIN (
                 SELECT orders_id, SUM(amount_ar) AS paid
                 FROM payments
                 GROUP BY orders_id
             ) p ON p.orders_id = o.id
             WHERE o.total_ar > COALESCE(p.paid, 0)'
        )->fetchColumn();

        return [
            'todayOrders'   => $todayOrders,
            'totalSales'    => $totalSales,
            'totalRevenue'  => $totalRevenue,
            'received'      => $received,
            'outstanding'   => $outstanding,
            'pendingOrders' => $pendingOrders,
        ];
    }
}