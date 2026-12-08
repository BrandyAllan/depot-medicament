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
        $total = $medecinesRepo->countMedicines($q);
        $pages = max(1, (int)ceil($total / $limit));
        $sort = $_GET['sort'] ?? 'name';
        $dir = strtolower($_GET['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

        $allowedSorts = ['name', 'category', 'form', 'prescription', 'stock', 'price'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'name';
        }
        $medecines = $medecinesRepo->getMedicines($q, $page, $limit, $sort, $dir);
        render_view('medicines/index', 'Gestion médicaments', ['medicines' => $medecines, 'q' => $q, 'pages' => $pages, 'sort' => $sort, 'dir' => $dir]);
    }

    public static function createForm() {
        require_roles(['gestionnaire', 'administrateur']);
        render_view('medicines/form', 'Nouveau médicament', ['editing' => false, 'action' => '/gestion/medicaments', 'medicine' => [], 'packagings' => [['label' => 'Unité', 'units_per_pack' => 1, 'price_ar' => 0]], 'fields' => self::fields(false)]);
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
        render_view('medicines/form', 'Modifier médicament', ['editing' => true, 'action' => '/gestion/medicaments/' . (int)$id, 'medicine' => $medicine, 'packagings' => $packagings, 'fields' => $medecinesRepo->fields(true)]);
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
}