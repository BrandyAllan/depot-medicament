<section class="card">
    <div class="toolbar">
        <div>
            <h1>Catalogue des médicaments</h1>
            <p class="muted">Recherche par nom, code, principe actif ou dosage.</p>
        </div>
        <form class="filters" method="get">
            <div class="field"><label for="q">Recherche</label><input id="q" name="q" value="<?= e($q) ?>" placeholder="Ex. paracétamol"></div><button class="btn">Rechercher</button>
        </form>
    </div>
</section>
<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Médicament</th>
                <th>Catégorie</th>
                <th>Forme / dosage</th>
                <th>Ordonnance</th>
                <th>Stock</th>
                <th>Prix à partir de</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($medicines as $medicine): ?><tr>
                    <td><a href="/medicaments/<?= (int)$medicine['id'] ?>"><strong><?= e($medicine['name']) ?></strong></a>
                        <div class="footnote"><?= e($medicine['code']) ?></div>
                    </td>
                    <td><?= e($medicine['category'] ?? '—') ?></td>
                    <td><?= e(trim(($medicine['dosage_form'] ?? '') . ' ' . ($medicine['strength'] ?? ''))) ?></td>
                    <td><?= $medicine['prescription_required'] ? '<span class="pill warn">Requise</span>' : '<span class="pill">Non requise</span>' ?></td>
                    <td>
                        <?php if ((int) $medicine['stock'] <= 0): ?>
                            <span class="pill warn">Rupture</span>
                        <?php elseif (isset($_SESSION['user'])): ?>
                            <?= (int) $medicine['stock'] ?>
                            <?= e($medicine['base_unit']) ?>
                        <?php else: ?>
                            <span class="pill">Disponible</span>
                        <?php endif; ?>
                    </td>
                    <td><?= $medicine['min_price'] === null ? '—' : money($medicine['min_price']) ?></td>
                </tr><?php endforeach; ?>
            <?php if (!$medicines): ?><tr>
                    <td colspan="6" class="empty">Aucun médicament ne correspond à cette recherche.</td>
                </tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php if ($pages > 1): ?>
    <div class="pagination">
        <?php for ($number = 1; $number <= $pages; $number++): ?>
            <a href="?q=<?= urlencode($q) ?>&page=<?= $number ?>"><?= $number ?></a>
        <?php endfor; ?>
    </div>
<?php endif; ?>