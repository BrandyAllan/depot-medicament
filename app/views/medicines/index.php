<?php
$sortLink = function (string $column) use ($sort, $dir, $q): string {
    $nextDir = ($sort === $column && $dir === 'ASC') ? 'desc' : 'asc';

    return '?' . http_build_query([
        'q' => $q,
        'sort' => $column,
        'dir' => $nextDir,
        'page' => 1,
    ]);
};

$arrow = function (string $column) use ($sort, $dir): string {
    if ($sort !== $column) {
        return '<span class="sort-indicator" aria-hidden="true">↕</span>';
    }

    $icon = $dir === 'ASC' ? '↑' : '↓';

    return '<span class="sort-indicator active" aria-hidden="true">'
        . $icon .
    '</span>';
};
?>
<section class="card">
    <div class="toolbar">
        <div>
            <h1>Gestion du catalogue</h1>
            <p class="muted">Créer, modifier ou retirer une fiche du catalogue public.</p>
        </div>
        <div class="actions"><a class="btn secondary" href="/imports">Importer CSV</a><a class="btn" href="/gestion/medicaments/nouveau">+ Médicament</a></div>
    </div>
    <form class="filters" method="get" style="margin-top:15px">
        <input type="hidden" name="sort" value="<?= e($sort) ?>">
        <input type="hidden" name="dir" value="<?= e(strtolower($dir)) ?>">
        <div class="field">
            <label>Recherche</label>
            <input name="q" value="<?= e($q) ?>" placeholder="Nom ou code">
        </div>
        <button class="btn secondary">Rechercher</button>
    </form>
</section>
<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th class="<?= $sort === 'name' ? 'sorted' : '' ?>"><a href="<?= e($sortLink('name')) ?>">Médicament<?= $arrow('name') ?></a></th>
                <th class="<?= $sort === 'name' ? 'sorted' : '' ?>"><a href="<?= e($sortLink('category')) ?>">Catégorie<?= $arrow('category') ?></a></th>
                <th class="<?= $sort === 'name' ? 'sorted' : '' ?>"><a href="<?= e($sortLink('stock')) ?>">Stock<?= $arrow('stock') ?></a></th>
                <th class="<?= $sort === 'name' ? 'sorted' : '' ?>">État</th>
                <th class="<?= $sort === 'name' ? 'sorted' : '' ?>">Actions</th>
            </tr>
        </thead>
        <tbody><?php foreach ($medicines as $medicine): ?><tr>
                    <td><strong><?= e($medicine['name']) ?></strong>
                        <div class="footnote"><?= e($medicine['code']) ?></div>
                    </td>
                    <td><?= e($medicine['category'] ?? '—') ?></td>
                    <td><?= (int)$medicine['stock'] ?> <?= e($medicine['base_unit']) ?></td>
                    <td><?= $medicine['is_active'] ? '<span class="pill">Actif</span>' : '<span class="pill danger">Retiré</span>' ?></td>
                    <td class="actions">
                        <a class="btn secondary small-btn" href="/gestion/medicaments/<?= (int)$medicine['id'] ?>/modifier">Modifier</a>
                        <form method="post" action="/gestion/medicaments/<?= (int)$medicine['id'] ?>/basculer" data-confirm="Changer l’état de ce médicament ?"><?= csrf_field() ?>
                            <button class="btn danger small-btn"><?= $medicine['is_active'] ? 'Retirer' : 'Réactiver' ?></button>
                        </form>
                    </td>
                </tr><?php endforeach; ?>
            <?php if (!$medicines): ?><tr>
                    <td colspan="5" class="empty">Aucun médicament.</td>
                </tr><?php endif; ?></tbody>
    </table>
</div>
<?php if ($pages > 1): ?>
    <div class="pagination">
        <?php for ($number = 1; $number <= $pages; $number++): ?>
            <a href="?<?= e(http_build_query([
                'q' => $q,
                'sort' => $sort,
                'dir' => strtolower($dir),
                'page' => $number,
            ])) ?>">
                <?= $number ?>
            </a>
        <?php endfor; ?>
    </div>
<?php endif; ?>