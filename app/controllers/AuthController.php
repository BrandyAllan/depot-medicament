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

        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $old = ['email' => $email];
        $errors = [];

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Veuillez saisir une adresse e-mail valide.';
        }

        if ($password === '') {
            $errors['password'] = 'Veuillez saisir votre mot de passe.';
        }

        if ($errors) {
            set_form_validation($errors, $old);
            flash('error', 'Veuillez vérifier vos identifiants.');
            redirect_to('/connexion');
        }

        $stmt = db()->prepare('SELECT id,full_name,email,password_hash,role,is_active FROM users WHERE email=? COLLATE NOCASE');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !$user['is_active'] || !password_verify($password, $user['password_hash'])) {
            set_form_validation([
                'email'    => 'Adresse e-mail ou mot de passe incorrect.',
            ], $old);
            flash('error', 'Veuillez corriger les champs signalés.');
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