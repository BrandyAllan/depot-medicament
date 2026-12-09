<!doctype html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="/css/app.css">
</head>

<body>
    <header class="topbar"><a class="brand" href="/">＋ <span>Dépôt Santé</span></a>
        <nav><a href="/medicaments">Médicaments</a><?php if (current_user()): ?><a href="/ventes">Ventes</a><?php if (in_array(current_user()['role'], ['gestionnaire', 'administrateur'], true)): ?><a href="/gestion/medicaments">Gestion</a><?php endif; ?><?php if (current_user()['role'] === 'administrateur'): ?><a href="/admin/dashboard">Tableau de bord</a><a href="/admin/comptes">Comptes</a><?php endif; ?><a href="/profil">Mon profil</a>
                <form class="inline" method="post" action="/deconnexion"><?= csrf_field() ?><button class="nav-button">Déconnexion</button></form><?php else: ?><a class="nav-login" href="/connexion">Connexion employés</a><?php endif; ?>
        </nav>
    </header>
    <main class="container">
        <div class="breadcrumb">
            <a href="/">Accueil</a>
            <?php if (!empty($breadcrumbs) && is_array($breadcrumbs)): ?>
                <?php foreach ($breadcrumbs as $crumb): ?>
                    <span>/</span>
                    <?php if (!empty($crumb['url'])): ?>
                        <a href="<?= e($crumb['url']) ?>"><?= e($crumb['label']) ?></a>
                    <?php else: ?>
                        <span><?= e($crumb['label']) ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php elseif ($title !== 'Accueil'): ?>
                <span>/</span>
                <?= e($title) ?>
            <?php endif; ?>
        </div>
        <?php if ($flash): ?><div class="alert <?= e($flash[0]) ?>" role="status"><?= e($flash[1]) ?></div><?php endif; ?>
        <?= $content ?>
    </main>
    <footer>Catalogue informatif · Vente et délivrance au point de vente uniquement</footer>
    <script src="/js/app.js" defer></script>
</body>

</html>