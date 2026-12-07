<section class="card">
    <div class="toolbar">
        <div>
            <h1>Ventes</h1>
            <p class="muted">Historique des ventes et paiements au comptoir.</p>
        </div><a class="btn" href="/ventes/nouvelle">+ Nouvelle vente</a>
    </div>
    <form class="filters" method="get" style="margin-top:18px">
        <div class="field"><label>Du</label><input type="date" name="from" value="<?= e($from) ?>"></div>
        <div class="field"><label>Au</label><input type="date" name="to" value="<?= e($to) ?>"></div>
        <div class="field"><label>Trier par</label><select name="sort">
                <option value="recent" <?= $sort === 'recent' ? 'selected' : '' ?>>Plus récentes</option>
                <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Plus anciennes</option>
                <option value="high" <?= $sort === 'high' ? 'selected' : '' ?>>Total décroissant</option>
                <option value="low" <?= $sort === 'low' ? 'selected' : '' ?>>Total croissant</option>
            </select></div>
        <label class="check"><input type="checkbox" name="impayees" value="1" <?= $onlyDue ? 'checked' : '' ?>> Paiements incomplets</label><button class="btn secondary">Filtrer</button>
    </form>
</section>
<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>N° / Date</th>
                <th>Employé</th>
                <th>Client</th>
                <th>Total</th>
                <th>Payé</th>
                <th>Solde</th>
                <th>État</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($sales as $sale): $balance = (int)$sale['total_ar'] - (int)$sale['paid']; ?><tr>
                    <td><a href="/ventes/<?= (int)$sale['id'] ?>">#<?= (int)$sale['id'] ?></a>
                        <div class="footnote"><?= e($sale['created_at']) ?></div>
                    </td>
                    <td><?= e($sale['cashier']) ?></td>
                    <td><?= e($sale['customer_name'] ?? '—') ?><?php if ($sale['contact']): ?><div class="footnote"><?= e($sale['contact']) ?></div><?php endif; ?></td>
                    <td><?= money($sale['total_ar']) ?></td>
                    <td><?= money($sale['paid']) ?></td>
                    <td><?= money($balance) ?></td>
                    <td><?= $balance > 0 ? '<span class="pill warn">À recouvrer</span>' : '<span class="pill">Complet</span>' ?></td>
                </tr><?php endforeach; ?>
            <?php if (!$sales): ?><tr>
                    <td colspan="7" class="empty">Aucune vente sur cette période.</td>
                </tr><?php endif; ?></tbody>
    </table>
</div>
<?php if ($pages > 1): ?><div class="pagination"><?php for ($i = 1; $i <= $pages; $i++): ?><a href="?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&sort=<?= urlencode($sort) ?>&impayees=<?= $onlyDue ? '1' : '0' ?>&page=<?= $i ?>"><?= $i ?></a><?php endfor; ?></div><?php endif; ?>