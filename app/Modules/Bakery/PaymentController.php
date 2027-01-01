<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\DateTimeHelper;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Modules\Settings\SettingsRepository;
use App\Shared\FormatHelper;

final class PaymentController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly PaymentRepository $payments,
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $status = $request->query('status');
        $method = $request->query('method');
        $search = $request->query('q');

        return Response::html(
            $this->view->render('bakery/payments/index', [
                'title' => 'Pembayaran Pesanan',
                'activeNav' => 'bakery_payments',
                'payments' => $this->payments->listAll($status, $method, $search),
                'netReceipts' => $this->payments->totalNetReceipts(),
                'statusFilter' => $status,
                'methodFilter' => $method,
                'searchQuery' => $search,
            ])
        );
    }

    /**
     * @param array<string, string> $params
     */
    public function store(Request $request, array $params): Response
    {
        $actorId = $this->auth->id();
        if ($actorId === null) {
            return Response::redirect('/login');
        }

        $orderId = (int) ($params['id'] ?? 0);
        $tz = $this->settings->getAppSettings()['timezone'];
        $amountRaw = $request->postTrimmed('amount');
        $method = $request->postTrimmed('payment_method', 'transfer');
        $paidAtRaw = $request->postTrimmed('paid_at');
        $note = $request->postTrimmed('reference_note');

        $amount = FormatHelper::parseRupiah($amountRaw);
        if ($amount === null || $amount <= 0) {
            $this->session->flash('error', 'Nominal pembayaran harus berupa angka Rupiah lebih dari 0.');
            return Response::redirect('/bakery/orders/' . $orderId);
        }

        $paidAtUtc = $paidAtRaw !== ''
            ? DateTimeHelper::localInputToUtc($paidAtRaw, $tz)
            : DateTimeHelper::nowUtc();

        if ($paidAtUtc === null) {
            $this->session->flash('error', 'Format tanggal pembayaran tidak valid.');
            return Response::redirect('/bakery/orders/' . $orderId);
        }

        try {
            $paymentId = $this->payments->recordPayment($orderId, $amount, $method, $paidAtUtc, $note, $actorId);
            $this->audit->log($actorId, 'order_payment.create', 'order_payment', $paymentId, 'success', $request, [
                'order_id' => $orderId,
                'amount' => $amount,
                'payment_method' => $method,
            ]);
            $this->session->flash('success', 'Pembayaran ' . FormatHelper::rupiah($amount) . ' berhasil dicatat ke histori & kas.');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/bakery/orders/' . $orderId);
    }

    /**
     * @param array<string, string> $params
     */
    public function void(Request $request, array $params): Response
    {
        $actorId = $this->auth->id();
        if ($actorId === null) {
            return Response::redirect('/login');
        }

        $paymentId = (int) ($params['id'] ?? 0);
        $reason = $request->postTrimmed('void_reason');
        $returnTo = $request->postTrimmed('return_to');

        try {
            $res = $this->payments->voidPayment($paymentId, $reason, $actorId);
            $this->audit->log($actorId, 'order_payment.void', 'order_payment', $paymentId, 'success', $request, [
                'order_id' => $res['order_id'],
                'amount' => $res['amount'],
                'void_reason' => $reason,
            ]);
            $this->session->flash('success', "Pembayaran #{$paymentId} berhasil dibatalkan (void) dengan jurnal pembalik kas.");
            if ($returnTo === 'payments') {
                return Response::redirect('/bakery/payments');
            }
            return Response::redirect('/bakery/orders/' . $res['order_id']);
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
            return Response::redirect($returnTo === 'payments' ? '/bakery/payments' : '/bakery/orders');
        }
    }
}
