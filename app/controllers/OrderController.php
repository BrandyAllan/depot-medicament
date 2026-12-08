<?php

require_once __DIR__ . '/../models/OrderModel.php';
require_once __DIR__ . '/../models/OrderLineModel.php';
require_once __DIR__ . '/../repositories/OrderRepository.php';

class OrderController
{
    private OrderRepository $orderRepo;

    public function __construct(OrderRepository $orderRepo)
    {
        $this->orderRepo = $orderRepo;
    }

    /**
     * Liste des commandes (/ventes).
     */
    public function index(): void
    {
        $currentUser = $_SESSION['user'] ?? null;
        if (!$currentUser) {
            Flight::redirect('/login');
            return;
        }

        $role = (string) ($currentUser['role'] ?? 'utilisateur');
        $userId = (int) ($currentUser['id'] ?? 0);

        $filterUserId = ($role === 'utilisateur') ? $userId : null;
        $allOrders = $this->orderRepo->findAllOrders($filterUserId);

        $from = (string) ($_GET['from'] ?? '');
        $to = (string) ($_GET['to'] ?? '');
        $sort = (string) ($_GET['sort'] ?? 'recent');
        $onlyDue = isset($_GET['impayees']) && $_GET['impayees'] === '1';

        $sales = $this->filterAndSortOrders($allOrders, $from, $to, $sort, $onlyDue);

        $perPage = 10;
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $totalItems = count($sales);
        $pages = max(1, (int) ceil($totalItems / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;
        $pagedSales = array_slice($sales, $offset, $perPage);

        Flight::render('order/index', [
            'sales'       => $pagedSales,
            'from'        => $from,
            'to'          => $to,
            'sort'        => $sort,
            'onlyDue'     => $onlyDue,
            'pages'       => $pages,
            'currentUser' => $currentUser,
        ]);
    }

    /**
     * Affiche le formulaire de création (/ventes/nouvelle).
     */
    public function create(): void
    {
        $currentUser = $_SESSION['user'] ?? null;
        if (!$currentUser) {
            Flight::redirect('/login');
            return;
        }

        Flight::render('order/create', [
            'currentUser' => $currentUser,
            'old'         => [],
            'error'       => null,
        ]);
    }

    /**
     * Enregistre une nouvelle commande et ses lignes (POST /ventes).
     */
    public function store(): void
    {
        $currentUser = $_SESSION['user'] ?? null;
        if (!$currentUser) {
            Flight::redirect('/login');
            return;
        }

        $lines = $this->buildLinesFromRequest($_POST['lines'] ?? []);
        $customerId = isset($_POST['customer_id']) && $_POST['customer_id'] !== ''
            ? (int) $_POST['customer_id']
            : null;

        $order = new OrderModel(
            createdBy: (int) ($currentUser['id'] ?? 0),
            customerId: $customerId,
            status: OrderModel::STATUS_DRAFT,
            lines: $lines,
        );

        try {
            $orderId = $this->orderRepo->createOrder($order);
            Flight::redirect('/order/' . $orderId);
        } catch (Throwable $e) {
            Flight::render('order/create', [
                'currentUser' => $currentUser,
                'old'         => $_POST,
                'error'       => $e->getMessage(),
            ]);
        }
    }

    /**
     * Détail d'une commande et de ses lignes (/ventes/@id).
     */
    public function show(int $id): void
    {
        $currentUser = $_SESSION['user'] ?? null;
        if (!$currentUser) {
            Flight::redirect('/login');
            return;
        }

        $role = (string) ($currentUser['role'] ?? 'utilisateur');
        $userId = (int) ($currentUser['id'] ?? 0);
        $filterUserId = ($role === 'utilisateur') ? $userId : null;

        $foundSale = null;
        foreach ($this->orderRepo->findAllOrders($filterUserId) as $orderRow) {
            if ((int) ($orderRow['id'] ?? 0) === $id) {
                $foundSale = $orderRow;
                break;
            }
        }

        if (!$foundSale) {
            Flight::notFound();
            return;
        }

        $orderLines = $this->orderRepo->findLinesByOrderId($id);
        $lines = array_map(
            static fn(OrderLineModel $line): array => [
                'medicine_name_snapshot'  => $line->medicineNameSnapshot,
                'packaging_label_snapshot'=> $line->packagingLabelSnapshot,
                'quantity_packs'          => $line->quantityPacks,
                'unit_price_ar'           => $line->unitPriceAr,
                'line_total_ar'           => $line->lineTotalAr,
            ],
            $orderLines
        );

        $totalAr = (int) ($foundSale['total_ar'] ?? 0);
        $paid = (int) ($foundSale['paid'] ?? 0);
        $balance = max(0, $totalAr - $paid);

        $sale = [
            'id'            => (int) $foundSale['id'],
            'created_at'    => (string) ($foundSale['created_at'] ?? ''),
            'cashier'       => (string) ($foundSale['created_by_name'] ?? ''),
            'total_ar'      => $totalAr,
            'paid'          => $paid,
            'customer'      => $foundSale['customer_name'] ?? null,
            'contact'       => $foundSale['contact'] ?? '',
            'customer_name' => $foundSale['customer_name'] ?? null,
        ];

        Flight::render('order/show', [
            'sale'        => $sale,
            'lines'       => $lines,
            'balance'     => $balance,
            'payments'    => [],
            'currentUser' => $currentUser,
        ]);
    }

    /**
     * Transforme les lignes envoyées par le formulaire en objets OrderLineModel.
     *
     * @param array<int|string, mixed> $rawLines
     * @return OrderLineModel[]
     */
    private function buildLinesFromRequest(array $rawLines): array
    {
        $lines = [];

        foreach ($rawLines as $rawLine) {
            if (!is_array($rawLine)) {
                continue;
            }

            $medicineId = (int) ($rawLine['medicine_id'] ?? 0);
            $quantityPacks = (int) ($rawLine['quantity_packs'] ?? 0);

            if ($medicineId <= 0 && $quantityPacks <= 0) {
                continue;
            }

            $packagingId = isset($rawLine['packaging_id']) && $rawLine['packaging_id'] !== ''
                ? (int) $rawLine['packaging_id']
                : null;

            $lines[] = new OrderLineModel(
                medicineId: $medicineId,
                packagingId: $packagingId,
                quantityPacks: $quantityPacks,
            );
        }

        return $lines;
    }

    /**
     * Filtre et trie les commandes retournées par findAllOrders().
     *
     * @param array<int, array<string, mixed>> $orders
     * @return array<int, array<string, mixed>>
     */
    private function filterAndSortOrders(
        array $orders,
        string $from,
        string $to,
        string $sort,
        bool $onlyDue
    ): array 
    {
        $filtered = array_filter($orders, static function (array $row) use ($from, $to, $onlyDue): bool {
            $createdDate = substr((string) ($row['created_at'] ?? ''), 0, 10);
            if ($from !== '' && $createdDate < $from) {
                return false;
            }
            if ($to !== '' && $createdDate > $to) {
                return false;
            }

            $totalAr = (int) ($row['total_ar'] ?? 0);
            $paid = (int) ($row['paid'] ?? 0);
            if ($onlyDue && ($totalAr - $paid) <= 0) {
                return false;
            }

            return true;
        });

        $list = array_values($filtered);

        usort($list, static function (array $a, array $b) use ($sort): int {
            return match ($sort) {
                'oldest' => strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? '')),
                'high'   => ((int) ($b['total_ar'] ?? 0)) <=> ((int) ($a['total_ar'] ?? 0)),
                'low'    => ((int) ($a['total_ar'] ?? 0)) <=> ((int) ($b['total_ar'] ?? 0)),
                default  => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')),
            };
        });

        return $list;
    }
}