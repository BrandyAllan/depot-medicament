<section class="card">
    <h1>Nouvelle vente au comptoir</h1>
    <p class="muted">Recherchez les médicaments, choisissez leur conditionnement et saisissez les quantités.</p>
    <form method="post" action="/ventes" id="sale-form"><?= csrf_field() ?>
        <div class="field"><label>Rechercher un médicament</label><input id="medicine-search" autocomplete="off" placeholder="Nom, code ou principe actif">
            <div id="search-results"></div>
        </div>
        <div class="divider"></div>
        <h2>Articles sélectionnés</h2>
        <div id="sale-lines"></div>
        <p id="sale-total" class="metric">0 Ar</p>
        <div class="form-grid">
            <div class="field"><label>Montant payé aujourd’hui (Ar)</label><input type="number" min="0" name="paid_now" id="paid-now" value="0" required></div>
            <div class="field"><label>Moyen de paiement</label><select name="payment_method">
                    <option>Espèces</option>
                    <option>Mobile Money</option>
                    <option>Virement</option>
                    <option>Autre</option>
                </select></div>
        </div>
        <div id="credit-fields" hidden class="form-grid" style="margin-top:12px">
            <div class="field"><label>Nom du client (obligatoire si solde dû)</label><input name="customer_name"></div>
            <div class="field"><label>Contact du client (obligatoire si solde dû)</label><input name="customer_contact"></div>
        </div>
        <p class="footnote">Si le paiement est incomplet, le nom et le contact du client seront requis.</p><button class="btn" type="submit">Valider la vente</button>
    </form>
</section>