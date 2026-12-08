<?php

use app\repositories\CatalogRepository;

class CatalogController
{
    public static function index(): void
    {
        $repository = new CatalogRepository(db());

        $query = $_GET['q'] ?? '';
        $q = is_string($query) ? trim($query) : '';

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = 20;

        $allowedSorts = [
            'name',
            'category',
            'form',
            'prescription',
            'stock',
            'price',
        ];

        $sortQuery = $_GET['sort'] ?? 'name';
        $sort = is_string($sortQuery)
            && in_array($sortQuery, $allowedSorts, true)
                ? $sortQuery
                : 'name';

        $dirQuery = $_GET['dir'] ?? 'asc';
        $dir = is_string($dirQuery) && strtolower($dirQuery) === 'desc'
            ? 'DESC'
            : 'ASC';

        $total = $repository->countAvailableMedicines($q);
        $pages = max(1, (int) ceil($total / $limit));
        $page = min($page, $pages);

        $medicines = $repository->getAvailableMedicines(
            $q,
            $page,
            $limit,
            $sort,
            $dir
        );

        render_view('catalog/index', 'Médicaments', [
            'medicines' => $medicines,
            'q' => $q,
            'page' => $page,
            'pages' => $pages,
            'sort' => $sort,
            'dir' => $dir,
        ]);
    }

    public static function show(string $id): void
    {
        $repository = new CatalogRepository(db());

        $medicine = $repository->getAvailableMedicineById((int) $id);

        if (!$medicine) {
            http_response_code(404);
            render_view('errors/medicine-not-found', 'Introuvable');
            return;
        }

        $packagings = $repository->getActivePackagings((int) $id);

        render_view('catalog/show', 'Fiche médicament', [
            'medicine' => $medicine,
            'packagings' => $packagings,
        ]);
    }
}