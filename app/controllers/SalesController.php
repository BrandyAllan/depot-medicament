<?php
class SalesController
{
    public static function create(): void
    {
        require_roles(['utilisateur', 'gestionnaire', 'administrateur']);
        render_view('sales/create', 'Nouvelle vente');
    }
    public static function searchMedicines(): void
    {
        require_roles(['utilisateur', 'gestionnaire', 'administrateur']);
        $pdo = db();
        $like = '%' . trim($_GET['q'] ?? '') . '%';
        $stmt = $pdo->prepare("SELECT m.id,m.name,m.code,m.base_unit,COALESCE((SELECT SUM(quantity_base) FROM stock_movements WHERE medicine_id=m.id),0) stock FROM medicines m WHERE m.is_active=1 AND (m.name LIKE ? OR m.code LIKE ? OR m.active_ingredient LIKE ?) ORDER BY m.name LIMIT 15");
        $stmt->execute([$like, $like, $like]);
        $items = $stmt->fetchAll();
        $packStmt = $pdo->prepare('SELECT id,label,units_per_pack,price_ar FROM medicine_packagings WHERE medicine_id=? AND is_active=1 ORDER BY units_per_pack');
        foreach ($items as &$item) {
            $packStmt->execute([$item['id']]);
            $item['packagings'] = $packStmt->fetchAll();
        }
        unset($item);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($items, JSON_UNESCAPED_UNICODE);
    }
    public static function index(): void
    {
        require_roles(['utilisateur', 'gestionnaire', 'administrateur']);
        $pdo = db();
        $from = $_GET['from'] ?? '';
        $to = $_GET['to'] ?? '';
        $onlyDue = !empty($_GET['impayees']);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $sort = $_GET['sort'] ?? 'recent';
        $orders = ['recent' => 's.created_at DESC', 'oldest' => 's.created_at ASC', 'high' => 's.total_ar DESC', 'low' => 's.total_ar ASC'];
        if (!isset($orders[$sort])) $sort = 'recent';
        $where = [];
        $params = [];
        if ($from) {
            $where[] = 'date(s.created_at)>=date(?)';
            $params[] = $from;
        }
        if ($to) {
            $where[] = 'date(s.created_at)<=date(?)';
            $params[] = $to;
        }
        if ($onlyDue) $where[] = 's.total_ar>COALESCE((SELECT SUM(p.amount_ar) FROM payments p WHERE p.sale_id=s.id),0)';
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $count = $pdo->prepare('SELECT COUNT(*) FROM sales s' . $whereSql);
        $count->execute($params);
        $pages = max(1, (int)ceil((int)$count->fetchColumn() / 25));
        $page = min($page, $pages);
        $offset = ($page - 1) * 25;
        $stmt = $pdo->prepare('SELECT s.*,u.full_name cashier,c.full_name customer_name,c.contact,COALESCE((SELECT SUM(p.amount_ar) FROM payments p WHERE p.sale_id=s.id),0) paid FROM sales s JOIN users u ON u.id=s.created_by LEFT JOIN customers c ON c.id=s.customer_id' . $whereSql . ' ORDER BY ' . $orders[$sort] . " LIMIT 25 OFFSET $offset");
        $stmt->execute($params);
        render_view('sales/index', 'Ventes', ['sales' => $stmt->fetchAll(), 'from' => $from, 'to' => $to, 'onlyDue' => $onlyDue, 'sort' => $sort, 'pages' => $pages]);
    }
    public static function store(): void
    {
        $user = require_roles(['utilisateur', 'gestionnaire', 'administrateur']);
        verify_csrf();
        $pdo = db();
        $medicineIds = $_POST['medicine_id'] ?? [];
        $packagingIds = $_POST['packaging_id'] ?? [];
        $quantities = $_POST['quantity'] ?? [];
        $lines = [];
        $total = 0;
        foreach ($medicineIds as $index => $rawId) {
            $medicineId = (int)$rawId;
            $packagingId = (int)($packagingIds[$index] ?? 0);
            $quantity = (int)($quantities[$index] ?? 0);
            if ($medicineId < 1 || $packagingId < 1 || $quantity < 1) continue;
            $stmt = $pdo->prepare('SELECT m.id,m.name,m.base_unit,m.is_active,p.id packaging_id,p.label,p.units_per_pack,p.price_ar FROM medicines m JOIN medicine_packagings p ON p.medicine_id=m.id WHERE m.id=? AND p.id=? AND m.is_active=1 AND p.is_active=1');
            $stmt->execute([$medicineId, $packagingId]);
            $line = $stmt->fetch();
            if (!$line) {
                flash('error', 'Un médicament ou un conditionnement n’est plus disponible.');
                redirect_to('/ventes/nouvelle');
            }
            $line['qty'] = $quantity;
            $line['line_total'] = $quantity * (int)$line['price_ar'];
            $total += $line['line_total'];
            $lines[] = $line;
        }
        if (!$lines) {
            flash('error', 'Ajoutez au moins un médicament à la vente.');
            redirect_to('/ventes/nouvelle');
        }
        $paid = max(0, (int)($_POST['paid_now'] ?? 0));
        if ($paid > $total) {
            flash('error', 'Le montant reçu dépasse le total de la vente.');
            redirect_to('/ventes/nouvelle');
        }
        $customerName = '';
        $customerContact = '';
        if ($paid < $total) {
            $customerName = trim($_POST['customer_name'] ?? '');
            $customerContact = trim($_POST['customer_contact'] ?? '');
            if ($customerName === '' || $customerContact === '') {
                flash('error', 'Le nom et le contact sont obligatoires pour une vente payée par tranche.');
                redirect_to('/ventes/nouvelle');
            }
        }
        try {
            $pdo->beginTransaction();
            $customerId = null;
            if ($customerName !== '') {
                $stmt = $pdo->prepare('SELECT id FROM customers WHERE full_name=? COLLATE NOCASE AND contact=? LIMIT 1');
                $stmt->execute([$customerName, $customerContact]);
                $customerId = $stmt->fetchColumn();
                if (!$customerId) {
                    $stmt = $pdo->prepare('INSERT INTO customers(full_name,contact) VALUES(?,?)');
                    $stmt->execute([$customerName, $customerContact]);
                    $customerId = $pdo->lastInsertId();
                }
            }
            $demanded = [];
            foreach ($lines as $line) {
                $id = $line['id'];
                $demanded[$id]['qty'] = ($demanded[$id]['qty'] ?? 0) + $line['qty'] * (int)$line['units_per_pack'];
                $demanded[$id]['name'] = $line['name'];
            }
            foreach ($demanded as $id => $need) if (stock_for($pdo, (int)$id) < $need['qty']) throw new RuntimeException('Stock insuffisant pour ' . $need['name'] . '.');
            $stmt = $pdo->prepare('INSERT INTO sales(created_by,customer_id,total_ar) VALUES(?,?,?)');
            $stmt->execute([$user['id'], $customerId, $total]);
            $saleId = (int)$pdo->lastInsertId();
            foreach ($lines as $line) {
                $stmt = $pdo->prepare('INSERT INTO sale_lines(sale_id,medicine_id,packaging_id,medicine_name_snapshot,packaging_label_snapshot,units_per_pack_snapshot,quantity_packs,unit_price_ar,line_total_ar) VALUES(?,?,?,?,?,?,?,?,?)');
                $stmt->execute([$saleId, $line['id'], $line['packaging_id'], $line['name'], $line['label'], $line['units_per_pack'], $line['qty'], $line['price_ar'], $line['line_total']]);
                $lineId = (int)$pdo->lastInsertId();
                $stmt = $pdo->prepare("INSERT INTO stock_movements(medicine_id,kind,quantity_base,sale_line_id,created_by) VALUES(?,'sale',?,?,?)");
                $stmt->execute([$line['id'], -$line['qty'] * (int)$line['units_per_pack'], $lineId, $user['id']]);
            }
            if ($paid > 0) {
                $stmt = $pdo->prepare('INSERT INTO payments(sale_id,received_by,amount_ar,method) VALUES(?,?,?,?)');
                $stmt->execute([$saleId, $user['id'], $paid, trim($_POST['payment_method'] ?? 'Espèces')]);
            }
            $pdo->commit();
            flash('success', 'Vente n°' . $saleId . ' enregistrée. Stock mis à jour.');
            redirect_to('/ventes/' . $saleId);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', $error instanceof RuntimeException ? $error->getMessage() : 'La vente n’a pas pu être enregistrée.');
            redirect_to('/ventes/nouvelle');
        }
    }
    public static function show(string $id): void
    {
        require_roles(['utilisateur', 'gestionnaire', 'administrateur']);
        $pdo = db();
        $stmt = $pdo->prepare('SELECT s.*,u.full_name cashier,c.full_name customer,c.contact,COALESCE((SELECT SUM(amount_ar) FROM payments WHERE sale_id=s.id),0) paid FROM sales s JOIN users u ON u.id=s.created_by LEFT JOIN customers c ON c.id=s.customer_id WHERE s.id=?');
        $stmt->execute([(int)$id]);
        $sale = $stmt->fetch();
        if (!$sale) {
            http_response_code(404);
            render_view('errors/sale-not-found', 'Introuvable');
            return;
        }
        $stmt = $pdo->prepare('SELECT * FROM sale_lines WHERE sale_id=?');
        $stmt->execute([(int)$id]);
        $lines = $stmt->fetchAll();
        $stmt = $pdo->prepare('SELECT p.*,u.full_name FROM payments p JOIN users u ON u.id=p.received_by WHERE p.sale_id=? ORDER BY p.received_at');
        $stmt->execute([(int)$id]);
        $payments = $stmt->fetchAll();
        render_view('sales/show', 'Détail vente', ['sale' => $sale, 'lines' => $lines, 'payments' => $payments, 'balance' => (int)$sale['total_ar'] - (int)$sale['paid']]);
    }
    public static function receivePayment(string $id): void
    {
        $user = require_roles(['utilisateur', 'gestionnaire', 'administrateur']);
        verify_csrf();
        $pdo = db();
        $amount = (int)($_POST['amount_ar'] ?? 0);
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT s.total_ar,COALESCE(SUM(p.amount_ar),0) paid FROM sales s LEFT JOIN payments p ON p.sale_id=s.id WHERE s.id=? GROUP BY s.id');
            $stmt->execute([(int)$id]);
            $sale = $stmt->fetch();
            if (!$sale) throw new RuntimeException('Vente introuvable.');
            $balance = (int)$sale['total_ar'] - (int)$sale['paid'];
            if ($amount < 1 || $amount > $balance) throw new RuntimeException('Le paiement dépasse le solde restant.');
            $stmt = $pdo->prepare('INSERT INTO payments(sale_id,received_by,amount_ar,method) VALUES(?,?,?,?)');
            $stmt->execute([(int)$id, $user['id'], $amount, trim($_POST['method'] ?? 'Espèces')]);
            $pdo->commit();
            flash('success', 'Paiement enregistré.');
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', $error->getMessage());
        }
        redirect_to('/ventes/' . (int)$id);
    }
}
