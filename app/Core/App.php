<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\OwnerOnlyMiddleware;
use App\Modules\Ai\AiContextBuilder;
use App\Modules\Ai\AiController;
use App\Modules\Ai\AiProviderFactory;
use App\Modules\Ai\AiService;
use App\Modules\Ai\AiUsageRepository;
use App\Modules\Auth\AuthController;
use App\Modules\Bakery\BakerySummaryController;
use App\Modules\Bakery\ConsumptionController;
use App\Modules\Bakery\ConsumptionRepository;
use App\Modules\Bakery\CustomerController;
use App\Modules\Bakery\CustomerRepository;
use App\Modules\Bakery\ExpenseController;
use App\Modules\Bakery\ExpenseRepository;
use App\Modules\Bakery\IngredientController;
use App\Modules\Bakery\IngredientRepository;
use App\Modules\Bakery\OrderController;
use App\Modules\Bakery\OrderRepository;
use App\Modules\Bakery\PaymentController;
use App\Modules\Bakery\PaymentRepository;
use App\Modules\Bakery\ProductController;
use App\Modules\Bakery\ProductRepository;
use App\Modules\Bakery\ProductionController;
use App\Modules\Bakery\ProductionRepository;
use App\Modules\Bakery\PurchaseController;
use App\Modules\Bakery\PurchaseRepository;
use App\Modules\Bakery\RecipeController;
use App\Modules\Bakery\RecipeRepository;
use App\Modules\Bakery\ReportController;
use App\Modules\Bakery\ReportRepository;
use App\Modules\Calendar\CalendarController;
use App\Modules\Calendar\CalendarRepository;
use App\Modules\Dashboard\DashboardController;
use App\Modules\Documents\DocumentController;
use App\Modules\Documents\DocumentRepository;
use App\Modules\Health\HealthController;
use App\Modules\Settings\SettingsController;
use App\Modules\Settings\SettingsRepository;
use App\Modules\Tasks\TaskController;
use App\Modules\Tasks\TaskRepository;
use App\Modules\Teaching\LessonPlanController;
use App\Modules\Teaching\LessonPlanRepository;
use App\Modules\Teaching\TeachingJournalController;
use App\Modules\Teaching\TeachingJournalRepository;
use App\Modules\Teaching\TeachingMasterController;
use App\Modules\Teaching\TeachingMasterRepository;
use App\Modules\Teaching\TeachingOverviewController;
use App\Modules\Teaching\TeachingScheduleController;
use App\Modules\Teaching\TeachingScheduleRepository;
use App\Modules\Users\UserController;
use App\Modules\Users\UserRepository;
use App\Shared\FormatHelper;
use App\Shared\Navigation;

final class App
{
    private Config $config;
    private Database $db;
    private Session $session;
    private Csrf $csrf;
    private RateLimiter $rateLimiter;
    private AuditLogger $audit;
    private Auth $auth;
    private View $view;
    private Router $router;
    private FileStorage $fileStorage;
    private BackupService $backupService;
    private SettingsRepository $settingsRepo;

    /**
     * @param array<string, mixed> $configOverrides
     */
    public function __construct(string $rootPath, array $configOverrides = [])
    {
        $this->config = new Config($rootPath, $configOverrides);
        date_default_timezone_set('UTC');

        $this->db = new Database($this->config->getString('db_path'));
        $this->session = new Session($this->config);
        $this->csrf = new Csrf($this->session);
        $this->rateLimiter = new RateLimiter($this->db, $this->config);
        $this->audit = new AuditLogger($this->db);
        $this->auth = new Auth($this->db, $this->session, $this->csrf, $this->rateLimiter, $this->audit);
        $this->view = new View($this->config->rootPath('resources/views'));
        $this->router = new Router();
        $this->fileStorage = new FileStorage($this->config);
        $this->backupService = new BackupService($this->db, $this->config);
        $this->settingsRepo = new SettingsRepository($this->db, $this->config);
    }

