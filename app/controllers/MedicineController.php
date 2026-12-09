<?php

use app\repositories\MedicineRepository;

class MedicineController {

    public static function index() {
        require_roles(['gestionnaire', 'administrateur']);
        $pdo = db();
        $medecinesRepo = new MedicineRepository($pdo);
        $q = trim($_GET['q'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 20;
        
        $sort = $_GET['sort'] ?? 'name';
        $dir = strtolower($_GET['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

        $allowedSorts = ['name', 'category', 'form', 'prescription', 'stock', 'price'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'name';
        }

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

        $total = $medecinesRepo->countMedicines(
            $q, $category, $form, $prescription, $minPrice, $maxPrice
        );
        $pages = max(1, (int)ceil($total / $limit));

        $medecines = $medecinesRepo->getMedicines(
            $q, $page, $limit, $sort, $dir,
            $category, $form, $prescription, $minPrice, $maxPrice
        );

        render_view('medicines/index', 'Gestion médicaments', [
            'medicines' => $medecines, 
            'q' => $q, 
            'pages' => $pages, 
            'sort' => $sort, 
            'dir' => $dir,
            'categories' => $medecinesRepo->getCategories(),
            'formOptions' => $medecinesRepo->getFormFilters(),
            'selectedCategory' => $category,
            'selectedForm' => $form,
            'selectedPrescription' => $prescription,
            'minPrice' => $minPrice,
            'maxPrice' => $maxPrice
        ]);
    }

    public static function createForm() {
        require_roles(['gestionnaire', 'administrateur']);
        $medecinesRepo = new MedicineRepository(db());

        render_view('medicines/form', 'Nouveau médicament', [
            'editing' => false, 'action' => '/gestion/medicaments', 'medicine' => [], 'packagings' => [['label' => 'Unité', 'units_per_pack' => 1, 'price_ar' => 0]], 'fields' => $medecinesRepo->fields(false),
            'breadcrumbs' => [['label' => 'Gestion médicaments', 'url' => '/gestion/medicaments'],['label' => 'Nouveau médicament'],],
            ]);
    }

    public static function store(): void
    {
        $user = require_roles(['gestionnaire', 'administrateur']);
        verify_csrf();

        $code = trim($_POST['code'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $form = trim($_POST['dosage_form'] ?? '');
        $base = trim($_POST['base_unit'] ?? '');

        $labels = $_POST['pack_label'] ?? [];
        $units = $_POST['pack_units'] ?? [];
        $prices = $_POST['pack_price'] ?? [];

        if (
            $code === ''
            || $name === ''
            || $form === ''
            || $base === ''
            || !is_array($labels)
            || count($labels) === 0
            || !is_array($units)
            || !is_array($prices)
            || count($labels) !== count($units)
            || count($labels) !== count($prices)
        ) {
            flash('error', 'Complétez les champs obligatoires et ajoutez un conditionnement.');
            redirect_to('/gestion/medicaments/nouveau');
            return;
        }

        $packagings = [];

        foreach ($labels as $index => $label) {
            $label = trim((string) $label);
            $unitCount = filter_var($units[$index] ?? null, FILTER_VALIDATE_INT);
            $price = filter_var($prices[$index] ?? null, FILTER_VALIDATE_INT);

            if ($label === '' || $unitCount === false || $unitCount < 1 || $price === false || $price < 0) {
                flash('error', 'Vérifiez les libellés, unités et prix des conditionnements.');
                redirect_to('/gestion/medicaments/nouveau');
                return;
            }

            $packagings[] = [
                'label' => $label,
                'units_per_pack' => $unitCount,
                'price_ar' => $price,
            ];
        }

        $medicine = [
            'code' => $code,
            'name' => $name,
            'active_ingredient' => trim($_POST['active_ingredient'] ?? ''),
            'strength' => trim($_POST['strength'] ?? ''),
            'dosage_form' => $form,
            'prescription_required' => !empty($_POST['prescription_required']) ? 1 : 0,
            'base_unit' => $base,
            'category' => trim($_POST['category'] ?? ''),
            'alert_threshold' => max(0, (int) ($_POST['alert_threshold'] ?? 0)),
        ];

        $openingStock = max(0, (int) ($_POST['opening_stock'] ?? 0));

        try {
            $repository = new MedicineRepository(db());
            $repository->create($medicine, $packagings, $openingStock, (int) $user['id']);

            flash('success', 'Médicament créé.');
            redirect_to('/gestion/medicaments');
        } catch (\Throwable $error) {
            error_log($error->getMessage());
            flash('error', 'Création impossible. Vérifiez le code unique et les conditionnements.');
            redirect_to('/gestion/medicaments/nouveau');
        }
    }

    public static function editForm(string $id) {
        require_roles(['gestionnaire', 'administrateur']);
        $pdo = db();
        $medecinesRepo = new MedicineRepository($pdo);
        $medicine = $medecinesRepo->getMedicineById((int)$id);
        if (!$medicine) {
            http_response_code(404);
            render_view('errors/medicine-not-found', 'Introuvable');
            return;
        }
        $packagings = $medecinesRepo->getPackagingsByMedicineId((int)$id);
        render_view('medicines/form', 'Modifier médicament', [
            'editing' => true, 'action' => '/gestion/medicaments/' . (int)$id, 'medicine' => $medicine, 
            'packagings' => $packagings, 
            'fields' => $medecinesRepo->fields(true),
            'breadcrumbs' => [['label' => 'Gestion médicaments', 'url' => '/gestion/medicaments'],['label' => $medicine['code'] . ' - ' . $medicine['name']],],
    ]);
    }

    public static function update() {
        require_roles(['gestionnaire', 'administrateur']);
        verify_csrf();
        $pdo = db();
        $medicineRepo = new MedicineRepository($pdo);
        $id = (int)($_POST['id'] ?? 0);
        $code = trim($_POST['code'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $active_ingr = trim($_POST['active_ingredient'] ?? '');
        $strenth = trim($_POST['strength'] ?? '');
        $dosage = trim($_POST['dosage_form'] ?? '');
        $prescription= !empty($_POST['prescription_required']) ? 1 : 0;
        $cat = trim($_POST['category']);
        $stock = (int)($_POST['opening_stock'] ?? 0);
        try {
            if($stock > 0) {
                $medicineRepo->updateStock($id, $stock, $_SESSION['user']['id']);
            }
            $success = $medicineRepo->update(
                $id,
                $code,
                $name,
                $active_ingr,
                $strenth,
                $dosage,
                $prescription,
                $cat,
                max(0, (int) ($_POST['alert_threshold'] ?? 0))
            );

            if (!$success) {
                throw new RuntimeException('La mise à jour n’a pas abouti.');
            }

            flash('success', 'Médicament mis à jour.');
        } catch (\Throwable $error) {
            error_log($error->getMessage());
            flash(
                'error',
                'La modification a échoué. Vérifiez les champs et assurez-vous que le code médicament est unique.'
            );
        }

        redirect_to('/gestion/medicaments');
    }

    public static function delete(string $id): void
    {
        require_roles(['gestionnaire', 'administrateur']);
        $pdo = db();
        $medicineRepo = new MedicineRepository($pdo);
        $medicineRepo->delete((int)$id);

        redirect_to('/gestion/medicaments');
    }
}