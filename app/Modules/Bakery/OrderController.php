<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\DateTimeHelper;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Modules\Settings\SettingsRepository;
use App\Shared\FormatHelper;

final class OrderController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly OrderRepository $orders,
        private readonly CustomerRepository $customers,
        private readonly ProductRepository $products,
        private readonly PaymentRepository $payments,
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $status = $request->query('status');
        $payment = $request->query('payment');
        $search = $request->query('q');

        return Response::html(
            $this->view->render('bakery/orders/index', [
                'title' => 'Pesanan Bakery',
                'activeNav' => 'bakery_orders',
                'orders' => $this->orders->list($status, $payment, $search),
                'statusFilter' => $status,
                'paymentFilter' => $payment,
                'searchQuery' => $search,
            ])
        );
    }

    public function createForm(Request $request): Response
    {
        $tz = $this->settings->getAppSettings()['timezone'];
        $defaultPickup = DateTimeHelper::utcToLocalInput(DateTimeHelper::utcFromOffsetSeconds(86400), $tz);

        return Response::html(
            $this->view->render('bakery/orders/form', [
                'title' => 'Buat Pesanan Baru',
                'activeNav' => 'bakery_orders',
                'mode' => 'create',
                'action' => '/bakery/orders/create',
                'customers' => $this->customers->allActive(),
                'products' => $this->products->allActiveProducts(),
                'order' => [
                    'customer_id' => $request->query('customer_id'),
                    'new_customer_name' => '',
                    'new_customer_phone' => '',
                    'pickup_at_local' => $defaultPickup,
                    'status' => 'confirmed',
                    'notes' => '',
                ],
                'items' => [
                    ['product_id' => '', 'quantity' => '1', 'unit_price' => '', 'item_notes' => ''],
                ],
                'errors' => [],
            ])
        );
    }

    public function store(Request $request): Response
    {
        $actorId = $this->auth->id();
        if ($actorId === null) {
            return Response::redirect('/login');
        }

        [$orderData, $parsedItems, $errors, $formOrder, $formItems] = $this->validateOrderPayload($request, true);

        if ($errors !== []) {
            return Response::html(
                $this->view->render('bakery/orders/form', [
                    'title' => 'Buat Pesanan Baru',
                    'activeNav' => 'bakery_orders',
                    'mode' => 'create',
                    'action' => '/bakery/orders/create',
                    'customers' => $this->customers->allActive(),
                    'products' => $this->products->allActiveProducts(),
                    'order' => $formOrder,
                    'items' => $formItems,
                    'errors' => $errors,
                ]),
                422
            );
        }

        // Inline customer creation if user entered a new customer name
        $customerId = (int) $orderData['customer_id'];
        if ($customerId === 0 && $formOrder['new_customer_name'] !== '') {
            $customerId = $this->customers->create([
                'name' => $formOrder['new_customer_name'],
                'phone' => $formOrder['new_customer_phone'],
                'email' => '',
                'address' => '',
                'notes' => '',
                'created_by' => $actorId,
            ]);
            $this->audit->log($actorId, 'customer.create', 'customer', $customerId, 'success', $request, [
                'via' => 'order_form',
            ]);
        }

        $created = $this->orders->createWithItems([
            'customer_id' => $customerId,
            'order_date' => DateTimeHelper::nowUtc(),
            'pickup_at' => (string) $orderData['pickup_at'],
            'status' => (string) $orderData['status'],
            'notes' => (string) $orderData['notes'],
            'created_by' => $actorId,
        ], $parsedItems);

        $this->audit->log($actorId, 'order.create', 'order', $created['id'], 'success', $request, [
            'order_no' => $created['order_no'],
            'status' => $orderData['status'],
            'order_total' => $created['order_total'],
            'item_count' => count($parsedItems),
        ]);

        $this->session->flash('success', "Pesanan {$created['order_no']} berhasil dibuat.");
        return Response::redirect('/bakery/orders/' . $created['id']);
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $order = $this->orders->findById($id);
        if ($order === null) {
            return $this->notFound();
        }

        $tz = $this->settings->getAppSettings()['timezone'];
        $nowLocal = DateTimeHelper::utcToLocalInput(DateTimeHelper::nowUtc(), $tz);

        return Response::html(
            $this->view->render('bakery/orders/show', [
                'title' => 'Pesanan ' . (string) $order['order_no'],
                'activeNav' => 'bakery_orders',
                'order' => $order,
                'items' => $this->orders->findItems($id),
                'payments' => $this->payments->listByOrder($id),
                'allowedTransitions' => OrderRepository::ALLOWED_TRANSITIONS[(string) $order['status']] ?? [],
                'nowLocal' => $nowLocal,
            ])
        );
    }

    /**
     * @param array<string, string> $params
     */
    public function editForm(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $order = $this->orders->findById($id);
        if ($order === null) {
            return $this->notFound();
        }
        if ((string) $order['status'] !== 'draft') {
            $this->session->flash('warning', 'Hanya pesanan berstatus Draft yang item-nya dapat diedit.');
            return Response::redirect('/bakery/orders/' . $id);
        }

        $tz = $this->settings->getAppSettings()['timezone'];
        $dbItems = $this->orders->findItems($id);
        $formItems = [];
        foreach ($dbItems as $it) {
            $formItems[] = [
                'product_id' => (string) ($it['product_id'] ?? ''),
                'quantity' => FormatHelper::formatMilliInput((int) $it['quantity_milli']),
                'unit_price' => (string) $it['unit_price'],
                'item_notes' => (string) ($it['item_notes'] ?? ''),
            ];
        }
        if ($formItems === []) {
            $formItems[] = ['product_id' => '', 'quantity' => '1', 'unit_price' => '', 'item_notes' => ''];
        }

        return Response::html(
            $this->view->render('bakery/orders/form', [
                'title' => 'Edit Draft ' . (string) $order['order_no'],
                'activeNav' => 'bakery_orders',
                'mode' => 'edit',
                'action' => '/bakery/orders/' . $id . '/edit',
                'customers' => $this->customers->allActive(),
                'products' => $this->products->allActiveProducts(),
                'order' => [
                    'id' => $id,
                    'order_no' => $order['order_no'],
                    'customer_id' => (string) $order['customer_id'],
                    'new_customer_name' => '',
                    'new_customer_phone' => '',
                    'pickup_at_local' => DateTimeHelper::utcToLocalInput((string) $order['pickup_at'], $tz),
                    'status' => 'draft',
                    'notes' => (string) ($order['notes'] ?? ''),
                ],
                'items' => $formItems,
                'errors' => [],
            ])
        );
    }

    /**
     * @param array<string, string> $params
     */
    public function updateDraft(Request $request, array $params): Response
    {
        $actorId = $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        $order = $this->orders->findById($id);
        if ($order === null) {
            return $this->notFound();
        }
        if ((string) $order['status'] !== 'draft') {
            $this->session->flash('error', 'Pesanan bukan berstatus Draft sehingga item tidak dapat diubah.');
            return Response::redirect('/bakery/orders/' . $id);
        }

        [$orderData, $parsedItems, $errors, $formOrder, $formItems] = $this->validateOrderPayload($request, false);
        if ($errors !== []) {
            $formOrder['id'] = $id;
            $formOrder['order_no'] = $order['order_no'];
            return Response::html(
                $this->view->render('bakery/orders/form', [
                    'title' => 'Edit Draft ' . (string) $order['order_no'],
                    'activeNav' => 'bakery_orders',
                    'mode' => 'edit',
                    'action' => '/bakery/orders/' . $id . '/edit',
                    'customers' => $this->customers->allActive(),
                    'products' => $this->products->allActiveProducts(),
                    'order' => $formOrder,
                    'items' => $formItems,
                    'errors' => $errors,
                ]),
                422
            );
        }

        $this->orders->updateDraftWithItems($id, [
            'customer_id' => (int) $orderData['customer_id'],
            'pickup_at' => (string) $orderData['pickup_at'],
            'notes' => (string) $orderData['notes'],
        ], $parsedItems);

        $this->audit->log($actorId, 'order.update_draft', 'order', $id, 'success', $request, [
            'item_count' => count($parsedItems),
        ]);

        $this->session->flash('success', 'Draft pesanan berhasil diperbarui.');
        return Response::redirect('/bakery/orders/' . $id);
    }

    /**
     * @param array<string, string> $params
     */
    public function updateStatus(Request $request, array $params): Response
    {
        $actorId = $this->auth->id();
        if ($actorId === null) {
            return Response::redirect('/login');
        }

        $id = (int) ($params['id'] ?? 0);
        $order = $this->orders->findById($id);
        if ($order === null) {
            return $this->notFound();
        }

        $nextStatus = $request->postTrimmed('status');
        $cancelReason = $request->postTrimmed('cancellation_reason');

        try {
            $this->orders->transitionStatus($id, $nextStatus, $actorId, $cancelReason);
            $this->audit->log($actorId, 'order.status_change', 'order', $id, 'success', $request, [
                'order_no' => $order['order_no'],
                'from' => $order['status'],
                'to' => $nextStatus,
                'cancellation_reason' => $nextStatus === 'cancelled' ? $cancelReason : null,
            ]);
            $this->session->flash('success', "Status pesanan {$order['order_no']} diperbarui menjadi {$nextStatus}.");
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/bakery/orders/' . $id);
    }

    /**
     * Validate order header and line items, enforcing server-side catalog lookup & arithmetic.
     *
     * @return array{
     *   0: array<string, mixed>,
     *   1: list<array{product_id: int, product_name_snapshot: string, unit_name_snapshot: string, quantity_milli: int, unit_price: int, item_notes: string}>,
     *   2: array<string, string>,
     *   3: array<string, string>,
     *   4: list<array{product_id: string, quantity: string, unit_price: string, item_notes: string}>
     * }
     */
    private function validateOrderPayload(Request $request, bool $allowInlineCustomer): array
    {
        $tz = $this->settings->getAppSettings()['timezone'];
        $customerRaw = $request->postTrimmed('customer_id');
        $newCustName = $allowInlineCustomer ? $request->postTrimmed('new_customer_name') : '';
        $newCustPhone = $allowInlineCustomer ? $request->postTrimmed('new_customer_phone') : '';
        $pickupRaw = $request->postTrimmed('pickup_at');
        $status = $request->postTrimmed('status', 'draft');
        $notes = $request->postTrimmed('notes');

        $validator = new Validator();
        $validator
            ->required('pickup_at', $pickupRaw, 'Tanggal/jam pengambilan')
            ->inList('status', $status, ['draft', 'confirmed'], 'Status awal')
            ->maxLength('notes', $notes, 2000, 'Catatan pesanan')
            ->maxLength('new_customer_name', $newCustName, 140, 'Nama pelanggan baru')
            ->maxLength('new_customer_phone', $newCustPhone, 40, 'Nomor kontak pelanggan baru');

        $customerId = 0;
        if ($customerRaw !== '' && ctype_digit($customerRaw)) {
            $cust = $this->customers->findById((int) $customerRaw);
            if ($cust !== null) {
                $customerId = (int) $cust['id'];
            } else {
                $validator->addError('customer_id', 'Pelanggan tidak ditemukan.');
            }
        } elseif ($newCustName === '') {
            $validator->addError('customer_id', 'Pilih pelanggan yang ada atau isi nama pelanggan baru.');
        }

        $pickupUtc = DateTimeHelper::localInputToUtc($pickupRaw, $tz);
        if ($pickupRaw !== '' && $pickupUtc === null) {
            $validator->addError('pickup_at', 'Format tanggal/jam pengambilan tidak valid.');
        }

        // Parse dynamic item rows
        $prodIds = $request->postArray('product_id');
        $quantities = $request->postArray('quantity');
        $unitPrices = $request->postArray('unit_price');
        $itemNotesList = $request->postArray('item_notes');

        $rowCount = max(count($prodIds), count($quantities), count($unitPrices), count($itemNotesList));
        $formItems = [];
        $parsedItems = [];

        for ($i = 0; $i < $rowCount; $i++) {
            $pidRaw = trim($prodIds[$i] ?? '');
            $qtyRaw = trim($quantities[$i] ?? '');
            $priceRaw = trim($unitPrices[$i] ?? '');
            $inote = trim($itemNotesList[$i] ?? '');

            // Skip completely empty trailing rows
            if ($pidRaw === '' && $qtyRaw === '' && $priceRaw === '' && $inote === '') {
                continue;
            }

            $formItems[] = [
                'product_id' => $pidRaw,
                'quantity' => $qtyRaw,
                'unit_price' => $priceRaw,
                'item_notes' => $inote,
            ];

            if (!ctype_digit($pidRaw)) {
                $validator->addError('items', 'Pilih produk yang valid pada setiap baris item.');
                continue;
            }

            $product = $this->products->findProductById((int) $pidRaw);
            if ($product === null) {
                $validator->addError('items', 'Salah satu produk yang dipilih tidak ditemukan.');
                continue;
            }

            $qtyMilli = FormatHelper::parseQuantityToMilli($qtyRaw);
            if ($qtyMilli === null) {
                $validator->addError('items', 'Jumlah item harus lebih dari 0 (maksimal 3 angka di belakang koma, contoh: 1 atau 1.5).');
                continue;
            }

            // Default unit price comes from active catalog; custom integer price override allowed if explicitly typed
            if ($priceRaw === '') {
                $unitPrice = (int) $product['selling_price'];
            } else {
                $parsedPrice = FormatHelper::parseRupiah($priceRaw);
                if ($parsedPrice === null) {
                    $validator->addError('items', 'Harga satuan item harus berupa angka Rupiah bulat (>= 0).');
                    continue;
                }
                $unitPrice = $parsedPrice;
            }

            $parsedItems[] = [
                'product_id' => (int) $product['id'],
                'product_name_snapshot' => (string) $product['name'],
                'unit_name_snapshot' => (string) $product['unit_name'],
                'quantity_milli' => $qtyMilli,
                'unit_price' => $unitPrice,
                'item_notes' => mb_substr($inote, 0, 500),
            ];
        }

        if ($parsedItems === []) {
            $validator->addError('items', 'Tambahkan minimal satu item produk yang valid.');
        }

        if ($formItems === []) {
            $formItems[] = ['product_id' => '', 'quantity' => '1', 'unit_price' => '', 'item_notes' => ''];
        }

        $formOrder = [
            'customer_id' => $customerRaw,
            'new_customer_name' => $newCustName,
            'new_customer_phone' => $newCustPhone,
            'pickup_at_local' => $pickupRaw,
            'status' => $status,
            'notes' => $notes,
        ];

        $orderData = [
            'customer_id' => $customerId,
            'pickup_at' => $pickupUtc ?? '',
            'status' => $status,
            'notes' => $notes,
        ];

        return [$orderData, $parsedItems, $validator->errors(), $formOrder, $formItems];
    }

    private function notFound(): Response
    {
        return Response::html(
            $this->view->render('errors/error', [
                'title' => '404 — Pesanan Tidak Ditemukan',
                'code' => 404,
                'heading' => 'Pesanan Tidak Ditemukan',
                'message' => 'Pesanan yang dicari tidak tersedia.',
            ]),
            404
        );
    }
}
