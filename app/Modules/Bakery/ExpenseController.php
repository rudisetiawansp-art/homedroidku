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
use DateTimeImmutable;

final class ExpenseController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly ExpenseRepository $expenses,
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $tzName = $this->settings->getAppSettings()['timezone'];
        $tz = DateTimeHelper::safeTimezone($tzName);
        $todayDate = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
        $nowLocal = DateTimeHelper::utcToLocalInput(DateTimeHelper::nowUtc(), $tzName);

        $category = $request->query('category');
        $search = $request->query('q');

        return Response::html(
            $this->view->render('bakery/expenses/index', [
                'title' => 'Pengeluaran Operasional',
                'activeNav' => 'bakery_expenses',
                'expenses' => $this->expenses->list($category, $search),
                'categories' => ExpenseRepository::DEFAULT_CATEGORIES,
                'categoryFilter' => $category,
                'searchQuery' => $search,
                'todayDate' => $todayDate,
                'nowLocal' => $nowLocal,
            ])
        );
    }

    public function store(Request $request): Response
    {
        $actorId = (int) $this->auth->id();
        $tz = $this->settings->getAppSettings()['timezone'];

        $date = $request->postTrimmed('expense_date');
        $category = $request->postTrimmed('category');
        $description = $request->postTrimmed('description');
        $amountRaw = $request->postTrimmed('amount');
        $method = $request->postTrimmed('payment_method', 'cash');
        $paidAtRaw = $request->postTrimmed('paid_at');
        $notes = $request->postTrimmed('notes');

        $amount = FormatHelper::parseRupiah($amountRaw);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || $category === '' || $description === '') {
            $this->session->flash('error', 'Tanggal, kategori, dan deskripsi pengeluaran wajib diisi.');
            return Response::redirect('/bakery/expenses');
        }
        if ($amount === null || $amount <= 0) {
            $this->session->flash('error', 'Nominal pengeluaran harus angka Rupiah lebih dari 0.');
            return Response::redirect('/bakery/expenses');
        }

        $paidUtc = $paidAtRaw !== '' ? DateTimeHelper::localInputToUtc($paidAtRaw, $tz) : DateTimeHelper::nowUtc();
        if ($paidUtc === null) {
            $this->session->flash('error', 'Format waktu bayar tidak valid.');
            return Response::redirect('/bakery/expenses');
        }

        try {
            $id = $this->expenses->create([
                'expense_date' => $date,
                'category' => mb_substr($category, 0, 80),
                'description' => mb_substr($description, 0, 250),
                'amount' => $amount,
                'payment_method' => $method,
                'paid_at' => $paidUtc,
                'notes' => mb_substr($notes, 0, 500),
                'created_by' => $actorId,
            ]);
            $this->audit->log($actorId, 'expense.create', 'expense', $id, 'success', $request, [
                'category' => $category,
                'amount' => $amount,
                'payment_method' => $method,
            ]);
            $this->session->flash('success', 'Pengeluaran ' . FormatHelper::rupiah($amount) . ' berhasil dicatat ke kas keluar.');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/bakery/expenses');
    }
}
