<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Auth;
use App\Core\DateTimeHelper;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Bakery\IngredientRepository;
use App\Modules\Bakery\OrderRepository;
use App\Modules\Bakery\ProductionRepository;
use App\Modules\Bakery\ReportRepository;
use App\Modules\Calendar\CalendarRepository;
use App\Modules\Documents\DocumentRepository;
use App\Modules\Settings\SettingsRepository;
use App\Modules\Tasks\TaskRepository;
use App\Modules\Teaching\LessonPlanRepository;
use App\Modules\Teaching\TeachingMasterRepository;
use App\Modules\Teaching\TeachingScheduleRepository;
use DateTimeImmutable;

final class DashboardController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly CalendarRepository $calendar,
        private readonly TaskRepository $tasks,
        private readonly DocumentRepository $documents,
        private readonly SettingsRepository $settings,
        private readonly OrderRepository $orders,
        private readonly ProductionRepository $production,
        private readonly IngredientRepository $ingredients,
        private readonly ReportRepository $reports,
        private readonly TeachingMasterRepository $teachingMaster,
        private readonly TeachingScheduleRepository $teachingSchedules,
        private readonly LessonPlanRepository $lessonPlans
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $appSettings = $this->settings->getAppSettings();
        $tz = $appSettings['timezone'];
        [$todayStart, $todayEnd] = DateTimeHelper::todayUtcBounds($tz);

        $todayEvents = $this->calendar->listTodayForUser($user, $todayStart, $todayEnd);
        $upcomingEvents = $this->calendar->listUpcomingForUser($user, DateTimeHelper::nowUtc(), 5);
        $openTasks = $this->tasks->listOpenForUser($user, 6);

        $isOwner = $this->auth->isOwner();
        $documentCount = $isOwner ? $this->documents->countAll() : null;
        $bakeryMetrics = $this->orders->summaryMetrics();
        $upcomingPickups = $this->orders->listUpcomingPickups(5);
        $openProduction = $this->production->listOpenQueue(5);

        $teachingSummary = null;
        if ($isOwner) {
            $ownerId = (int) $user['id'];
            $weekday = (int) (new DateTimeImmutable('now', DateTimeHelper::safeTimezone($tz)))->format('N');
            $activePeriod = $this->teachingMaster->findActivePeriod($ownerId);
            $teachingSummary = [
                'active_period' => $activePeriod,
                'today_label' => TeachingScheduleRepository::WEEKDAYS[$weekday] ?? 'Hari Ini',
                'today_schedules' => $this->teachingSchedules->listByWeekday(
                    $ownerId,
                    $weekday,
                    $activePeriod !== null ? (int) $activePeriod['id'] : null
                ),
                'plan_counts' => $this->lessonPlans->statusCounts($ownerId),
            ];
        }

        return Response::html(
            $this->view->render('dashboard/index', [
                'title' => 'Beranda',
                'activeNav' => 'dashboard',
                'todayEvents' => $todayEvents,
                'upcomingEvents' => $upcomingEvents,
                'openTasks' => $openTasks,
                'documentCount' => $documentCount,
                'lastBackupAt' => $isOwner ? $appSettings['last_backup_at'] : null,
                'bakeryMetrics' => $bakeryMetrics,
                'lowStockCount' => $this->ingredients->countLowStock(),
                'cashBalance' => $this->reports->totalCashBalance(),
                'upcomingPickups' => $upcomingPickups,
                'openProduction' => $openProduction,
                'teachingSummary' => $teachingSummary,
            ])
        );
    }

    public function teachingNotFound(Request $request): Response
    {
        return Response::html(
            $this->view->render('errors/error', [
                'title' => '404 — Halaman Teaching Tidak Ditemukan',
                'code' => 404,
                'heading' => 'Halaman Tidak Ditemukan',
                'message' => 'Halaman Teaching yang diminta tidak tersedia.',
            ]),
            404
        );
    }

    public function bakeryPlaceholder(Request $request): Response
    {
        return Response::html(
            $this->view->render('dashboard/module_placeholder', [
                'title' => 'Bakery Workspace',
                'activeNav' => 'bakery',
                'moduleType' => 'bakery',
                'heading' => 'Bakery Workspace (Tahap 2 & 4)',
                'description' => 'Ruang kerja bersama keluarga untuk mengelola pelanggan, katalog produk, pesanan made-to-order, DP/pelunasan, antrean produksi, resep, stok bahan, dan laporan kas.',
                'nextPhase' => 'Tahap 2 — Bakery Core',
            ])
        );
    }
}
