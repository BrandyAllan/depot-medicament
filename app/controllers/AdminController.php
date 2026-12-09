<?php

require_once __DIR__ . '/../repositories/DashboardRepository.php';

class AdminController
{
    public static function dashboard(): void
    {
        require_roles(['administrateur']);

        $period = $_GET['period'] ?? 'month';
        if (!in_array($period, ['week', 'month', 'year'], true)) {
            $period = 'month';
        }

        $repo = new DashboardRepository(db());
        $chart = $repo->getSalesSeries($period, 12);
        $metrics = $repo->getSummaryMetrics();

        $max = 1;
        foreach ($chart as $item) {
            $max = max($max, (int) $item['revenue']);
        }

        render_view('admin/dashboard', 'Tableau de bord', array_merge(
            compact('period', 'chart', 'max'),
            $metrics
        ));
    }
}