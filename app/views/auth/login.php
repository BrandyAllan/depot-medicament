<?php
$errEmail = field_error('email');
$errPassword = field_error('password');
$oldEmail = (string) old_value('email', '');
?>
<section class="card" style="max-width:480px;margin:40px auto">
    <h1>Connexion employé</h1>
    <p class="muted">Les comptes sont créés par l’administrateur.</p>

    <form method="post" action="/connexion">
        <?= csrf_field() ?>

        <?php if ($errEmail): ?>
            <small class="field-error" style="color:#c0392b;display:block;margin-top:4px;"><?= e($errEmail) ?></small>
        <?php endif; ?>
        <div class="field">
            <label for="login-email">Adresse e-mail</label>
            <input id="login-email" type="email" name="email" autocomplete="username" value="<?= e($oldEmail) ?>" required>
        </div>

        <?php if ($errPassword): ?>
            <small class="field-error" style="color:#c0392b;display:block;margin-top:4px;"><?= e($errPassword) ?></small>
        <?php endif; ?>
        <div class="field" style="margin-top:12px">
            <label for="login-password">Mot de passe</label>
            <input id="login-password" type="password" name="password" autocomplete="current-password" required>
        </div>
        <p class="footnote" style="margin-top:10px">
            <a href="/mot-de-passe/oublie">Mot de passe oublié ?</a>
        </p>

        <button class="btn" type="submit" style="margin-top:18px">Se connecter</button>
    </form>

    <details style="margin-top:18px">
        <summary style="cursor:pointer">Renvoyer le lien ?</summary>
        <form method="post" action="/verifier-e-mail/renvoyer" style="margin-top:12px">
            <?= csrf_field() ?>
            <div class="field">
                <label for="verification-email">Adresse e-mail</label>
                <input
                    id="verification-email"
                    type="email"
                    name="email"
                    value="<?= e($oldEmail) ?>"
                    autocomplete="email"
                    required
                >
            </div>
            <button class="nav-button" type="submit" style="margin-top:10px">
                Renvoyer le lien
            </button>
        </form>
    </details>
</section>