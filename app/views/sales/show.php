<section class="card">
    <div class="toolbar">
        <div>
            <h1>Vente n°<?= (int)($sale['id'] ?? 0) ?></h1>
            <p class="muted"><?= e($sale['created_at'] ?? '') ?> · enregistrée par <?= e($sale['cashier'] ?? '') ?></p>
        </div>
        <a class="btn secondary" href="/ventes">← Retour aux ventes</a>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Médicament</th>
                    <th>Conditionnement</th>
                    <th>Quantité</th>
                    <th>Prix</th>
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lines ?? [] as $line): ?>
                    <tr>
                        <td><?= e($line['medicine_name_snapshot'] ?? '') ?></td>
                        <td><?= e($line['packaging_label_snapshot'] ?? '') ?></td>
                        <td><?= (int)($line['quantity_packs'] ?? 0) ?></td>
                        <td><?= money($line['unit_price'] ?? $line['unit_price_ar'] ?? 0) ?></td>
                        <td><?= money($line['line_total'] ?? $line['line_total_ar'] ?? 0) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="grid grid-3" style="margin-top:18px">
        <div>
            <div class="metric-label">Total vente</div>
            <strong><?= money($sale['total_ar'] ?? 0) ?></strong>
        </div>
        <div>
            <div class="metric-label">Total payé</div>
            <strong><?= money($sale['paid'] ?? 0) ?></strong>
        </div>
        <div>
            <div class="metric-label">Solde restant</div>
            <strong><?= money($balance ?? 0) ?></strong>
        </div>
    </div>
    <?php if (!empty($sale['customer'])): ?>
        <p class="muted">Client : <?= e($sale['customer']) ?> · <?= e($sale['contact'] ?? '') ?></p>
    <?php endif; ?>
    <div class="divider"></div>
    <h2>Historique des paiements</h2>
    <?php if (empty($payments)): ?>
        <p class="muted">Aucun paiement enregistré.</p>
    <?php endif; ?>
    <?php foreach ($payments ?? [] as $payment): ?>
        <p><?= e($payment['received_at'] ?? '') ?> · <?= e($payment['full_name'] ?? '') ?> · <?= e($payment['method'] ?? '') ?> · <strong><?= money($payment['amount_ar'] ?? 0) ?></strong></p>
    <?php endforeach; ?>
    <?php if (($balance ?? 0) > 0): ?>
        <form method="post" action="/ventes/<?= (int)($sale['id'] ?? 0) ?>/paiement" class="form-grid">
            <?= csrf_field() ?>
            <div class="field">
                <label>Nouveau paiement (Ar) · maximum <?= money($balance) ?></label>
                <input name="amount_ar" type="number" min="1" max="<?= (int)$balance ?>" required>
            </div>
            <div class="field">
                <label>Moyen de paiement</label>
                <select name="method">
                    <option>Espèces</option>
                    <option>Mobile Money</option>
                    <option>Virement</option>
                    <option>Autre</option>
                </select>
            </div>
            <div><button class="btn">Enregistrer le paiement</button></div>
        </form>
    <?php endif; ?>
</section>