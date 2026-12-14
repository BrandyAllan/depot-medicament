<?php
$sortLink = function (string $column) use ($sort, $dir): string {
    $nextDir = ($sort === $column && $dir === 'ASC') ? 'desc' : 'asc';

    return '?' . http_build_query([
        'sort' => $column,
        'dir' => $nextDir,
    ]);
};

$arrow = function (string $column) use ($sort, $dir): string {
    if ($sort !== $column) {
        return ' ↕';
    }

    return $dir === 'ASC' ? ' ↑' : ' ↓';
};
?>
<section class="card">
    <h1>Comptes employés</h1>
    <p class="muted">L’administrateur crée les comptes, modifie leurs rôles et contrôle leur activation.</p>
    <form method="post" action="/admin/comptes" class="form-grid"><?= csrf_field() ?><div class="field"><label>Nom complet</label><input name="full_name" required></div>
        <div class="field"><label>E-mail</label><input type="email" name="email" required></div>
        <div class="field"><label>Mot de passe temporaire</label><input type="password" name="password" minlength="10" required></div>
        <div class="field"><label>Rôle</label><select name="role">
                <option value="utilisateur">Utilisateur</option>
                <option value="gestionnaire">Gestionnaire</option>
                <option value="administrateur">Administrateur</option>
            </select></div>
        <div><button class="btn">Créer le compte</button></div>
    </form>
</section>
<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th><a href="<?= e($sortLink('name')) ?>">Nom<?= $arrow('name') ?></a></th>
                <th><a href="<?= e($sortLink('email')) ?>">E-mail<?= $arrow('email') ?></a></th>
                <th><a href="<?= e($sortLink('role')) ?>">Rôle<?= $arrow('role') ?></a></th>
                <th><a href="<?= e($sortLink('status')) ?>">État<?= $arrow('status') ?></a></th>
                <th>E-mail vérifié</th>
                <th><a href="<?= e($sortLink('created_at')) ?>">Créé le<?= $arrow('created_at') ?></a></th>
                <th></th>
            </tr>
        </thead>
        <tbody><?php foreach ($users as $user): ?><tr>
                    <td><?= e($user['full_name']) ?></td>
                    <td><?= e($user['email']) ?></td>
                    <td>
                        <form class="inline" method="post" action="/admin/comptes/<?= (int)$user['id'] ?>/role"><?= csrf_field() ?><select name="role" onchange="this.form.submit()" <?= (int)$user['id'] === (int)$currentUser['id'] ? 'disabled' : '' ?>>
                                <option value="utilisateur" <?= $user['role'] === 'utilisateur' ? 'selected' : '' ?>>Utilisateur</option>
                                <option value="gestionnaire" <?= $user['role'] === 'gestionnaire' ? 'selected' : '' ?>>Gestionnaire</option>
                                <option value="administrateur" <?= $user['role'] === 'administrateur' ? 'selected' : '' ?>>Administrateur</option>
                            </select></form>
                    </td>
                    <td><?= $user['is_active'] ? 'Actif' : 'Désactivé' ?></td>
                    <td><?= $user['email_verified_at'] ? 'Oui' : 'Non' ?></td>
                    <td><?= e($user['created_at']) ?></td>
                    <td>
                        <form method="post" action="/admin/comptes/<?= (int)$user['id'] ?>/basculer" data-confirm="Modifier l’état de ce compte ?"><?= csrf_field() ?><button class="btn danger small-btn"><?= $user['is_active'] ? 'Désactiver' : 'Activer' ?></button></form>
                    </td>
                </tr><?php endforeach; ?>
            <?php if (!$users): ?><tr>
                    <td colspan="7" class="empty">Aucun compte.</td>
                </tr><?php endif; ?></tbody>
    </table>
</div>