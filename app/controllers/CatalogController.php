<?php
class CatalogController
{
    public static function index(): void
    {
        $pdo = db();
        $q = trim($_GET['q'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 20;
        $where = 'm.is_active=1 AND COALESCE((SELECT SUM(quantity_base) FROM stock_movements WHERE medicine_id=m.id),0)>0';
        $params = [];
        if ($q !== '') {
            $where .= ' AND (m.name LIKE :q OR m.code LIKE :q OR m.active_ingredient LIKE :q OR m.strength LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM medicines m WHERE $where");
        $stmt->execute($params);
        $total = (int)$stmt->fetchColumn();
        $offset = ($page - 1) * $limit;
        $stmt = $pdo->prepare("SELECT m.*, c.name category, COALESCE((SELECT SUM(sm.quantity_base) FROM stock_movements sm WHERE sm.medicine_id=m.id),0) stock, (SELECT MIN(price_ar) FROM medicine_packagings p WHERE p.medicine_id=m.id AND p.is_active=1) min_price FROM medicines m LEFT JOIN categories c ON c.id=m.category_id WHERE $where ORDER BY m.name LIMIT $limit OFFSET $offset");
        $stmt->execute($params);
        render_view('catalog/index', 'Médicaments', ['medicines' => $stmt->fetchAll(), 'q' => $q, 'pages' => max(1, (int)ceil($total / $limit))]);
    }

    public static function show(string $id): void
    {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT m.*, c.name category, COALESCE((SELECT SUM(quantity_base) FROM stock_movements WHERE medicine_id=m.id),0) stock FROM medicines m LEFT JOIN categories c ON c.id=m.category_id WHERE m.id=? AND m.is_active=1');
        $stmt->execute([(int)$id]);
        $medicine = $stmt->fetch();
        if (!$medicine) {
            http_response_code(404);
            render_view('errors/medicine-not-found', 'Introuvable');
            return;
        }
        $stmt = $pdo->prepare('SELECT * FROM medicine_packagings WHERE medicine_id=? AND is_active=1 ORDER BY units_per_pack');
        $stmt->execute([(int)$id]);
        render_view('catalog/show', 'Fiche médicament', ['medicine' => $medicine, 'packagings' => $stmt->fetchAll()]);
    }
}
