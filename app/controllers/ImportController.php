<?php
class ImportController
{
    public static function show(): void
    {
        require_roles(['gestionnaire', 'administrateur']);
        render_view('imports/index', 'Import CSV');
    }
    public static function store(): void
    {
        $user = require_roles(['gestionnaire', 'administrateur']);
        verify_csrf();
        if (empty($_FILES['csv']['tmp_name']) || !is_uploaded_file($_FILES['csv']['tmp_name'])) {
            flash('error', 'Choisissez un fichier CSV valide.');
            redirect_to('/imports');
        }
        $kind = ($_POST['kind'] ?? 'initial') === 'restock' ? 'restock' : 'initial';
        $file = fopen($_FILES['csv']['tmp_name'], 'r');
        $first = fgets($file);
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        rewind($file);
        $headers = fgetcsv($file, 0, $delimiter);
        $headers = array_map(fn($header) => strtolower(trim((string)$header)), $headers ?: []);
        if (isset($headers[0])) $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        $required = $kind === 'restock' ? ['code', 'stock_qty'] : ['code', 'name', 'stock_qty', 'dosage_form', 'base_unit', 'pack1_label', 'pack1_units', 'pack1_price_ar'];
        $missing = array_diff($required, $headers);
        if ($missing) {
            fclose($file);
            flash('error', 'Colonnes manquantes : ' . implode(', ', $missing));
            redirect_to('/imports');
        }
        $pdo = db();
        $ok = 0;
        $errors = [];
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO import_batches(kind,filename,imported_by) VALUES(?,?,?)');
            $stmt->execute([$kind, basename($_FILES['csv']['name']), $user['id']]);
            $batch = (int)$pdo->lastInsertId();
            $lineNo = 1;
            while (($values = fgetcsv($file, 0, $delimiter)) !== false) {
                $lineNo++;
                if (count($values) === 1 && trim($values[0]) === '') continue;
                $row = [];
                foreach ($headers as $i => $header) $row[$header] = trim((string)($values[$i] ?? ''));
                $pdo->exec('SAVEPOINT csv_row');
                try {
                    $code = $row['code'] ?? '';
                    $quantity = (int)($row['stock_qty'] ?? -1);
                    if (!$code || $quantity < 0) throw new RuntimeException('code ou stock_qty invalide');
                    $stmt = $pdo->prepare('SELECT id FROM medicines WHERE code=? COLLATE NOCASE');
                    $stmt->execute([$code]);
                    $medicineId = $stmt->fetchColumn();
                    if ($kind === 'initial') {
                        if ($medicineId) throw new RuntimeException('code déjà présent');
                        $categoryId = null;
                        if (!empty($row['category'])) {
                            $pdo->prepare('INSERT INTO categories(name) VALUES(?) ON CONFLICT(name) DO NOTHING')->execute([$row['category']]);
                            $stmt = $pdo->prepare('SELECT id FROM categories WHERE name=?');
                            $stmt->execute([$row['category']]);
                            $categoryId = $stmt->fetchColumn();
                        }
                        $stmt = $pdo->prepare('INSERT INTO medicines(code,name,active_ingredient,strength,dosage_form,prescription_required,base_unit,category_id,alert_threshold) VALUES(?,?,?,?,?,?,?,?,?)');
                        $stmt->execute([$code, $row['name'] ?? '', $row['active_ingredient'] ?? '', $row['strength'] ?? '', $row['dosage_form'] ?? '', in_array(strtolower($row['requires_prescription'] ?? ''), ['1', 'oui', 'yes', 'true'], true) ? 1 : 0, $row['base_unit'] ?? 'unité', $categoryId, max(0, (int)($row['alert_threshold'] ?? 0))]);
                        $medicineId = (int)$pdo->lastInsertId();
                        $pack = $pdo->prepare('INSERT INTO medicine_packagings(medicine_id,label,units_per_pack,price_ar) VALUES(?,?,?,?)');
                        for ($number = 1; $number <= 10; $number++) {
                            if (empty($row['pack' . $number . '_label'])) continue;
                            $pack->execute([$medicineId, $row['pack' . $number . '_label'], max(1, (int)($row['pack' . $number . '_units'] ?? 1)), max(0, (int)($row['pack' . $number . '_price_ar'] ?? 0))]);
                        }
                    } elseif (!$medicineId) {
                        throw new RuntimeException('code inconnu : ajoutez d’abord le médicament au catalogue');
                    }
                    if ($quantity > 0) {
                        $stmt = $pdo->prepare('INSERT INTO stock_movements(medicine_id,kind,quantity_base,import_batch_id,created_by) VALUES(?,?,?,?,?)');
                        $stmt->execute([(int)$medicineId, $kind === 'initial' ? 'opening' : 'restock', $quantity, $batch, $user['id']]);
                    }
                    $ok++;
                    $pdo->exec('RELEASE SAVEPOINT csv_row');
                } catch (Throwable $error) {
                    $pdo->exec('ROLLBACK TO SAVEPOINT csv_row');
                    $pdo->exec('RELEASE SAVEPOINT csv_row');
                    $errors[] = 'Ligne ' . $lineNo . ' (' . e($row['code'] ?? '?') . ') : ' . e($error->getMessage());
                }
            }
            fclose($file);
            $stmt = $pdo->prepare('UPDATE import_batches SET rows_ok=?,rows_error=? WHERE id=?');
            $stmt->execute([$ok, count($errors), $batch]);
            $pdo->commit();
            $message = $ok . ' ligne(s) importée(s), ' . count($errors) . ' erreur(s). ' . implode(' · ', array_slice($errors, 0, 5));
            flash(count($errors) ? 'info' : 'success', $message);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (is_resource($file)) fclose($file);
            flash('error', 'Import annulé. Vérifiez le fichier CSV.');
        }
        redirect_to('/imports');
    }
}
