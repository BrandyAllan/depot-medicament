<section class="card">
    <h1><?= $editing ? 'Modifier le médicament' : 'Nouveau médicament' ?></h1>
    <p class="muted">Le stock est saisi dans l’unité de base, par exemple comprimé ou flacon.</p>
    <form method="post" action="<?= e($action) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
            <?php if ($editing): ?>
                <input type="hidden" name="id" value="<?= (int) $medicine['id'] ?>">
            <?php endif; ?>
            <?php foreach ($fields as $field): ?>
                <div class="field">
                    <label><?= e($field['label']) ?></label>
                    <input name="<?= e($field['name']) ?>" type="<?= e($field['type']) ?>" <?= $field['type'] === 'number' ? 'min="0"' : '' ?> value="<?= e($medicine[$field['name']] ?? $field['default'] ?? '') ?>" <?= $field['required'] ? 'required' : '' ?> <?= !empty($field['readonly']) ? 'readonly' : '' ?>>
                </div>
            <?php endforeach; ?>
            <div class="field">
                <label>Stock</label>
                <input type="number" name="opening_stock" min="0" value="<?= $editing ? $medicine['stock'] : 0 ?>">
            </div>
            <div class="field check">
                <label>
                    <input type="checkbox" name="prescription_required" value="1" <?= !empty($medicine['prescription_required']) ? 'checked' : '' ?>>
                     Ordonnance requise
                </label>
            </div>
            <div class="field full">
                <h2>Conditionnements et prix (Ar)</h2>
                <div id="pack-list">
                    <?php foreach ($packagings as $pack): ?>
                        <div class="row pack-row">
                            <div class="field"><label>Libellé</label><input name="pack_label[]" value="<?= e($pack['label']) ?>" required></div>
                            <div class="field"><label>Unités de base / format</label><input type="number" name="pack_units[]" min="1" value="<?= (int)$pack['units_per_pack'] ?>" required></div>
                            <div class="field"><label>Prix Ar</label><input type="number" name="pack_price[]" min="0" value="<?= (int)$pack['price_ar'] ?>" required></div>
                            <button type="button" class="btn danger small-btn remove-row" aria-label="Retirer">×</button>
                        </div>
                    <?php endforeach; ?>
                </div><button type="button" class="btn secondary small-btn" id="add-pack">+ Ajouter un conditionnement</button>
            </div>
            <div class="actions field full">
                <button class="btn">Enregistrer</button>
                <a class="btn secondary" href="/gestion/medicaments">Annuler</a>
            </div>
        </div>
    </form>
</section>