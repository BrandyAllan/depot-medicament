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
        render_view('sales/create', 'Nouvelle vente');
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

        render_view('sales/index', 'Ventes', [
            'sales'   => $sales,
            'from'    => $from,
            'to'      => $to,
            'onlyDue' => $onlyDue,
            'sort'    => $sort,
            'pages'   => $pages,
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

        $lines = [];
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
                flash('error', 'Un médicament ou un conditionnement n’est plus disponible.');
                redirect_to('/ventes/nouvelle');
            }

            $line['qty'] = $quantity;
            $line['line_total'] = $quantity * (int) $line['price_ar'];
            $total += $line['line_total'];
            $lines[] = $line;
        }

        if (!$lines) {
            flash('error', 'Ajoutez au moins un médicament à la vente.');
            redirect_to('/ventes/nouvelle');
        }

        $paid = max(0, (int) ($_POST['paid_now'] ?? 0));
        if ($paid > $total) {
            flash('error', 'Le montant reçu dépasse le total de la vente.');
            redirect_to('/ventes/nouvelle');
        }

        $customerName = '';
        $customerContact = '';
        if ($paid < $total) {
            $customerName = trim((string) ($_POST['customer_name'] ?? ''));
            $customerContact = trim((string) ($_POST['customer_contact'] ?? ''));
            if ($customerName === '' || $customerContact === '') {
                flash('error', 'Le nom et le contact sont obligatoires pour une vente payée par tranche.');
                redirect_to('/ventes/nouvelle');
            }
        }

        try {
            $saleId = $repo->createSaleTransaction(
                userId: (int) $user['id'],
                lines: $lines,
                totalAr: $total,
                paidAr: $paid,
                paymentMethod: trim((string) ($_POST['payment_method'] ?? 'Espèces')),
                customerName: $customerName,
                customerContact: $customerContact
            );

            flash('success', 'Vente n°' . $saleId . ' enregistrée. Stock mis à jour.');
            redirect_to('/ventes/' . $saleId);
        } catch (Throwable $error) {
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

        render_view('sales/show', 'Détail vente', [
            'sale'     => $sale,
            'lines'    => $lines,
            'payments' => $payments,
            'balance'  => (int) $sale['total_ar'] - (int) $sale['paid'],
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
        } catch (Throwable $error) {
            flash('error', $error->getMessage());
        }

        redirect_to('/ventes/' . (int) $id);
    }
}