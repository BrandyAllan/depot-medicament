<?php

use app\repositories\MedicineRepository;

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

        if (
            ($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || empty($_FILES['csv']['tmp_name'])
            || !is_uploaded_file($_FILES['csv']['tmp_name'])
        ) {
            flash('error', 'Choisissez un fichier CSV valide.');
            redirect_to('/imports');
        }

        $kind = ($_POST['kind'] ?? 'initial') === 'restock'
            ? 'restock'
            : 'initial';

        $file = fopen($_FILES['csv']['tmp_name'], 'r');

        if ($file === false) {
            flash('error', 'Impossible de lire le fichier CSV.');
            redirect_to('/imports');
        }

        $firstLine = fgets($file);

        if ($firstLine === false) {
            fclose($file);
            flash('error', 'Le fichier CSV est vide.');
            redirect_to('/imports');
        }

        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',')
            ? ';'
            : ',';

        rewind($file);

        $headers = fgetcsv($file, 0, $delimiter);
        $headers = array_map(
            fn ($header) => strtolower(trim((string) $header)),
            $headers ?: []
        );

        if (isset($headers[0])) {
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        }

        $required = $kind === 'restock'
            ? ['code', 'stock_qty']
            : [
                'code', 'name', 'stock_qty', 'dosage_form', 'base_unit',
                'pack1_label', 'pack1_units', 'pack1_price_ar',
            ];

        $missing = array_diff($required, $headers);

        if ($missing) {
            fclose($file);
            flash('error', 'Colonnes manquantes : ' . implode(', ', $missing));
            redirect_to('/imports');
        }

        $pdo = db();
        $repository = new MedicineRepository($pdo);
        $rowsOk = 0;
        $errors = [];

        try {
            $pdo->beginTransaction();

            $batchId = $repository->createImportBatch(
                $kind,
                basename($_FILES['csv']['name']),
                (int) $user['id']
            );

            $lineNumber = 1;

            while (($values = fgetcsv($file, 0, $delimiter)) !== false) {
                $lineNumber++;

                if (count($values) === 1 && trim((string) $values[0]) === '') {
                    continue;
                }

                $row = [];

                foreach ($headers as $index => $header) {
                    $row[$header] = trim((string) ($values[$index] ?? ''));
                }

                $pdo->exec('SAVEPOINT csv_row');

                try {
                    $code = trim($row['code'] ?? '');
                    $quantity = filter_var(
                        $row['stock_qty'] ?? null,
                        FILTER_VALIDATE_INT
                    );

                    if ($code === '' || $quantity === false || $quantity < 0) {
                        throw new RuntimeException('Code ou quantité de stock invalide.');
                    }

                    $medicineId = $repository->findIdByCode($code);

                    if ($kind === 'initial') {
                        if ($medicineId !== null) {
                            throw new RuntimeException('Code déjà présent.');
                        }

                        foreach (['name', 'dosage_form', 'base_unit'] as $field) {
                            if (trim($row[$field] ?? '') === '') {
                                throw new RuntimeException(
                                    "La colonne {$field} est obligatoire."
                                );
                            }
                        }

                        $medicineId = $repository->createFromImport($row);
                    } elseif ($medicineId === null) {
                        throw new RuntimeException(
                            'Code inconnu : ajoutez d’abord le médicament au catalogue.'
                        );
                    }

                    $repository->addImportedStock(
                        $medicineId,
                        $kind,
                        $quantity,
                        $batchId,
                        (int) $user['id']
                    );

                    $rowsOk++;
                    $pdo->exec('RELEASE SAVEPOINT csv_row');
                } catch (Throwable $error) {
                    $pdo->exec('ROLLBACK TO SAVEPOINT csv_row');
                    $pdo->exec('RELEASE SAVEPOINT csv_row');

                    $errors[] = 'Ligne ' . $lineNumber
                        . ' (' . ($row['code'] ?? '?') . ') : '
                        . $error->getMessage();
                }
            }

            fclose($file);

            $repository->finishImportBatch(
                $batchId,
                $rowsOk,
                count($errors)
            );

            $pdo->commit();

            $message = $rowsOk . ' ligne(s) importée(s), '
                . count($errors) . ' erreur(s). '
                . implode(' · ', array_slice($errors, 0, 5));

            flash(count($errors) > 0 ? 'info' : 'success', $message);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if (is_resource($file)) {
                fclose($file);
            }

            error_log((string) $error);
            flash('error', 'Import annulé. Vérifiez le fichier CSV.');
        }

        redirect_to('/imports');
    }
}