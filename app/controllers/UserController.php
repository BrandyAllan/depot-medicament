<?php

require_once __DIR__ . '/../models/UserModel.php';

class UserController
{

    public static function users(): void
    {
        require_roles(['administrateur']);

        $sort = $_GET['sort'] ?? 'name';
        $dir = strtolower($_GET['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

        $allowedSorts = ['name', 'email', 'role', 'status', 'created_at'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'name';
        }

        $model = new UserModel(db());

        render_view('admin/users', 'Comptes employés', [
            'users' => $model->getAll($sort, $dir),
            'currentUser' => current_user(),
            'sort' => $sort,
            'dir' => $dir,
        ]);
    }

    public static function createUser(): void
    {
        require_roles(['administrateur']);
        verify_csrf();

        $name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? 'utilisateur';

        $allowedRoles = [
            'utilisateur',
            'gestionnaire',
            'administrateur',
        ];

        if (
            $name === ''
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($password) < 10
            || !in_array($role, $allowedRoles, true)
        ) {
            flash(
                'error',
                'Vérifiez les informations : mot de passe de 10 caractères minimum.'
            );
            redirect_to('/admin/comptes');
            return;
        }

        try {
            $userId = (new UserModel(db()))->create(
                $name,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                $role
            );

            $repository = new \app\repositories\UserRepository(db());
            $repository->cleanupOldEmailVerifications();
            $token = bin2hex(random_bytes(32));
            $repository->createEmailVerification(
                $userId,
                $email,
                'register',
                hash('sha256', $token),
                gmdate('Y-m-d H:i:s', time() + 3600)
            );
            AuthController::sendEmailVerificationLink(
                $email,
                $name,
                APP_BASE_URL . '/verifier-e-mail?token=' . rawurlencode($token)
            );

            flash('success', 'Compte créé.');
        } catch (\Throwable $error) {
            error_log($error->getMessage());
            flash(
                'error',
                'Impossible de créer le compte : cet e-mail est peut-être déjà utilisé.'
            );
        }

        redirect_to('/admin/comptes');
    }

    public static function updateRole(string $id): void
    {
        $current = require_roles(['administrateur']);
        verify_csrf();

        $role = $_POST['role'] ?? '';
        $allowedRoles = [
            'utilisateur',
            'gestionnaire',
            'administrateur',
        ];

        if (
            (int) $id === (int) $current['id']
            || !in_array($role, $allowedRoles, true)
        ) {
            flash('error', 'Modification de rôle refusée.');
            redirect_to('/admin/comptes');
            return;
        }

        $updated = (new UserModel(db()))->updateRole((int) $id, $role);

        if ($updated) {
            flash('success', 'Rôle mis à jour.');
        } else {
            flash('error', 'Compte introuvable.');
        }

        redirect_to('/admin/comptes');
    }

    public static function toggleUser(string $id): void
    {
        $current = require_roles(['administrateur']);
        verify_csrf();

        if ((int) $id === (int) $current['id']) {
            flash('error', 'Vous ne pouvez pas désactiver votre propre compte.');
            redirect_to('/admin/comptes');
            return;
        }

        $updated = (new UserModel(db()))->toggleActive((int) $id);

        if ($updated) {
            flash('success', 'État du compte mis à jour.');
        } else {
            flash('error', 'Compte introuvable.');
        }

        redirect_to('/admin/comptes');
    }

    public static function show(): void
    {
        $user = require_roles([
            'utilisateur',
            'gestionnaire',
            'administrateur',
        ]);

        render_view('profile/index', 'Mon profil', [
            'user' => $user,
        ]);
    }

    public static function update(): void
    {
        $user = require_roles([
            'utilisateur',
            'gestionnaire',
            'administrateur',
        ]);

        verify_csrf();

        $name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $newPassword = $_POST['new_password'] ?? '';
        $passwordHash = null;

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Saisissez un nom complet et une adresse e-mail valide.');
            redirect_to('/profil');
            return;
        }

        $model = new UserModel(db());

        if ($newPassword !== '') {
            $confirmation = $_POST['confirm_password'] ?? '';
            $oldPassword = $_POST['old_password'] ?? '';

            if (strlen($newPassword) < 10 || $newPassword !== $confirmation) {
                flash(
                    'error',
                    'Les mots de passe doivent correspondre et contenir au moins 10 caractères.'
                );
                redirect_to('/profil');
                return;
            }

            $currentHash = $model->getPasswordHash((int) $user['id']);

            if (
                $currentHash === false
                || !password_verify($oldPassword, $currentHash)
            ) {
                flash('error', 'Le mot de passe actuel est incorrect.');
                redirect_to('/profil');
                return;
            }

            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        }

        try {
            $emailChanged = strcasecmp($email, (string) $user['email']) !== 0;

            if ($emailChanged) {
                $repository = new \app\repositories\UserRepository(db());
                if (!$repository->emailIsAvailable(strtolower($email), (int) $user['id'])) {
                    flash('error', 'Cette adresse e-mail est déjà utilisée.');
                    redirect_to('/profil');
                    return;
                }

                $model->setPendingEmail((int) $user['id'], strtolower($email));
                $repository->cleanupOldEmailVerifications();
                $token = bin2hex(random_bytes(32));
                $repository->createEmailVerification(
                    (int) $user['id'],
                    strtolower($email),
                    'change_email',
                    hash('sha256', $token),
                    gmdate('Y-m-d H:i:s', time() + 3600)
                );
                AuthController::sendEmailVerificationLink(
                    strtolower($email),
                    $name,
                    APP_BASE_URL . '/verifier-e-mail?token=' . rawurlencode($token)
                );
            }

            $model->updateProfile(
                (int) $user['id'],
                $name,
                (string) $user['email'],
                $passwordHash
            );

            $_SESSION['user']['full_name'] = $name;
            $_SESSION['user']['pending_email'] = $emailChanged ? strtolower($email) : null;

            flash(
                'success',
                $emailChanged
                    ? 'Profil mis à jour. Confirmez la nouvelle adresse avec le lien envoyé.'
                    : 'Profil mis à jour.'
            );
        } catch (\PDOException $error) {
            error_log($error->getMessage());

            if ((int) ($error->errorInfo[1] ?? 0) === 19) {
                flash('error', 'Cette adresse e-mail est déjà utilisée.');
            } else {
                flash('error', 'La mise à jour du profil a échoué.');
            }
        }

        redirect_to('/profil');
    }
}