<?php
class AuthController
{
    public static function showLogin(): void
    {
        render_view('auth/login', 'Connexion');
    }
    public static function login(): void
    {
        verify_csrf();
        $stmt = db()->prepare('SELECT id,full_name,email,password_hash,role,is_active FROM users WHERE email=? COLLATE NOCASE');
        $stmt->execute([trim($_POST['email'] ?? '')]);
        $user = $stmt->fetch();
        if (!$user || !$user['is_active'] || !password_verify($_POST['password'] ?? '', $user['password_hash'])) {
            flash('error', 'Identifiants invalides ou compte désactivé.');
            redirect_to('/connexion');
        }
        session_regenerate_id(true);
        unset($user['password_hash']);
        $_SESSION['user'] = $user;
        flash('success', 'Bienvenue, ' . $user['full_name'] . '.');
        redirect_to('/');
    }
    public static function logout(): void
    {
        verify_csrf();
        $_SESSION = [];
        session_destroy();
        Flight::redirect('/');
    }
}
