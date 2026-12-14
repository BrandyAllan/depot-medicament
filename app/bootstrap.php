<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/config.php';
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('depot_sante');
    session_set_cookie_params(['httponly' => true, 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']);
    session_start();
}
function db(): PDO
{
    static $pdo;
    if (!$pdo) {
        if (!extension_loaded('pdo_sqlite')) throw new RuntimeException('L’extension PDO SQLite de PHP est nécessaire.');
        $pdo = new PDO('sqlite:' . DB_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    }
    return $pdo;
}
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function money($value): string
{
    return number_format((int)$value, 0, ',', ' ') . ' Ar';
}
function csrf_field(): string
{
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return '<input type="hidden" name="_csrf" value="' . e($_SESSION['_csrf']) . '">';
}
function verify_csrf(): void
{
    if (!hash_equals($_SESSION['_csrf'] ?? '', $_POST['_csrf'] ?? '')) {
        http_response_code(419);
        exit('Formulaire expiré. Actualisez la page puis réessayez.');
    }
}
function current_user(): ?array
{
    static $checked = false;
    if (empty($_SESSION['user'])) return null;
    if (!$checked) {
        $checked = true;
        $st = db()->prepare(
            'SELECT id,full_name,email,role,is_active,email_verified_at,pending_email
             FROM users WHERE id=?'
        );
        $st->execute([(int)$_SESSION['user']['id']]);
        $fresh = $st->fetch();
        if (!$fresh || !$fresh['is_active']) {
            unset($_SESSION['user']);
            return null;
        }
        $_SESSION['user'] = $fresh;
    }
    return $_SESSION['user'];
}
function require_roles(array $roles): array
{
    $user = current_user();
    if (!$user) {
        Flight::redirect('/connexion');
        exit;
    }
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        render_view('errors/forbidden', 'Accès refusé');
        exit;
    }
    return $user;
}
function flash(string $type, string $message): void
{
    $_SESSION['_flash'] = [$type, $message];
}
function render_view(string $view, string $title, array $data = []): void
{
    $viewFile = __DIR__ . '/views/' . $view . '.php';
    if (!is_file($viewFile)) throw new RuntimeException('Vue introuvable : ' . $view);
    extract($data, EXTR_SKIP);
    ob_start();
    require $viewFile;
    $content = ob_get_clean();
    $flash = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);
    clear_form_validation_session();
    require __DIR__ . '/views/layout.php';
}
function redirect_to(string $path): void
{
    Flight::redirect($path);
    exit;
}
function stock_for(PDO $pdo, int $medicineId): int
{
    $st = $pdo->prepare('SELECT COALESCE(SUM(quantity_base),0) FROM stock_movements WHERE medicine_id=?');
    $st->execute([$medicineId]);
    return (int)$st->fetchColumn();
}

function set_form_validation(array $errors, array $oldInput): void
{
    $_SESSION['_form_errors'] = $errors;
    $_SESSION['_old_input'] = $oldInput;
}

function field_error(string $field): ?string
{
    return $_SESSION['_form_errors'][$field] ?? null;
}

function old_value(string $field, mixed $default = ''): mixed
{
    if (!isset($_SESSION['_old_input'])) {
        return $default;
    }
    return $_SESSION['_old_input'][$field] ?? $default;
}

function clear_form_validation_session(): void
{
    unset($_SESSION['_form_errors'], $_SESSION['_old_input']);
}

require_once __DIR__ . '/routes.php';
