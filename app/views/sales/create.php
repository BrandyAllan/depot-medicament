<?php
$errLines   = field_error('lines');
$errPaid    = field_error('paid_now');
$errMethod  = field_error('payment_method');
$errCustName = field_error('customer_name');
$errCustContact = field_error('customer_contact');

$oldPaid    = (string) old_value('paid_now', '0');
$oldMethod  = (string) old_value('payment_method', 'Espèces');
$oldName    = (string) old_value('customer_name', '');
$oldContact = (string) old_value('customer_contact', '');

$showCreditFields = ($oldName !== '' || $oldContact !== '' || $errCustName !== null || $errCustContact !== null || (int)$oldPaid === 0);
$methods = ['Espèces', 'Mobile Money', 'Virement', 'Autre'];
?>
<section class="card">
    <h1>Nouvelle vente au comptoir</h1>
    <p class="muted">Recherchez les médicaments, choisissez leur conditionnement et saisissez les quantités.</p>

    <form method="post" action="/ventes" id="sale-form">
        <?= csrf_field() ?>

        <div class="field">
            <label for="medicine-search">Rechercher un médicament</label>
            <input id="medicine-search" autocomplete="off" placeholder="Nom, code ou principe actif">
            <div id="search-results"></div>
        </div>

        <div class="divider"></div>

        <h2>Articles sélectionnés</h2>
        <?php $oldLinesJson = json_encode(old_value('lines', []), JSON_UNESCAPED_UNICODE); ?>
        <div id="sale-lines" data-old-lines='<?= e($oldLinesJson ?: '[]') ?>'></div>
        <?php if ($errLines): ?>
            <small class="field-error" style="color:#c0392b;display:block;margin-top:6px;"><?= e($errLines) ?></small>
        <?php endif; ?>

        <p id="sale-total" class="metric">0 Ar</p>

        <div class="form-grid">
            <div class="field">
                <label for="paid-now">Montant payé aujourd’hui (Ar)</label>
                <input type="number" min="0" name="paid_now" id="paid-now" value="<?= e($oldPaid) ?>" required>
                <?php if ($errPaid): ?>
                    <small class="field-error" style="color:#c0392b;display:block;margin-top:4px;"><?= e($errPaid) ?></small>
                <?php endif; ?>
            </div>

            <div class="field">
                <label for="payment-method">Moyen de paiement</label>
                <select id="payment-method" name="payment_method">
                    <?php foreach ($methods as $method): ?>
                        <option value="<?= e($method) ?>" <?= $oldMethod === $method ? 'selected' : '' ?>>
                            <?= e($method) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($errMethod): ?>
                    <small class="field-error" style="color:#c0392b;display:block;margin-top:4px;"><?= e($errMethod) ?></small>
                <?php endif; ?>
            </div>
        </div>

        <div id="credit-fields" <?= $showCreditFields ? '' : 'hidden' ?> class="form-grid" style="margin-top:12px">
            <div class="field">
                <label for="customer-name">Nom du client (obligatoire si solde dû)</label>
                <input id="customer-name" name="customer_name" value="<?= e($oldName) ?>">
                <?php if ($errCustName): ?>
                    <small class="field-error" style="color:#c0392b;display:block;margin-top:4px;"><?= e($errCustName) ?></small>
                <?php endif; ?>
            </div>

            <div class="field">
                <label for="customer-contact">Contact du client (obligatoire si solde dû)</label>
                <input id="customer-contact" name="customer_contact" value="<?= e($oldContact) ?>">
                <?php if ($errCustContact): ?>
                    <small class="field-error" style="color:#c0392b;display:block;margin-top:4px;"><?= e($errCustContact) ?></small>
                <?php endif; ?>
            </div>
        </div>

        <p class="footnote">Si le paiement est incomplet, le nom et le contact du client seront requis.</p>
        <button class="btn" type="submit">Valider la vente</button>
    </form>
</section>