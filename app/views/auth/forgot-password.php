<section class="card" style="max-width:480px;margin:40px auto">
    <h1>Réinitialiser le mot de passe</h1>

    <p class="muted">
        Saisissez l’adresse e-mail associée à votre compte.
        Si un compte actif correspond, un lien valable une heure sera envoyé.
    </p>

    <form method="post" action="/mot-de-passe/oublie">
        <?= csrf_field() ?>

        <div class="field">
            <label for="email">Adresse e-mail</label>
            <input
                id="email"
                type="email"
                name="email"
                autocomplete="email"
                required
            >
        </div>

        <div class="actions" style="margin-top:18px">
            <button class="btn">Envoyer le lien</button>
            <a class="btn secondary" href="/connexion">
                Retour à la connexion
            </a>
        </div>
    </form>
</section>