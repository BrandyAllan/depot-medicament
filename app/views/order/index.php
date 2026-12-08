<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

$from = $from ?? '';
$to = $to ?? '';
$sort = $sort ?? 'recent';
$onlyDue = (bool) ($onlyDue ?? false);
$pages = (int) ($pages ?? 1);
$sales = $sales ?? [];
?>
<section class="card">
    <div class="toolbar">
        <div>
            <h1>Ventes</h1>
            <p class="muted">Historique des ventes et paiements au comptoir.</p>
        </div>
        <a class="btn" href="/ventes/nouvelle">+ Nouvelle vente</a>
    </div>

    <form class="filters" method="get" action="/ventes" style="margin-top:18px">
        <div class="field">
            <label>Du</label>
            <input type="date" name="from" value="<?= e($from) ?>">
        </div>
        <div class="field">
            <label>Au</label>
            <input type="date" name="to" value="<?= e($to) ?>">
        </div>
        <div class="field">
            <label>Trier par</label>
            <select name="sort">
                <option value="recent" <?= $sort === 'recent' ? 'selected' : '' ?>>Plus récentes</option>
                <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Plus anciennes</option>
                <option value="high" <?= $sort === 'high' ? 'selected' : '' ?>>Total décroissant</option>
                <option value="low" <?= $sort === 'low' ? 'selected' : '' ?>>Total croissant</option>
            </select>
        </div>
        <label class="check">
            <input type="checkbox" name="impayees" value="1" <?= $onlyDue ? 'checked' : '' ?>>
            Paiements incomplets
        </label>
        <button class="btn secondary" type="submit">Filtrer</button>
    </form>
</section>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>N° / Date</th>
                <th>Employé</th>
                <th>Client</th>
                <th>Lignes</th>
                <th>Total</th>
                <th>Payé</th>
                <th>Solde</th>
                <th>État</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($sales as $sale): ?>
                <?php
                $id = (int) ($sale['id'] ?? 0);
                $totalAr = (int) ($sale['total_ar'] ?? 0);
                $paid = (int) ($sale['paid'] ?? 0);
                $balance = max(0, $totalAr - $paid);
                $cashier = (string) ($sale['created_by_name'] ?? $sale['cashier'] ?? '—');
                $customerName = $sale['customer_name'] ?? null;
                $contact = (string) ($sale['contact'] ?? '');
                $linesCount = (int) ($sale['lines_count'] ?? 0);
                $status = (string) ($sale['status'] ?? 'draft');
                ?>
                <tr>
                    <td>
                        <a href="/ventes/<?= $id ?>">#<?= $id ?></a>
                        <div class="footnote"><?= e((string) ($sale['created_at'] ?? '')) ?></div>
                    </td>
                    <td><?= e($cashier) ?></td>
                    <td>
                        <?= e($customerName ?: '—') ?>
                        <?php if ($contact !== ''): ?>
                            <div class="footnote"><?= e($contact) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?= $linesCount ?></td>
                    <td><?= money($totalAr) ?></td>
                    <td><?= money($paid) ?></td>
                    <td><?= money($balance) ?></td>
                    <td>
                        <?php if ($status === 'cancelled'): ?>
                            <span class="pill warn">Annulée</span>
                        <?php elseif ($balance > 0): ?>
                            <span class="pill warn">À recouvrer</span>
                        <?php else: ?>
                            <span class="pill">Complet</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>

            <?php if (!$sales): ?>
                <tr>
                    <td colspan="8" class="empty">Aucune vente sur cette période.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php if ($pages > 1): ?>
    <div class="pagination">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
            <a href="?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&sort=<?= urlencode($sort) ?>&impayees=<?= $onlyDue ? '1' : '0' ?>&page=<?= $i ?>"><?= $i ?></a>
        <?php endfor; ?>
    </div>
<?php endif; ?>