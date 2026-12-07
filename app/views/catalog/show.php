<section class="card">
    <div class="card-title">
        <div>
            <span class="pill">
                <?= e($medicine['category'] ?? 'Médicament') ?>
            </span>
            <h1 style="margin-top:14px">
                <?= e($medicine['name']) ?>
            </h1>
            <p class="muted">
                <?= e(trim(($medicine['active_ingredient'] ?? '') . ' ' . ($medicine['strength'] ?? ''))) ?>
            </p>
        </div>

        <span class="pill <?= $medicine['prescription_required'] ? 'warn' : '' ?>">
            <?= $medicine['prescription_required'] ? 'Ordonnance requise' : 'Sans ordonnance requise' ?>
        </span>
    </div>

    <div class="grid grid-3">
        <div>
            <div class="metric-label">Forme</div>
            <strong><?= e($medicine['dosage_form']) ?></strong>
        </div>
        <div>
            <div class="metric-label">Etat stock</div>
            <?php if ($medicine['stock'] <= 0): ?>
                <strong class="warn">Indisponible</strong>
            <?php else: ?>
                <strong class="pill">Disponible</strong>
            <?php endif; ?>
        </div>
        <div>
            <div class="metric-label">Code</div>
            <strong><?= e($medicine['code']) ?></strong>
        </div>
    </div>
    <div class="divider"></div>
    <h2>Conditionnements et prix</h2>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Conditionnement</th>
                    <th>Contenu</th>
                    <th>Prix</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($packagings as $pack): ?>
                    <tr>
                        <td><?= e($pack['label']) ?></td>
                        <td><?= (int)$pack['units_per_pack'] ?> <?= e($medicine['base_unit']) ?></td>
                        <td><strong><?= money($pack['price_ar']) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="footnote">Les prix et le stock peuvent évoluer. Vérifiez-les auprès du point de vente. Cette fiche ne constitue pas un conseil médical.</p>
    <a class="btn secondary" href="/medicaments">← Retour au catalogue</a>
</section>
