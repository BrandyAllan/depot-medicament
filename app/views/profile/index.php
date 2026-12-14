<section class="card" style="max-width:650px">
    <h1>Mon profil</h1>
    <form method="post" action="/profil" class="form-grid"><?= csrf_field() ?>
        <div class="field">
            <label>Nom complet</label>
            <input name="full_name" value="<?= e($user['full_name']) ?>" required>
        </div>
        <div class="field">
            <label for="email">E-mail</label>
            <input
                id="email"
                type="email"
                name="email"
                value="<?= e($user['email']) ?>"
                required
            >
        </div>
        <?php if (!empty($user['pending_email'])): ?>
            <div class="field full">
                <p class="muted">
                    Nouvelle adresse en attente de confirmation : <?= e($user['pending_email']) ?>
                </p>
                <form method="post" action="/verifier-e-mail/renvoyer" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="email" value="<?= e($user['email']) ?>">
                    <button class="nav-button" type="submit">Renvoyer le lien</button>
                </form>
            </div>
        <?php elseif (empty($user['email_verified_at'])): ?>
            <div class="field full">
                <p class="muted">Cette adresse e-mail n'est pas encore vérifiée.</p>
            </div>
        <?php endif; ?>
        <div class="field full">
            <h2>Changer de mot de passe</h2><label>Mot de passe actuel</label><input type="password" name="old_password" autocomplete="current-password">
        </div>
        <div class="field"><label>Nouveau mot de passe (10 caractères min.)</label><input type="password" name="new_password" minlength="10" autocomplete="new-password"></div>
        <div class="field"><label>Confirmer le nouveau mot de passe</label><input type="password" name="confirm_password" minlength="10" autocomplete="new-password"></div>
        <div class="field full"><button class="btn">Enregistrer le profil</button></div>
    </form>
</section>