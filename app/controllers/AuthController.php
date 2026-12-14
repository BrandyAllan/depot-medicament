<?php

use app\repositories\UserRepository;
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

        $stmt = db()->prepare(
            'SELECT id,full_name,email,password_hash,role,is_active,email_verified_at,pending_email
             FROM users WHERE email=? COLLATE NOCASE'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !$user['is_active'] || !password_verify($password, $user['password_hash'])) {
            set_form_validation([
                'email'    => 'Adresse e-mail ou mot de passe incorrect.',
            ], $old);
            flash('error', 'Veuillez corriger les champs signalés.');
            redirect_to('/connexion');
        }

        if (empty($user['email_verified_at'])) {
            set_form_validation([
                'email' => 'Votre adresse e-mail doit être vérifiée avant la connexion.',
            ], $old);
            flash('error', 'Veuillez vérifier votre adresse e-mail avant de vous connecter.');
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

    public static function verifyEmail(): void
    {
        $token = trim($_GET['token'] ?? '');
        $loggedIn = current_user();
        $pendingEmail = $loggedIn['pending_email'] ?? null;
        $valid = $token !== ''
            && (new UserRepository(db()))
                ->consumeEmailVerification(hash('sha256', $token));

        if (!$valid) {
            flash(
                'error',
                'Ce lien est invalide, expiré, déjà utilisé ou l’adresse est maintenant utilisée.'
            );
            redirect_to('/connexion');
            return;
        }

        if ($loggedIn) {
            $_SESSION['user']['email_verified_at'] = gmdate('Y-m-d H:i:s');
            if ($pendingEmail) {
                $_SESSION['user']['email'] = $pendingEmail;
            }
            $_SESSION['user']['pending_email'] = null;
        }

        flash('success', 'Votre adresse e-mail a été vérifiée.');
        redirect_to(current_user() ? '/profil' : '/connexion');
    }

    public static function requestEmailVerification(): void
    {
        verify_csrf();

        $email = strtolower(trim($_POST['email'] ?? ''));
        $repository = new UserRepository(db());
        $repository->cleanupOldEmailVerifications();

        $account = $email !== '' ? $repository->findActiveByEmail($email) : false;
        $targetEmail = $account['pending_email']
            ?? ($account['email_verified_at'] ? null : $account['email'] ?? null);

        if ($account && $targetEmail) {
            $purpose = $account['pending_email'] ? 'change_email' : 'register';
            $token = bin2hex(random_bytes(32));
            $repository->createEmailVerification(
                (int) $account['id'],
                (string) $targetEmail,
                $purpose,
                hash('sha256', $token),
                gmdate('Y-m-d H:i:s', time() + 3600)
            );

            self::sendEmailVerificationLink(
                (string) $targetEmail,
                (string) $account['full_name'],
                APP_BASE_URL . '/verifier-e-mail?token=' . rawurlencode($token)
            );
        }

        flash(
            'success',
            'Si une vérification est nécessaire pour cette adresse, un nouveau lien a été envoyé.'
        );
        redirect_to('/connexion');
    }

    public static function sendEmailVerificationLink(
        string $email,
        string $name,
        string $url
    ): void 
    {
        $subjectText = 'Vérification de votre adresse e-mail · ' . APP_NAME;
        $subject = '=?UTF-8?B?' . base64_encode($subjectText) . '?=';
        $message = "Bonjour $name,\n\n"
            . "Pour vérifier cette adresse e-mail, ouvrez ce lien dans l'heure :\n"
            . "$url\n\n"
            . "Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.";
        $headers = 'From: ' . PASSWORD_RESET_MAIL_FROM . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n";

        if (EMAIL_VERIFICATION_MAIL_MODE === 'real') {
            if (!mail($email, $subject, $message, $headers)) {
                error_log('Échec de l’envoi de l’e-mail de vérification.');
            }
            return;
        }

        error_log(
            "[SIMULATION E-MAIL VERIFICATION] Destinataire: $email | Lien: $url"
        );
    }


    public static function showForgotPassword(): void
    {
        render_view('auth/forgot-password', 'Mot de passe oublié');
    }

    public static function requestPasswordReset(): void
    {
        verify_csrf();

        $email = strtolower(trim($_POST['email'] ?? ''));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Saisissez une adresse e-mail valide.');
            redirect_to('/mot-de-passe/oublie');
            return;
        }

        $repository = new UserRepository(db());
        $repository->cleanupOldPasswordResetRequests();

        // Les adresses sont hachées dans la table de limitation.
        $emailHash = hash('sha256', $email);
        $ipHash = hash(
            'sha256',
            (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')
        );

        $counts = $repository->countRecentPasswordResetRequests(
            $emailHash,
            $ipHash
        );

        $repository->recordPasswordResetRequest($emailHash, $ipHash);

        // Maximum : 3 demandes par e-mail et 10 par IP sur 15 minutes.
        if ($counts['email'] >= 3 || $counts['ip'] >= 10) {
            flash(
                'error',
                'Vous avez atteint la limite de demandes.'
            );
            redirect_to('/connexion');
            return;
        }

        $account = $repository->findActiveByEmail($email);

        if ($account) {
            // Le jeton brut ne sera jamais stocké dans la base.
            $token = bin2hex(random_bytes(32));

            $repository->createPasswordReset(
                (int) $account['id'],
                hash('sha256', $token),
                gmdate('Y-m-d H:i:s', time() + 3600)
            );

            $resetUrl = APP_BASE_URL
                . '/mot-de-passe/reinitialiser?token='
                . rawurlencode($token);

            self::sendPasswordResetLink(
                $account['email'],
                $account['full_name'],
                $resetUrl
            );
        }

        flash(
            'success',
            'Si un compte actif correspond à cette adresse, un lien de réinitialisation sera envoyé.'
        );
        redirect_to('/connexion');
    }

    public static function showResetPassword(): void
    {
        $token = trim($_GET['token'] ?? '');

        $validToken = $token !== ''
            && (new UserRepository(db()))
                ->hasValidPasswordReset(hash('sha256', $token));

        render_view('auth/reset-password', 'Nouveau mot de passe', [
            'token' => $token,
            'validToken' => $validToken,
        ]);
    }

    public static function resetPassword(): void
    {
        verify_csrf();

        $token = trim($_POST['token'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmation = $_POST['confirm_password'] ?? '';

        if (strlen($password) < 10 || $password !== $confirmation) {
            flash(
                'error',
                'Les mots de passe doivent correspondre et contenir au moins 10 caractères.'
            );

            redirect_to(
                '/mot-de-passe/reinitialiser?token=' . rawurlencode($token)
            );
            return;
        }

        $repository = new UserRepository(db());

        $updated = $token !== ''
            && $repository->consumePasswordReset(
                hash('sha256', $token),
                password_hash($password, PASSWORD_DEFAULT)
            );

        if (!$updated) {
            flash(
                'error',
                'Ce lien est invalide, expiré ou a déjà été utilisé. Demandez un nouveau lien.'
            );
            redirect_to('/mot-de-passe/oublie');
            return;
        }

        flash(
            'success',
            'Votre mot de passe a été réinitialisé. Vous pouvez vous connecter.'
        );
        redirect_to('/connexion');
    }

    private static function sendPasswordResetLink(
        string $email,
        string $name,
        string $url
    ): void {
        $subjectText = 'Réinitialisation de votre mot de passe · ' . APP_NAME;
        $subject = '=?UTF-8?B?' . base64_encode($subjectText) . '?=';

        $message = "Bonjour $name,\n\n"
            . "Pour choisir un nouveau mot de passe, ouvrez ce lien dans l'heure :\n"
            . "$url\n\n"
            . "Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.";

        $headers = 'From: ' . PASSWORD_RESET_MAIL_FROM . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n";

        if (PASSWORD_RESET_MAIL_MODE === 'real') {
            if (!mail($email, $subject, $message, $headers)) {
                error_log('Échec de l’envoi de l’e-mail de réinitialisation.');
            }

            return;
        }

        // Mode simulé : le lien est écrit dans le journal PHP, pas affiché sur la page.
        error_log(
            "[SIMULATION E-MAIL RESET] Destinataire: $email | Lien: $url"
        );
    }
}