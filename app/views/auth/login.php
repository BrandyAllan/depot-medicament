<section class="card" style="max-width:480px;margin:40px auto">
    <h1>Connexion employé</h1>
    <p class="muted">Les comptes sont créés par l’administrateur.</p>
    <form method="post" action="/connexion"><?= csrf_field() ?><div class="field"><label>Adresse e-mail</label><input type="email" name="email" autocomplete="username" required></div>
        <div class="field" style="margin-top:12px"><label>Mot de passe</label><input type="password" name="password" autocomplete="current-password" required></div><button class="btn" style="margin-top:18px">Se connecter</button>
    </form>
</section>