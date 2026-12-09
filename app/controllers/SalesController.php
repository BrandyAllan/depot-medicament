<?php

require_once __DIR__ . '/../repositories/SalesRepository.php';

class SalesController
{
    private const ROLES = ['utilisateur', 'gestionnaire', 'administrateur'];
    private const PER_PAGE = 25;
    private const SORT_MAP = [
        'recent' => 's.created_at DESC',
        'oldest' => 's.created_at ASC',
        'high'   => 's.total_ar DESC',
        'low'    => 's.total_ar ASC',
    ];

    private static function repo(): SalesRepository
    {
        return new SalesRepository(db());
    }

    public static function create(): void
    {
        require_roles(self::ROLES);
        render_view('sales/create', 'Nouvelle vente', [
            'breadcrumbs' => [
                ['label' => 'Ventes', 'url' => '/ventes'],
                ['label' => 'Nouvelle vente'],
            ],
        ]);
    }

    public static function searchMedicines(): void
    {
        require_roles(self::ROLES);

        $items = self::repo()->searchMedicinesWithPackagings((string) ($_GET['q'] ?? ''));

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($items, JSON_UNESCAPED_UNICODE);
    }

    public static function index(): void
    {
        require_roles(self::ROLES);

        $repo = self::repo();
        $from = (string) ($_GET['from'] ?? '');
        $to = (string) ($_GET['to'] ?? '');
        $onlyDue = !empty($_GET['impayees']);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $sort = (string) ($_GET['sort'] ?? 'recent');

        if (!isset(self::SORT_MAP[$sort])) {
            $sort = 'recent';
        }

        $totalRows = $repo->countSales($from, $to, $onlyDue);
        $pages = max(1, (int) ceil($totalRows / self::PER_PAGE));
        $page = min($page, $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $sales = $repo->findSalesPage(
            $from,
            $to,
            $onlyDue,
            self::SORT_MAP[$sort],
            self::PER_PAGE,
            $offset
        );

        $breadcrumbs = $onlyDue
            ? [
                ['label' => 'Tableau de bord', 'url' => '/admin/dashboard'],
                ['label' => 'Ventes', 'url' => '/ventes'],
                ['label' => 'Paiements incomplets'],
            ]
            : [
                ['label' => 'Ventes'],
            ];

        render_view('sales/index', 'Ventes', [
            'sales'   => $sales,
            'from'    => $from,
            'to'      => $to,
            'onlyDue' => $onlyDue,
            'sort'    => $sort,
            'pages'   => $pages,
            'breadcrumbs' => $breadcrumbs,
        ]);
    }

    public static function store(): void
    {
        $user = require_roles(self::ROLES);
        verify_csrf();

        $repo = self::repo();
        $medicineIds = $_POST['medicine_id'] ?? [];
        $packagingIds = $_POST['packaging_id'] ?? [];
        $quantities = $_POST['quantity'] ?? [];

        $errors = [];
        $lines = [];
        $oldLines = [];
        $total = 0;

        foreach ($medicineIds as $index => $rawId) {
            $medicineId = (int) $rawId;
            $packagingId = (int) ($packagingIds[$index] ?? 0);
            $quantity = (int) ($quantities[$index] ?? 0);

            if ($medicineId < 1 || $packagingId < 1 || $quantity < 1) {
                continue;
            }

            $line = $repo->findActiveMedicinePackaging($medicineId, $packagingId);
            if (!$line) {
                $errors['lines'] = 'Un médicament ou un conditionnement sélectionné n’est plus disponible.';
                break;
            }

            $line['qty'] = $quantity;
            $line['line_total'] = $quantity * (int) $line['price_ar'];
            $total += $line['line_total'];
            $lines[] = $line;

            $oldLines[] = [
                'id'           => (int) $line['id'],
                'name'         => (string) $line['name'],
                'stock'        => stock_for(db(), (int) $line['id']),
                'base_unit'    => (string) $line['base_unit'],
                'packaging_id' => (int) $line['packaging_id'],
                'quantity'     => $quantity,
                'packagings'   => $repo->findPackagingsByMedicineId((int) $line['id']),
            ];
        }

        $old = [
            'paid_now'         => (string) ($_POST['paid_now'] ?? '0'),
            'payment_method'   => trim((string) ($_POST['payment_method'] ?? 'Espèces')),
            'customer_name'    => trim((string) ($_POST['customer_name'] ?? '')),
            'customer_contact' => trim((string) ($_POST['customer_contact'] ?? '')),
            'lines'            => $oldLines,
        ];

        if (!isset($errors['lines']) && !$lines) {
            $errors['lines'] = 'Ajoutez au moins un médicament avec une quantité supérieure à 0.';
        }

        $paidRaw = filter_var($_POST['paid_now'] ?? null, FILTER_VALIDATE_INT);
        if ($paidRaw === false || $paidRaw < 0) {
            $errors['paid_now'] = 'Le montant payé doit être un entier supérieur ou égal à 0.';
            $paid = 0;
        } else {
            $paid = $paidRaw;
        }

        if (!isset($errors['paid_now']) && $paid > $total) {
            $errors['paid_now'] = 'Le montant reçu dépasse le total de la vente (' . money($total) . ').';
        }

        $allowedMethods = ['Espèces', 'Mobile Money', 'Virement', 'Autre'];
        if (!in_array($old['payment_method'], $allowedMethods, true)) {
            $errors['payment_method'] = 'Moyen de paiement invalide.';
        }

        if (!isset($errors['paid_now']) && $paid < $total) {
            if ($old['customer_name'] === '') {
                $errors['customer_name'] = 'Le nom du client est obligatoire pour une vente payée par tranche.';
            }
            if ($old['customer_contact'] === '') {
                $errors['customer_contact'] = 'Le contact du client est obligatoire pour une vente payée par tranche.';
            }
        }

        if ($errors) {
            set_form_validation($errors, $old);
            flash('error', 'Veuillez corriger les champs signalés.');
            redirect_to('/ventes/nouvelle');
        }

        try {
            $saleId = $repo->createSaleTransaction(
                userId: (int) $user['id'],
                lines: $lines,
                totalAr: $total,
                paidAr: $paid,
                paymentMethod: $old['payment_method'],
                customerName: $paid < $total ? $old['customer_name'] : '',
                customerContact: $paid < $total ? $old['customer_contact'] : ''
            );

            flash('success', 'Vente n°' . $saleId . ' enregistrée. Stock mis à jour.');
            redirect_to('/ventes/' . $saleId);
        } catch (Throwable $error) {
            set_form_validation(['lines' => $error instanceof RuntimeException ? $error->getMessage() : 'La vente n’a pas pu être enregistrée.'], $old);
            flash('error', $error instanceof RuntimeException ? $error->getMessage() : 'La vente n’a pas pu être enregistrée.');
            redirect_to('/ventes/nouvelle');
        }
    }


    public static function show(string $id): void
    {
        require_roles(self::ROLES);

        $repo = self::repo();
        $saleId = (int) $id;
        $sale = $repo->findSaleById($saleId);

        if (!$sale) {
            http_response_code(404);
            render_view('errors/sale-not-found', 'Introuvable');
            return;
        }

        $lines = $repo->findLinesBySaleId($saleId);
        $payments = $repo->findPaymentsBySaleId($saleId);

        $breadcrumbs = [
            ['label' => 'Ventes', 'url' => '/ventes'],
            ['label' => 'Vente #' . (int) $sale['id']],
        ];

        render_view('sales/show', 'Détail vente', [
            'sale'     => $sale,
            'lines'    => $lines,
            'payments' => $payments,
            'balance'  => (int) $sale['total_ar'] - (int) $sale['paid'],
            'breadcrumbs' => $breadcrumbs,
        ]);
    }

public static function receivePayment(string $id): void
    {
        $user = require_roles(self::ROLES);
        verify_csrf();

        $amount = (int) ($_POST['amount_ar'] ?? 0);
        $method = trim((string) ($_POST['method'] ?? 'Espèces'));

        try {
            self::repo()->addPaymentToSale((int) $id, (int) $user['id'], $amount, $method);
            flash('success', 'Paiement enregistré.');
        } catch (RuntimeException $error) {
            flash('error', $error->getMessage());
        } catch (Throwable $error) {
            error_log($error->getMessage());
            flash('error', 'Impossible d’enregistrer le paiement. Vérifiez le montant et réessayez.');
        }

        redirect_to('/ventes/' . (int) $id);
    }
}