<?php
class ProfileController
{
    public static function show(): void
    {
        $user = require_roles(['utilisateur', 'gestionnaire', 'administrateur']);
        render_view('profile/index', 'Mon profil', ['user' => $user]);
    }
    public static function update(): void
    {
        $user = require_roles(['utilisateur', 'gestionnaire', 'administrateur']);
        verify_csrf();
        $pdo = db();
        $name = trim($_POST['full_name'] ?? '');
        if (!$name) {
            flash('error', 'Le nom complet est obligatoire.');
            redirect_to('/profil');
        }
        $stmt = $pdo->prepare('UPDATE users SET full_name=? WHERE id=?');
        $stmt->execute([$name, $user['id']]);
        $_SESSION['user']['full_name'] = $name;
        $new = $_POST['new_password'] ?? '';
        if ($new !== '') {
            if (strlen($new) < 10 || $new !== ($_POST['confirm_password'] ?? '')) {
                flash('error', 'Les mots de passe doivent correspondre et contenir au moins 10 caractères.');
                redirect_to('/profil');
            }
            $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id=?');
            $stmt->execute([$user['id']]);
            if (!password_verify($_POST['old_password'] ?? '', $stmt->fetchColumn())) {
                flash('error', 'Le mot de passe actuel est incorrect.');
                redirect_to('/profil');
            }
            $stmt = $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?');
            $stmt->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
        }
        flash('success', 'Profil mis à jour.');
        redirect_to('/profil');
    }
}
