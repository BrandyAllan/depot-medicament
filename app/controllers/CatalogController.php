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

        $category = is_string($_GET['category'] ?? null) ? trim($_GET['category']) : '';
        $form = is_string($_GET['form'] ?? null) ? $_GET['form'] : '';
        $prescription = in_array($_GET['prescription'] ?? '', ['oui', 'non'], true)
            ? $_GET['prescription']
            : '';

        $readPrice = static fn($value): ?int =>
            is_string($value) && $value !== '' && ctype_digit($value)
                ? (int) $value
                : null;

        $minPrice = $readPrice($_GET['min_price'] ?? '');
        $maxPrice = $readPrice($_GET['max_price'] ?? '');

        $sortQuery = $_GET['sort'] ?? 'name';
        $sort = is_string($sortQuery)
            && in_array($sortQuery, $allowedSorts, true)
                ? $sortQuery
                : 'name';

        $dirQuery = $_GET['dir'] ?? 'asc';
        $dir = is_string($dirQuery) && strtolower($dirQuery) === 'desc'
            ? 'DESC'
            : 'ASC';


        $total = $repository->countAvailableMedicines(
            $q, $category, $form, $prescription, $minPrice, $maxPrice
        );
        $pages = max(1, (int) ceil($total / $limit));
        $page = min($page, $pages);

        $medicines = $repository->getAvailableMedicines(
            $q, $page, $limit, $sort, $dir,
            $category, $form, $prescription, $minPrice, $maxPrice
        );

        render_view('catalog/index', 'Médicaments', [
            'medicines' => $medicines,
            'q' => $q,
            'page' => $page,
            'pages' => $pages,
            'sort' => $sort,
            'dir' => $dir,
            'categories' => $repository->getAvailableCategories(),
            'formOptions' => $repository->getFormFilters(),
            'selectedCategory' => $category,
            'selectedForm' => $form,
            'selectedPrescription' => $prescription,
            'minPrice' => $minPrice,
            'maxPrice' => $maxPrice,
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

        $breadcrumbs = [
            ['label' => 'Médicaments', 'url' => '/medicaments'],
            ['label' => $medicine['name'] ?? 'Fiche médicament'],
        ];
        $packagings = $repository->getActivePackagings((int) $id);

        render_view('catalog/show', 'Fiche médicament', [
            'medicine' => $medicine,
            'packagings' => $packagings,
            'breadcrumbs' => $breadcrumbs,
        ]);
    }
}