<section class="card">
    <div class="toolbar">
        <div>
            <h1>Tableau de bord</h1>
            <p class="muted">Ventes enregistrées, paiements reçus et soldes à recouvrer.</p>
        </div>
        <form method="get" class="filters">
            <div class="field">
                <label for="dashboard-period">Période du graphique</label>
                <select id="dashboard-period" name="period">
                    <option value="week" <?= $period === 'week' ? 'selected' : '' ?>>Semaine</option>
                    <option value="month" <?= $period === 'month' ? 'selected' : '' ?>>Mois</option>
                    <option value="year" <?= $period === 'year' ? 'selected' : '' ?>>Année</option>
                </select>
            </div>
            <button class="btn secondary" type="submit">Afficher</button>
        </form>
    </div>
</section>

<div class="grid grid-4">
    <section class="card">
        <div class="metric-label">Commandes du jour</div>
        <div class="metric"><?= (int) ($todayOrders ?? 0) ?></div>
    </section>
    <section class="card">
        <div class="metric-label">Commandes en attente</div>
        <div class="metric"><?= (int) ($pendingOrders ?? 0) ?></div>
    </section>
    <section class="card">
        <div class="metric-label">Chiffre d’affaires total</div>
        <div class="metric"><?= money($totalRevenue ?? 0) ?></div>
    </section>
    <section class="card">
        <div class="metric-label">Montant encaissé</div>
        <div class="metric"><?= money($received ?? 0) ?></div>
    </section>
</div>

<div class="grid grid-2" style="margin-top:16px">
    <section class="card">
        <div class="metric-label">Nombre total de ventes</div>
        <div class="metric"><?= (int) ($totalSales ?? 0) ?></div>
    </section>
    <section class="card">
        <div class="metric-label">Solde à recevoir</div>
        <div class="metric"><?= money($outstanding ?? 0) ?></div>
    </section>
</div>

<section class="card">
    <h2>Ventes par <?= $period === 'week' ? 'semaine' : ($period === 'month' ? 'mois' : 'année') ?> · 12 dernières périodes</h2>
    <div class="bar-chart">
        <?php foreach ($chart as $item): ?>
            <?php $height = round((int) $item['revenue'] / $max * 100); ?>
            <div class="bar-item">
                <span class="bar-value"><?= (int) $item['count'] ?> v.</span>
                <div class="bar" style="height:<?= $height ?>%" title="<?= e(money($item['revenue'])) ?>"></div>
                <span class="bar-label"><?= e($item['bucket']) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="footnote">La hauteur représente le chiffre d’affaires enregistré ; le nombre de ventes est affiché au-dessus de chaque barre. Montants en ariary.</p>
</section>

<section class="card">
    <h2>Actions rapides</h2>
    <div class="actions">
        <a class="btn" href="/ventes/nouvelle">Nouvelle vente</a>
        <a class="btn secondary" href="/ventes?impayees=1">Paiements incomplets</a>
        <a class="btn secondary" href="/admin/comptes">Gérer les comptes</a>
    </div>
</section>