<section class="card" style="max-width:480px;margin:40px auto">
    <?php if (!$validToken): ?>
        <h1>Lien invalide ou expiré</h1>

        <p class="muted">
            Ce lien ne peut plus être utilisé. Demandez-en un nouveau pour continuer.
        </p>

        <a class="btn" href="/mot-de-passe/oublie">
            Demander un nouveau lien
        </a>
    <?php else: ?>
        <h1>Choisir un nouveau mot de passe</h1>

        <p class="muted">
            Le nouveau mot de passe doit contenir au moins 10 caractères.
        </p>

        <form method="post" action="/mot-de-passe/reinitialiser">
            <?= csrf_field() ?>

            <input
                type="hidden"
                name="token"
                value="<?= e($token) ?>"
            >

            <div class="field">
                <label for="password">Nouveau mot de passe</label>
                <input
                    id="password"
                    type="password"
                    name="password"
                    minlength="10"
                    autocomplete="new-password"
                    required
                >
            </div>

            <div class="field" style="margin-top:12px">
                <label for="confirm_password">
                    Confirmer le nouveau mot de passe
                </label>
                <input
                    id="confirm_password"
                    type="password"
                    name="confirm_password"
                    minlength="10"
                    autocomplete="new-password"
                    required
                >
            </div>

            <button class="btn" style="margin-top:18px">
                Enregistrer le nouveau mot de passe
            </button>
        </form>
    <?php endif; ?>
</section>