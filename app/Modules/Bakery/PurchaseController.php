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

final class PurchaseController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly PurchaseRepository $purchases,
        private readonly IngredientRepository $ingredients,
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $status = $request->query('status');
        $search = $request->query('q');

        return Response::html(
            $this->view->render('bakery/purchases/index', [
                'title' => 'Pembelian Bahan',
                'activeNav' => 'bakery_purchases',
                'purchases' => $this->purchases->list($status, $search),
                'statusFilter' => $status,
                'searchQuery' => $search,
            ])
        );
    }

    public function createForm(Request $request): Response
    {
        $tz = $this->settings->getAppSettings()['timezone'];
        $nowLocal = DateTimeHelper::utcToLocalInput(DateTimeHelper::nowUtc(), $tz);

        return Response::html(
            $this->view->render('bakery/purchases/form', [
                'title' => 'Catat Pembelian Bahan',
                'activeNav' => 'bakery_purchases',
                'ingredients' => $this->ingredients->allActive(),
                'purchase' => [
                    'supplier_name' => '',
                    'purchased_at_local' => $nowLocal,
                    'status' => 'received',
                    'notes' => '',
                ],
                'items' => [
                    ['ingredient_id' => '', 'quantity' => '', 'unit_cost' => '', 'notes' => ''],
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

        $tz = $this->settings->getAppSettings()['timezone'];
        $supplier = $request->postTrimmed('supplier_name');
        $purchasedRaw = $request->postTrimmed('purchased_at');
        $status = $request->postTrimmed('status', 'received');
        $notes = $request->postTrimmed('notes');

        $validator = new Validator();
        $validator
            ->maxLength('supplier_name', $supplier, 140, 'Nama pemasok')
            ->required('purchased_at', $purchasedRaw, 'Tanggal pembelian')
            ->inList('status', $status, ['draft', 'received'], 'Status pembelian')
            ->maxLength('notes', $notes, 1000, 'Catatan');

        $purchasedUtc = DateTimeHelper::localInputToUtc($purchasedRaw, $tz);
        if ($purchasedRaw !== '' && $purchasedUtc === null) {
            $validator->addError('purchased_at', 'Format tanggal pembelian tidak valid.');
        }

        $ingIds = $request->postArray('ingredient_id');
        $qtys = $request->postArray('quantity');
        $costs = $request->postArray('unit_cost');
        $notesList = $request->postArray('item_notes');
        $rowCount = max(count($ingIds), count($qtys), count($costs), count($notesList));

        $formItems = [];
        $parsedItems = [];

        for ($i = 0; $i < $rowCount; $i++) {
            $iidRaw = trim($ingIds[$i] ?? '');
            $qRaw = trim($qtys[$i] ?? '');
            $cRaw = trim($costs[$i] ?? '');
            $nRaw = trim($notesList[$i] ?? '');
            if ($iidRaw === '' && $qRaw === '' && $cRaw === '' && $nRaw === '') {
                continue;
            }
            $formItems[] = ['ingredient_id' => $iidRaw, 'quantity' => $qRaw, 'unit_cost' => $cRaw, 'notes' => $nRaw];

            if (!ctype_digit($iidRaw) || $this->ingredients->findById((int) $iidRaw) === null) {
                $validator->addError('items', 'Pilih bahan baku yang valid pada setiap baris.');
                continue;
            }
            $qMilli = FormatHelper::parseQuantityToMilli($qRaw);
            if ($qMilli === null) {
                $validator->addError('items', 'Kuantitas bahan harus lebih dari 0.');
                continue;
            }
            $unitCost = FormatHelper::parseRupiah($cRaw);
            if ($unitCost === null) {
                $validator->addError('items', 'Harga satuan beli harus angka Rupiah >= 0.');
                continue;
            }

            $parsedItems[] = [
                'ingredient_id' => (int) $iidRaw,
                'quantity_milli' => $qMilli,
                'unit_cost' => $unitCost,
                'notes' => mb_substr($nRaw, 0, 300),
            ];
        }

        if ($parsedItems === []) {
            $validator->addError('items', 'Tambahkan minimal satu item bahan yang dibeli.');
        }
        if ($formItems === []) {
            $formItems[] = ['ingredient_id' => '', 'quantity' => '', 'unit_cost' => '', 'notes' => ''];
        }

        if ($validator->fails()) {
            return Response::html(
                $this->view->render('bakery/purchases/form', [
                    'title' => 'Catat Pembelian Bahan',
                    'activeNav' => 'bakery_purchases',
                    'ingredients' => $this->ingredients->allActive(),
                    'purchase' => [
                        'supplier_name' => $supplier,
                        'purchased_at_local' => $purchasedRaw,
                        'status' => $status,
                        'notes' => $notes,
                    ],
                    'items' => $formItems,
                    'errors' => $validator->errors(),
                ]),
                422
            );
        }

        $created = $this->purchases->createWithItems([
            'supplier_name' => $supplier,
            'purchased_at' => $purchasedUtc ?? DateTimeHelper::nowUtc(),
            'notes' => $notes,
            'status' => $status,
            'created_by' => $actorId,
        ], $parsedItems);

        $this->audit->log($actorId, 'purchase.create', 'ingredient_purchase', $created['id'], 'success', $request, [
            'purchase_no' => $created['purchase_no'],
            'status' => $status,
            'total' => $created['purchase_total'],
        ]);

        $this->session->flash('success', "Pembelian {$created['purchase_no']} berhasil disimpan.");
        return Response::redirect('/bakery/purchases/' . $created['id']);
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $purchase = $this->purchases->findById($id);
        if ($purchase === null) {
            return Response::html($this->view->render('errors/error', [
                'title' => '404 — Pembelian Tidak Ditemukan',
                'code' => 404,
                'heading' => 'Pembelian Tidak Ditemukan',
                'message' => 'Data pembelian bahan tidak tersedia.',
            ]), 404);
        }

        $tz = $this->settings->getAppSettings()['timezone'];
        return Response::html(
            $this->view->render('bakery/purchases/show', [
                'title' => 'Pembelian ' . (string) $purchase['purchase_no'],
                'activeNav' => 'bakery_purchases',
                'purchase' => $purchase,
                'items' => $this->purchases->findItems($id),
                'payments' => $this->purchases->findPayments($id),
                'nowLocal' => DateTimeHelper::utcToLocalInput(DateTimeHelper::nowUtc(), $tz),
            ])
        );
    }

    /**
     * @param array<string, string> $params
     */
    public function receive(Request $request, array $params): Response
    {
        $actorId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);

        try {
            $this->purchases->receiveDraft($id, $actorId);
            $this->audit->log($actorId, 'purchase.receive', 'ingredient_purchase', $id, 'success', $request);
            $this->session->flash('success', 'Barang diterima dan stok masuk otomatis tercatat pada ledger stok.');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/bakery/purchases/' . $id);
    }

    /**
     * @param array<string, string> $params
     */
    public function cancel(Request $request, array $params): Response
    {
        $actorId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);

        try {
            $this->purchases->cancelDraft($id);
            $this->audit->log($actorId, 'purchase.cancel', 'ingredient_purchase', $id, 'success', $request);
            $this->session->flash('success', 'Draft pembelian berhasil dibatalkan.');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/bakery/purchases/' . $id);
    }

    /**
     * @param array<string, string> $params
     */
    public function storePayment(Request $request, array $params): Response
    {
        $actorId = (int) $this->auth->id();
        $purchaseId = (int) ($params['id'] ?? 0);
        $tz = $this->settings->getAppSettings()['timezone'];

        $amount = FormatHelper::parseRupiah($request->postTrimmed('amount'));
        $method = $request->postTrimmed('payment_method', 'cash');
        $paidAtRaw = $request->postTrimmed('paid_at');
        $note = $request->postTrimmed('reference_note');

        if ($amount === null || $amount <= 0) {
            $this->session->flash('error', 'Nominal pembayaran harus lebih dari Rp 0.');
            return Response::redirect('/bakery/purchases/' . $purchaseId);
        }

        $paidUtc = $paidAtRaw !== '' ? DateTimeHelper::localInputToUtc($paidAtRaw, $tz) : DateTimeHelper::nowUtc();
        if ($paidUtc === null) {
            $this->session->flash('error', 'Format tanggal pembayaran tidak valid.');
            return Response::redirect('/bakery/purchases/' . $purchaseId);
        }

        try {
            $payId = $this->purchases->recordPayment($purchaseId, $amount, $method, $paidUtc, $note, $actorId);
            $this->audit->log($actorId, 'purchase_payment.create', 'ingredient_purchase_payment', $payId, 'success', $request, [
                'purchase_id' => $purchaseId,
                'amount' => $amount,
                'payment_method' => $method,
            ]);
            $this->session->flash('success', 'Pembayaran pembelian ' . FormatHelper::rupiah($amount) . ' dicatat ke kas keluar.');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/bakery/purchases/' . $purchaseId);
    }

    /**
     * @param array<string, string> $params
     */
    public function voidPayment(Request $request, array $params): Response
    {
        $actorId = (int) $this->auth->id();
        $payId = (int) ($params['id'] ?? 0);
        $reason = $request->postTrimmed('void_reason');

        try {
            $res = $this->purchases->voidPayment($payId, $reason, $actorId);
            $this->audit->log($actorId, 'purchase_payment.void', 'ingredient_purchase_payment', $payId, 'success', $request, [
                'purchase_id' => $res['purchase_id'],
                'amount' => $res['amount'],
                'void_reason' => $reason,
            ]);
            $this->session->flash('success', "Pembayaran pembelian #{$payId} di-void beserta jurnal pembalik kas.");
            return Response::redirect('/bakery/purchases/' . $res['purchase_id']);
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
            return Response::redirect('/bakery/purchases');
        }
    }
}
