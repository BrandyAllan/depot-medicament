<?php
class AdminController
{
    public static function dashboard(): void
    {
        require_roles(['administrateur']);
        $pdo = db();
        $period = $_GET['period'] ?? 'month';
        $formats = ['week' => ['%Y-W%W'], 'month' => ['%Y-%m'], 'year' => ['%Y']];
        if (!isset($formats[$period])) $period = 'month';
        $group = $formats[$period][0];
        $stmt = $pdo->prepare("SELECT strftime('$group',created_at) bucket,COUNT(*) count,SUM(total_ar) revenue FROM sales GROUP BY bucket ORDER BY bucket DESC LIMIT 12");
        $stmt->execute();
        $chart = array_reverse($stmt->fetchAll());
        $totalSales = (int)$pdo->query('SELECT COUNT(*) FROM sales')->fetchColumn();
        $totalRevenue = (int)$pdo->query('SELECT COALESCE(SUM(total_ar),0) FROM sales')->fetchColumn();
        $received = (int)$pdo->query('SELECT COALESCE(SUM(amount_ar),0) FROM payments')->fetchColumn();
        $outstanding = (int)$pdo->query('SELECT COALESCE(SUM(s.total_ar-COALESCE(p.paid,0)),0) FROM sales s LEFT JOIN (SELECT sale_id,SUM(amount_ar) paid FROM payments GROUP BY sale_id) p ON p.sale_id=s.id')->fetchColumn();
        $max = 1;
        foreach ($chart as $item) $max = max($max, (int)$item['revenue']);
        render_view('admin/dashboard', 'Tableau de bord', compact('period', 'chart', 'totalSales', 'totalRevenue', 'received', 'outstanding', 'max'));
    }
    public static function users(): void
    {
        require_roles(['administrateur']);
        $users = db()->query('SELECT id,full_name,email,role,is_active,created_at FROM users ORDER BY full_name')->fetchAll();
        render_view('admin/users', 'Comptes employés', ['users' => $users, 'currentUser' => current_user()]);
    }
    public static function createUser(): void
    {
        require_roles(['administrateur']);
        verify_csrf();
        $name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? 'utilisateur';
        if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10 || !in_array($role, ['utilisateur', 'gestionnaire', 'administrateur'], true)) {
            flash('error', 'Vérifiez les informations : mot de passe de 10 caractères minimum.');
            redirect_to('/admin/comptes');
        }
        try {
            $stmt = db()->prepare('INSERT INTO users(full_name,email,password_hash,role) VALUES(?,?,?,?)');
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
            flash('success', 'Compte créé.');
        } catch (Throwable $error) {
            flash('error', 'Impossible de créer le compte : cet e-mail est peut-être déjà utilisé.');
        }
        redirect_to('/admin/comptes');
    }
    public static function updateRole(string $id): void
    {
        $current = require_roles(['administrateur']);
        verify_csrf();
        $role = $_POST['role'] ?? '';
        if ((int)$id === (int)$current['id'] || !in_array($role, ['utilisateur', 'gestionnaire', 'administrateur'], true)) {
            flash('error', 'Modification de rôle refusée.');
            redirect_to('/admin/comptes');
        }
        db()->prepare('UPDATE users SET role=? WHERE id=?')->execute([$role, (int)$id]);
        flash('success', 'Rôle mis à jour.');
        redirect_to('/admin/comptes');
    }
    public static function toggleUser(string $id): void
    {
        $current = require_roles(['administrateur']);
        verify_csrf();
        if ((int)$id === (int)$current['id']) {
            flash('error', 'Vous ne pouvez pas désactiver votre propre compte.');
            redirect_to('/admin/comptes');
        }
        db()->prepare('UPDATE users SET is_active=CASE is_active WHEN 1 THEN 0 ELSE 1 END WHERE id=?')->execute([(int)$id]);
        flash('success', 'État du compte mis à jour.');
        redirect_to('/admin/comptes');
    }
}
