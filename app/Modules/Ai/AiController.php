<?php

declare(strict_types=1);

namespace App\Modules\Ai;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\DateTimeHelper;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Bakery\ProductRepository;
use App\Modules\Settings\SettingsRepository;
use DateTimeImmutable;

final class AiController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly AiService $ai,
        private readonly AiContextBuilder $contextBuilder,
        private readonly AiUsageRepository $usage,
        private readonly ProductRepository $products,
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $isOwner = $this->auth->isOwner();
        $tz = DateTimeHelper::safeTimezone($this->settings->getAppSettings()['timezone']);
        $nowLocal = new DateTimeImmutable('now', $tz);

        $defaultWorkspace = $isOwner && $request->query('workspace') === 'teaching' ? 'teaching' : 'bakery';

        return Response::html(
            $this->view->render('ai/index', [
                'title' => 'AI Assistant',
                'activeNav' => 'ai',
                'workspace' => $defaultWorkspace,
                'featureKey' => $defaultWorkspace === 'teaching' ? 'lesson_outline' : 'product_description',
                'userInput' => '',
                'selectedProductId' => '',
                'fromDate' => $nowLocal->format('Y-m-01'),
                'toDate' => $nowLocal->format('Y-m-d'),
                'draftOutput' => null,
                'aiError' => null,
                'providerConfigured' => $this->ai->provider()->isConfigured(),
                'providerName' => $this->ai->provider()->providerKey(),
                'modelName' => $this->ai->provider()->modelKey(),
                'products' => $this->products->allActiveProducts(),
                'recentUsage' => $this->usage->listRecentForUser((int) $user['id'], $isOwner, 15),
                'features' => AiService::FEATURES,
            ])
        );
    }

    public function generate(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $isOwner = $this->auth->isOwner();
        $tzName = $this->settings->getAppSettings()['timezone'];
        $tz = DateTimeHelper::safeTimezone($tzName);
        $nowLocal = new DateTimeImmutable('now', $tz);

        $workspace = $request->postTrimmed('workspace', 'bakery');
        $featureKey = $request->postTrimmed('feature_key');
        $userInput = $request->postTrimmed('user_input');
        $productRaw = $request->postTrimmed('product_id');
        $fromDate = $request->postTrimmed('from_date', $nowLocal->format('Y-m-01'));
        $toDate = $request->postTrimmed('to_date', $nowLocal->format('Y-m-d'));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate) !== 1) {
            $fromDate = $nowLocal->format('Y-m-01');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate) !== 1) {
            $toDate = $nowLocal->format('Y-m-d');
        }

        // Strict Teaching workspace check before building any prompt
        if ($workspace === 'teaching' && !$isOwner) {
            $this->audit->log((int) $user['id'], 'access.denied', 'ai_workspace', 'teaching', 'denied', $request);
            $res = $this->ai->generateDraft($user, 'teaching', $featureKey !== '' ? $featureKey : 'lesson_outline', 'blocked');
            return Response::html(
                $this->view->render('errors/error', [
                    'title' => '403 — Akses AI Teaching Ditolak',
                    'code' => 403,
                    'heading' => 'Akses Ditolak',
                    'message' => $res['error'] ?? 'Teaching AI Assistant hanya untuk Owner.',
                ]),
                403
            );
        }

        // Assemble minimal, PII-free operational context when applicable
        $contextParts = [];
        if ($workspace === 'bakery') {
            if ($featureKey === 'product_description' && $productRaw !== '' && ctype_digit($productRaw)) {
                $pCtx = $this->contextBuilder->buildProductContext((int) $productRaw);
                if ($pCtx !== '') {
                    $contextParts[] = $pCtx;
                }
            } elseif ($featureKey === 'production_grouping') {
                $contextParts[] = $this->contextBuilder->buildAnonymizedProductionContext(15);
            } elseif ($featureKey === 'order_summary') {
                $contextParts[] = $this->contextBuilder->buildAnonymizedOrdersContext(15);
            } elseif ($featureKey === 'sales_report_summary') {
                $contextParts[] = $this->contextBuilder->buildAggregateSalesContext($fromDate, $toDate, $tzName);
            }
        }

        if ($userInput !== '') {
            $contextParts[] = "Permintaan / Catatan Pengguna:\n" . $userInput;
        }

        $finalPrompt = implode("\n\n", $contextParts);
        $result = $this->ai->generateDraft($user, $workspace, $featureKey, $finalPrompt);

        $this->audit->log(
            (int) $user['id'],
            'ai.generate',
            'ai_assistant',
            $workspace . ':' . $featureKey,
            $result['ok'] ? 'success' : ($result['status_code'] === 429 ? 'denied' : 'failure'),
            $request,
            [
                'workspace' => $workspace,
                'feature_key' => $featureKey,
                'status_code' => $result['status_code'],
            ]
        );

        return Response::html(
            $this->view->render('ai/index', [
                'title' => 'AI Assistant',
                'activeNav' => 'ai',
                'workspace' => $workspace,
                'featureKey' => $featureKey,
                'userInput' => $userInput,
                'selectedProductId' => $productRaw,
                'fromDate' => $fromDate,
                'toDate' => $toDate,
                'draftOutput' => $result['ok'] ? ($result['draft'] ?? '') : null,
                'aiError' => !$result['ok'] ? ($result['error'] ?? 'Permintaan AI gagal.') : null,
                'providerConfigured' => $this->ai->provider()->isConfigured(),
                'providerName' => $this->ai->provider()->providerKey(),
                'modelName' => $this->ai->provider()->modelKey(),
                'products' => $this->products->allActiveProducts(),
                'recentUsage' => $this->usage->listRecentForUser((int) $user['id'], $isOwner, 15),
                'features' => AiService::FEATURES,
            ]),
            $result['status_code']
        );
    }
}
