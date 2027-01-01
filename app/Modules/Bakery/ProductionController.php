<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Modules\Users\UserRepository;
use App\Shared\FormatHelper;

final class ProductionController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly ProductionRepository $production,
        private readonly UserRepository $users,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $status = $request->query('status');
        $search = $request->query('q');

        return Response::html(
            $this->view->render('bakery/production/index', [
                'title' => 'Antrean Produksi',
                'activeNav' => 'bakery_production',
                'tasks' => $this->production->list($status, $search),
                'activeUsers' => $this->users->allActive(),
                'statusFilter' => $status,
                'searchQuery' => $search,
            ])
        );
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): Response
    {
        $actorId = $this->auth->id();
        if ($actorId === null) {
            return Response::redirect('/login');
        }

        $taskId = (int) ($params['id'] ?? 0);
        $status = $request->postTrimmed('status');
        $completedRaw = $request->postTrimmed('completed_quantity', '0');
        $assignedRaw = $request->postTrimmed('assigned_to');
        $notes = $request->postTrimmed('notes');

        $completedMilli = FormatHelper::parseNonNegativeQuantityToMilli($completedRaw);
        if ($completedMilli === null) {
            $this->session->flash('error', 'Jumlah selesai tidak valid (gunakan angka >= 0, maks 3 desimal).');
            return Response::redirect('/bakery/production');
        }

        $assignedTo = null;
        if ($assignedRaw !== '' && ctype_digit($assignedRaw)) {
            $assignee = $this->users->findById((int) $assignedRaw);
            if ($assignee !== null && (int) $assignee['is_active'] === 1) {
                $assignedTo = (int) $assignee['id'];
            }
        }

        try {
            $res = $this->production->updateTask($taskId, $status, $completedMilli, $assignedTo, $notes);
            $this->audit->log($actorId, 'production.update', 'production_task', $taskId, 'success', $request, [
                'status' => $status,
                'completed_quantity_milli' => $completedMilli,
                'order_status_synced' => $res['order_status_synced'],
            ]);

            $msg = 'Status produksi berhasil diperbarui.';
            if ($res['order_status_synced'] !== null) {
                $msg .= ' Status pesanan otomatis disinkronkan menjadi ' . $res['order_status_synced'] . '.';
            }
            $this->session->flash('success', $msg);
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        $returnTo = $request->postTrimmed('return_to');
        if ($returnTo === 'order' && isset($res['order_id'])) {
            return Response::redirect('/bakery/orders/' . $res['order_id']);
        }
        return Response::redirect('/bakery/production');
    }
}
