<section class="card">
    <h1>Import de médicaments et de stock</h1>
    <p class="muted">Le premier import constitue l’inventaire de départ. Les imports suivants ajoutent les quantités réapprovisionnées. Un réapprovisionnement ne modifie pas les prix ni la fiche existante.</p>
    <form method="post" action="/imports" enctype="multipart/form-data"><?= csrf_field() ?><div class="form-grid">
            <div class="field"><label>Type d’import</label><select name="kind">
                    <option value="initial">Inventaire initial</option>
                    <option value="restock">Réapprovisionnement</option>
                </select></div>
            <div class="field"><label>Fichier CSV (UTF-8, séparateur virgule ou point-virgule)</label><input type="file" name="csv" accept=".csv,text/csv" required></div>
        </div>
        <p class="footnote">Inventaire initial : colonnes code, name, stock_qty, dosage_form, base_unit, pack1_label, pack1_units, pack1_price_ar. Réapprovisionnement : code, stock_qty. Stock exprimé dans l’unité de base.</p><button class="btn">Importer le CSV</button>
    </form>
</section>