<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Shared\FormatHelper;

final class ConsumptionController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly ConsumptionRepository $consumptions,
        private readonly RecipeRepository $recipes,
        private readonly IngredientRepository $ingredients,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): Response
    {
        $taskId = (int) ($params['id'] ?? 0);
        $task = $this->consumptions->findTaskWithProduct($taskId);
        if ($task === null) {
            return Response::html($this->view->render('errors/error', [
                'title' => '404 — Produksi Tidak Ditemukan',
                'code' => 404,
                'heading' => 'Pekerjaan Produksi Tidak Ditemukan',
                'message' => 'Data pekerjaan produksi tidak tersedia.',
            ]), 404);
        }

        $recorded = $this->consumptions->listByTask($taskId);
        $draft = $this->consumptions->buildDraftFromRecipe($this->recipes, $task);
        $activeRecipe = !empty($task['product_id'])
            ? $this->recipes->findActiveForProduct((int) $task['product_id'])
            : null;

        return Response::html(
            $this->view->render('bakery/production/consumption', [
                'title' => 'Konsumsi Bahan — ' . (string) $task['product_name_snapshot'],
                'activeNav' => 'bakery_production',
                'task' => $task,
                'activeRecipe' => $activeRecipe,
                'draftItems' => $draft,
                'recordedItems' => $recorded,
                'allIngredients' => $this->ingredients->allActive(),
            ])
        );
    }

    /**
     * @param array<string, string> $params
     */
    public function store(Request $request, array $params): Response
    {
        $actorId = (int) $this->auth->id();
        $taskId = (int) ($params['id'] ?? 0);

        $ingIds = $request->postArray('ingredient_id');
        $qtys = $request->postArray('quantity_used');
        $count = max(count($ingIds), count($qtys));

        $entries = [];
        for ($i = 0; $i < $count; $i++) {
            $iidRaw = trim($ingIds[$i] ?? '');
            $qRaw = trim($qtys[$i] ?? '');
            if ($iidRaw === '' || $qRaw === '' || $qRaw === '0') {
                continue;
            }
            if (!ctype_digit($iidRaw)) {
                $this->session->flash('error', 'Bahan baku tidak valid.');
                return Response::redirect('/bakery/production/' . $taskId . '/consumption');
            }
            $qMilli = FormatHelper::parseQuantityToMilli($qRaw);
            if ($qMilli === null) {
                $this->session->flash('error', 'Kuantitas pemakaian bahan tidak valid (maks 3 desimal, > 0).');
                return Response::redirect('/bakery/production/' . $taskId . '/consumption');
            }
            $entries[] = ['ingredient_id' => (int) $iidRaw, 'quantity_used_milli' => $qMilli];
        }

        try {
            $res = $this->consumptions->commitConsumptions($taskId, $entries, $actorId);
            $this->audit->log($actorId, 'production.consume_ingredients', 'production_task', $taskId, 'success', $request, [
                'item_count' => $res['count'],
                'total_cost' => $res['total_cost'],
            ]);
            $this->session->flash(
                'success',
                "Konsumsi {$res['count']} bahan berhasil dikonfirmasi (HPP tercatat: " . FormatHelper::rupiah($res['total_cost']) . ") dan stok keluar dicatat secara atomik."
            );
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/bakery/production/' . $taskId . '/consumption');
    }
}