    public function handle(Request $request): Response
    {
        try {
            if ($request->path() !== '/health') {
                $this->session->start($request);
            }

            $appSettings = $this->safeAppSettings();
            $currentUser = $request->path() !== '/health' ? $this->auth->user() : null;

            $this->view->share('appSettings', $appSettings);
            $this->view->share('currentUser', $currentUser);
            $this->view->share('isOwner', $currentUser !== null && ($currentUser['role'] ?? '') === 'owner');
            $this->view->share('csrfField', $this->csrf->field());
            $this->view->share('csrfToken', $this->csrf->token());
            $this->view->share('flashes', $request->path() !== '/health' ? $this->session->consumeFlashes() : []);
            $this->view->share('sidebarItems', Navigation::sidebarItems($currentUser));
            $this->view->share('mobileBottomItems', Navigation::mobileBottomItems($currentUser));
            $this->view->share('formatDate', static function (?string $utc, bool $withTime = true) use ($appSettings): string {
                return DateTimeHelper::formatDisplay($utc, $appSettings['timezone'], $appSettings['date_format'], $withTime);
            });
            $this->view->share('formatRupiah', static fn (int $amount): string => FormatHelper::rupiah($amount));
            $this->view->share('formatQty', static fn (int $milli): string => FormatHelper::formatMilli($milli));

            $this->registerRoutes();

            return $this->router->dispatch($request, $this->view);
        } catch (\Throwable $e) {
            return $this->handleException($e, $request);
        }
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function db(): Database
    {
        return $this->db;
    }

    private function registerRoutes(): void
    {
        $userRepo = new UserRepository($this->db);
        $calendarRepo = new CalendarRepository($this->db);
        $taskRepo = new TaskRepository($this->db);
        $docRepo = new DocumentRepository($this->db);
        $customerRepo = new CustomerRepository($this->db);
        $productRepo = new ProductRepository($this->db);
        $orderRepo = new OrderRepository($this->db);
        $paymentRepo = new PaymentRepository($this->db);
        $productionRepo = new ProductionRepository($this->db);
        $ingredientRepo = new IngredientRepository($this->db);
        $recipeRepo = new RecipeRepository($this->db);
        $purchaseRepo = new PurchaseRepository($this->db);
        $consumptionRepo = new ConsumptionRepository($this->db);
        $expenseRepo = new ExpenseRepository($this->db);
        $reportRepo = new ReportRepository($this->db);
        $teachingMasterRepo = new TeachingMasterRepository($this->db);
        $teachingScheduleRepo = new TeachingScheduleRepository($this->db);
        $lessonPlanRepo = new LessonPlanRepository($this->db);
        $teachingJournalRepo = new TeachingJournalRepository($this->db);
        $aiUsageRepo = new AiUsageRepository($this->db);
        $aiProvider = AiProviderFactory::create($this->config);
        $aiService = new AiService($this->config, $aiProvider, $aiUsageRepo);
        $aiContextBuilder = new AiContextBuilder($productRepo, $orderRepo, $productionRepo, $reportRepo);

        $controllers = [
            'auth' => new AuthController($this->auth, $this->session, $this->csrf, $this->view, $userRepo, $this->audit),
            'dashboard' => new DashboardController(
                $this->auth,
                $this->view,
                $calendarRepo,
                $taskRepo,
                $docRepo,
                $this->settingsRepo,
                $orderRepo,
                $productionRepo,
                $ingredientRepo,
                $reportRepo,
                $teachingMasterRepo,
                $teachingScheduleRepo,
                $lessonPlanRepo
            ),
            'calendar' => new CalendarController($this->auth, $this->view, $this->session, $calendarRepo, $this->settingsRepo, $this->audit),
            'tasks' => new TaskController($this->auth, $this->view, $this->session, $taskRepo, $userRepo, $this->settingsRepo, $this->audit),
            'documents' => new DocumentController($this->auth, $this->view, $this->session, $docRepo, $this->fileStorage, $this->audit),
            'users' => new UserController($this->auth, $this->view, $this->session, $userRepo, $this->audit),
            'settings' => new SettingsController($this->auth, $this->view, $this->session, $this->settingsRepo, $this->audit, $this->backupService),
            'health' => new HealthController($this->db),
            'bakery_summary' => new BakerySummaryController($this->view, $customerRepo, $productRepo, $orderRepo, $paymentRepo, $productionRepo, $ingredientRepo, $reportRepo),
            'bakery_customers' => new CustomerController($this->auth, $this->view, $this->session, $customerRepo, $this->audit),
            'bakery_products' => new ProductController($this->auth, $this->view, $this->session, $productRepo, $this->audit),
            'bakery_orders' => new OrderController($this->auth, $this->view, $this->session, $orderRepo, $customerRepo, $productRepo, $paymentRepo, $this->settingsRepo, $this->audit),
            'bakery_payments' => new PaymentController($this->auth, $this->view, $this->session, $paymentRepo, $this->settingsRepo, $this->audit),
            'bakery_production' => new ProductionController($this->auth, $this->view, $this->session, $productionRepo, $userRepo, $this->audit),
            'bakery_ingredients' => new IngredientController($this->auth, $this->view, $this->session, $ingredientRepo, $this->audit),
            'bakery_recipes' => new RecipeController($this->auth, $this->view, $this->session, $recipeRepo, $productRepo, $ingredientRepo, $this->audit),
            'bakery_purchases' => new PurchaseController($this->auth, $this->view, $this->session, $purchaseRepo, $ingredientRepo, $this->settingsRepo, $this->audit),
            'bakery_consumptions' => new ConsumptionController($this->auth, $this->view, $this->session, $consumptionRepo, $recipeRepo, $ingredientRepo, $this->audit),
            'bakery_expenses' => new ExpenseController($this->auth, $this->view, $this->session, $expenseRepo, $this->settingsRepo, $this->audit),
            'bakery_reports' => new ReportController($this->auth, $this->view, $reportRepo, $orderRepo, $ingredientRepo, $this->settingsRepo, $this->audit),
            'ai' => new AiController($this->auth, $this->view, $aiService, $aiContextBuilder, $aiUsageRepo, $productRepo, $this->settingsRepo, $this->audit),
            'teaching_overview' => new TeachingOverviewController($this->auth, $this->view, $this->session, $teachingMasterRepo, $teachingScheduleRepo, $lessonPlanRepo, $teachingJournalRepo, $docRepo, $this->fileStorage, $this->settingsRepo, $this->audit),
            'teaching_master' => new TeachingMasterController($this->auth, $this->view, $this->session, $teachingMasterRepo, $this->audit),
            'teaching_schedules' => new TeachingScheduleController($this->auth, $this->view, $this->session, $teachingScheduleRepo, $teachingMasterRepo, $this->audit),
            'teaching_plans' => new LessonPlanController($this->auth, $this->view, $this->session, $lessonPlanRepo, $teachingMasterRepo, $teachingScheduleRepo, $teachingJournalRepo, $docRepo, $this->fileStorage, $this->audit),
            'teaching_journals' => new TeachingJournalController($this->auth, $this->view, $this->session, $teachingJournalRepo, $lessonPlanRepo, $this->settingsRepo, $this->audit),
        ];

        $middleware = [
            'auth' => new AuthMiddleware($this->auth, $this->session),
            'owner' => new OwnerOnlyMiddleware($this->auth, $this->audit, $this->view),
            'csrf' => new CsrfMiddleware($this->csrf, $this->auth, $this->audit, $this->view),
        ];

        $register = require $this->config->rootPath('routes/web.php');
        $register($this->router, $controllers, $middleware);
    }

    /**
     * @return array{app_name: string, timezone: string, date_format: string, last_backup_at: ?string}
     */
    private function safeAppSettings(): array
    {
        try {
            return $this->settingsRepo->getAppSettings();
        } catch (\Throwable) {
            return [
                'app_name' => $this->config->getString('app_name', 'MyWork'),
                'timezone' => $this->config->getString('app_timezone', 'Asia/Jakarta'),
                'date_format' => 'd/m/Y',
                'last_backup_at' => null,
            ];
        }
    }

    private function handleException(\Throwable $e, Request $request): Response
    {
        // Log minimal safe diagnostic to server error log (never leak secrets/request bodies)
        error_log(sprintf('[MyWork Error] %s: %s in %s:%d', get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()));

        if ($request->wantsJson()) {
            $payload = ['error' => 'Terjadi kesalahan internal pada server.'];
            if ($this->config->isDebug()) {
                $payload['debug'] = $e->getMessage();
            }
            return Response::json($payload, 500);
        }

        $message = $this->config->isDebug()
            ? ($e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')')
            : 'Terjadi kesalahan internal saat memproses permintaan. Silakan coba kembali nanti.';

        try {
            $html = $this->view->render('errors/error', [
                'title' => '500 — Kesalahan Server',
                'code' => 500,
                'heading' => 'Terjadi Kesalahan Server',
                'message' => $message,
            ], 'layouts/auth');
        } catch (\Throwable) {
            $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>500</title></head>'
                . '<body><h1>500 — Terjadi Kesalahan Server</h1><p>' . View::e($message) . '</p></body></html>';
        }

        return Response::html($html, 500);
    }
}
