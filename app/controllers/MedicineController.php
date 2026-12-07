<?php
class MedicineController
{
    private static function fields(bool $editing): array
    {
        return [
            ['name' => 'code', 'label' => 'Code unique', 'type' => 'text', 'required' => true],
            ['name' => 'name', 'label' => 'Nom commercial', 'type' => 'text', 'required' => true],
            ['name' => 'category', 'label' => 'Catégorie', 'type' => 'text', 'required' => false],
            ['name' => 'active_ingredient', 'label' => 'Principe actif', 'type' => 'text', 'required' => false],
            ['name' => 'strength', 'label' => 'Dosage / concentration', 'type' => 'text', 'required' => false],
            ['name' => 'dosage_form', 'label' => 'Forme (comprimé, sirop…)', 'type' => 'text', 'required' => true],
            ['name' => 'base_unit', 'label' => 'Unité de base (comprimé, flacon…)', 'type' => 'text', 'required' => true, 'readonly' => $editing],
            ['name' => 'alert_threshold', 'label' => 'Seuil d’alerte du stock', 'type' => 'number', 'required' => false, 'default' => '0'],
        ];
    }
    public static function index(): void
    {
        require_roles(['gestionnaire', 'administrateur']);
        $pdo = db();
        $q = trim($_GET['q'] ?? '');
        $stmt = $pdo->prepare('SELECT m.*,c.name category,COALESCE((SELECT SUM(quantity_base) FROM stock_movements WHERE medicine_id=m.id),0) stock FROM medicines m LEFT JOIN categories c ON c.id=m.category_id WHERE m.name LIKE ? OR m.code LIKE ? ORDER BY m.name LIMIT 300');
        $like = '%' . $q . '%';
        $stmt->execute([$like, $like]);
        render_view('medicines/index', 'Gestion médicaments', ['medicines' => $stmt->fetchAll(), 'q' => $q]);
    }
    public static function createForm(): void
    {
        require_roles(['gestionnaire', 'administrateur']);
        render_view('medicines/form', 'Nouveau médicament', ['editing' => false, 'action' => '/gestion/medicaments', 'medicine' => [], 'packagings' => [['label' => 'Unité', 'units_per_pack' => 1, 'price_ar' => 0]], 'fields' => self::fields(false)]);
    }
    public static function store(): void
    {
        $user = require_roles(['gestionnaire', 'administrateur']);
        verify_csrf();
        $pdo = db();
        $code = trim($_POST['code'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $form = trim($_POST['dosage_form'] ?? '');
        $base = trim($_POST['base_unit'] ?? '');
        $labels = $_POST['pack_label'] ?? [];
        if (!$code || !$name || !$form || !$base || !count($labels)) {
            flash('error', 'Complétez les champs obligatoires et ajoutez un conditionnement.');
            redirect_to('/gestion/medicaments/nouveau');
        }
        try {
            $pdo->beginTransaction();
            $categoryId = self::categoryId($pdo, trim($_POST['category'] ?? ''));
            $stmt = $pdo->prepare('INSERT INTO medicines(code,name,active_ingredient,strength,dosage_form,prescription_required,base_unit,category_id,alert_threshold) VALUES(?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$code, $name, trim($_POST['active_ingredient'] ?? ''), trim($_POST['strength'] ?? ''), $form, !empty($_POST['prescription_required']) ? 1 : 0, $base, $categoryId, max(0, (int)($_POST['alert_threshold'] ?? 0))]);
            $medicineId = (int)$pdo->lastInsertId();
            self::savePackagings($pdo, $medicineId);
            $opening = (int)($_POST['opening_stock'] ?? 0);
            if ($opening > 0) {
                $stmt = $pdo->prepare("INSERT INTO stock_movements(medicine_id,kind,quantity_base,note,created_by) VALUES(?,'opening',?,'Stock initial saisi manuellement',?)");
                $stmt->execute([$medicineId, $opening, $user['id']]);
            }
            $pdo->commit();
            flash('success', 'Médicament créé.');
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', 'Création impossible. Vérifiez le code unique et les conditionnements.');
        }
        redirect_to('/gestion/medicaments');
    }
    public static function editForm(string $id): void
    {
        require_roles(['gestionnaire', 'administrateur']);
        $pdo = db();
        $stmt = $pdo->prepare('SELECT m.*,c.name category FROM medicines m LEFT JOIN categories c ON c.id=m.category_id WHERE m.id=?');
        $stmt->execute([(int)$id]);
        $medicine = $stmt->fetch();
        if (!$medicine) {
            http_response_code(404);
            render_view('errors/medicine-not-found', 'Introuvable');
            return;
        }
        $stmt = $pdo->prepare('SELECT * FROM medicine_packagings WHERE medicine_id=? AND is_active=1 ORDER BY units_per_pack');
        $stmt->execute([(int)$id]);
        render_view('medicines/form', 'Modifier médicament', ['editing' => true, 'action' => '/gestion/medicaments/' . (int)$id, 'medicine' => $medicine, 'packagings' => $stmt->fetchAll(), 'fields' => self::fields(true)]);
    }
    public static function update(string $id): void
    {
        require_roles(['gestionnaire', 'administrateur']);
        verify_csrf();
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT base_unit FROM medicines WHERE id=?');
            $stmt->execute([(int)$id]);
            $baseUnit = $stmt->fetchColumn();
            if ($baseUnit === false) throw new RuntimeException('Médicament introuvable.');
            $categoryId = self::categoryId($pdo, trim($_POST['category'] ?? ''));
            $stmt = $pdo->prepare('UPDATE medicines SET code=?,name=?,active_ingredient=?,strength=?,dosage_form=?,prescription_required=?,base_unit=?,category_id=?,alert_threshold=?,updated_at=CURRENT_TIMESTAMP WHERE id=?');
            $stmt->execute([trim($_POST['code'] ?? ''), trim($_POST['name'] ?? ''), trim($_POST['active_ingredient'] ?? ''), trim($_POST['strength'] ?? ''), trim($_POST['dosage_form'] ?? ''), !empty($_POST['prescription_required']) ? 1 : 0, $baseUnit, $categoryId, max(0, (int)($_POST['alert_threshold'] ?? 0)), (int)$id]);
            $pdo->prepare('UPDATE medicine_packagings SET is_active=0 WHERE medicine_id=?')->execute([(int)$id]);
            self::savePackagings($pdo, (int)$id);
            $pdo->commit();
            flash('success', 'Fiche mise à jour.');
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', 'Modification impossible. Vérifiez les champs et le code unique.');
        }
        redirect_to('/gestion/medicaments');
    }
    public static function toggle(string $id): void
    {
        require_roles(['gestionnaire', 'administrateur']);
        verify_csrf();
        db()->prepare('UPDATE medicines SET is_active=CASE is_active WHEN 1 THEN 0 ELSE 1 END WHERE id=?')->execute([(int)$id]);
        flash('success', 'État du médicament mis à jour.');
        redirect_to('/gestion/medicaments');
    }
    private static function categoryId(PDO $pdo, string $name): ?int
    {
        if ($name === '') return null;
        $pdo->prepare('INSERT INTO categories(name) VALUES(?) ON CONFLICT(name) DO NOTHING')->execute([$name]);
        $stmt = $pdo->prepare('SELECT id FROM categories WHERE name=?');
        $stmt->execute([$name]);
        return (int)$stmt->fetchColumn();
    }
    private static function savePackagings(PDO $pdo, int $medicineId): void
    {
        $stmt = $pdo->prepare('INSERT INTO medicine_packagings(medicine_id,label,units_per_pack,price_ar,is_active) VALUES(?,?,?,?,1) ON CONFLICT(medicine_id,label) DO UPDATE SET units_per_pack=excluded.units_per_pack,price_ar=excluded.price_ar,is_active=1');
        foreach (($_POST['pack_label'] ?? []) as $i => $label) {
            if (trim($label) !== '') $stmt->execute([$medicineId, trim($label), max(1, (int)($_POST['pack_units'][$i] ?? 1)), max(0, (int)($_POST['pack_price'][$i] ?? 0))]);
        }
    }
}
