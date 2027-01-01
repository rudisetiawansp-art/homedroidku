<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\DateTimeHelper;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Modules\Settings\SettingsRepository;
use App\Modules\Users\UserRepository;

final class TaskController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly TaskRepository $repo,
        private readonly UserRepository $users,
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

        $status = $request->query('status');
        $module = $request->query('module');
        $search = $request->query('q');
        $tasks = $this->repo->listForUser($user, $status, $module, $search);

        return Response::html(
            $this->view->render('tasks/index', [
                'title' => 'Tugas',
                'activeNav' => 'tasks',
                'tasks' => $tasks,
                'statusFilter' => $status,
                'moduleFilter' => $module,
                'searchQuery' => $search,
                'allowedModules' => TaskPolicy::allowedModules($user),
            ])
        );
    }

    public function createForm(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        return Response::html(
            $this->view->render('tasks/form', [
                'title' => 'Tambah Tugas',
                'activeNav' => 'tasks',
                'mode' => 'create',
                'action' => '/tasks/create',
                'task' => [
                    'title' => '',
                    'description' => '',
                    'due_at_local' => '',
                    'status' => 'open',
                    'priority' => 'normal',
                    'module' => 'general',
                    'visibility' => $this->auth->isOwner() ? 'private' : 'shared',
                    'assigned_to' => '',
                ],
                'activeUsers' => $this->users->allActive(),
                'allowedModules' => TaskPolicy::allowedModules($user),
                'allowedVisibilities' => TaskPolicy::allowedVisibilities($user),
                'errors' => [],
            ])
        );
    }

    public function store(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        [$data, $errors, $formState] = $this->validateInput($request, $user);

        if ($errors !== []) {
            return Response::html(
                $this->view->render('tasks/form', [
                    'title' => 'Tambah Tugas',
                    'activeNav' => 'tasks',
                    'mode' => 'create',
                    'action' => '/tasks/create',
                    'task' => $formState,
                    'activeUsers' => $this->users->allActive(),
                    'allowedModules' => TaskPolicy::allowedModules($user),
                    'allowedVisibilities' => TaskPolicy::allowedVisibilities($user),
                    'errors' => $errors,
                ]),
                422
            );
        }

        $data['created_by'] = (int) $user['id'];
        $id = $this->repo->create($data);

        $this->audit->log((int) $user['id'], 'task.create', 'task', $id, 'success', $request, [
            'module' => $data['module'],
            'visibility' => $data['visibility'],
            'status' => $data['status'],
        ]);

        $this->session->flash('success', 'Tugas baru berhasil disimpan.');
        return Response::redirect('/tasks');
    }

    /**
     * @param array<string, string> $params
     */
    public function editForm(Request $request, array $params): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $id = (int) ($params['id'] ?? 0);
        $task = $this->repo->findById($id);
        if ($task === null) {
            return $this->notFoundOrDenied($request, $user, $id, false);
        }
        if (!TaskPolicy::canEdit($user, $task)) {
            return $this->notFoundOrDenied($request, $user, $id, true);
        }

        $tz = $this->settings->getAppSettings()['timezone'];
        $formState = [
            'id' => $task['id'],
            'title' => (string) $task['title'],
            'description' => (string) ($task['description'] ?? ''),
            'due_at_local' => DateTimeHelper::utcToLocalInput($task['due_at'] !== null ? (string) $task['due_at'] : null, $tz),
            'status' => (string) $task['status'],
            'priority' => (string) $task['priority'],
            'module' => (string) $task['module'],
            'visibility' => (string) $task['visibility'],
            'assigned_to' => $task['assigned_to'] !== null ? (string) $task['assigned_to'] : '',
        ];

        return Response::html(
            $this->view->render('tasks/form', [
                'title' => 'Edit Tugas',
                'activeNav' => 'tasks',
                'mode' => 'edit',
                'action' => '/tasks/' . $id . '/edit',
                'task' => $formState,
                'activeUsers' => $this->users->allActive(),
                'allowedModules' => TaskPolicy::allowedModules($user),
                'allowedVisibilities' => TaskPolicy::allowedVisibilities($user),
                'errors' => [],
            ])
        );
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $id = (int) ($params['id'] ?? 0);
        $task = $this->repo->findById($id);
        if ($task === null) {
            return $this->notFoundOrDenied($request, $user, $id, false);
        }
        if (!TaskPolicy::canEdit($user, $task)) {
            return $this->notFoundOrDenied($request, $user, $id, true);
        }

        [$data, $errors, $formState] = $this->validateInput($request, $user);
        $formState['id'] = $id;

        if ($errors !== []) {
            return Response::html(
                $this->view->render('tasks/form', [
                    'title' => 'Edit Tugas',
                    'activeNav' => 'tasks',
                    'mode' => 'edit',
                    'action' => '/tasks/' . $id . '/edit',
                    'task' => $formState,
                    'activeUsers' => $this->users->allActive(),
                    'allowedModules' => TaskPolicy::allowedModules($user),
                    'allowedVisibilities' => TaskPolicy::allowedVisibilities($user),
                    'errors' => $errors,
                ]),
                422
            );
        }

        $this->repo->update($id, $data);
        $this->audit->log((int) $user['id'], 'task.update', 'task', $id, 'success', $request, [
            'status' => $data['status'],
            'visibility' => $data['visibility'],
        ]);

        $this->session->flash('success', 'Tugas berhasil diperbarui.');
        return Response::redirect('/tasks');
    }

    /**
     * @param array<string, string> $params
     */
    public function updateStatus(Request $request, array $params): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $id = (int) ($params['id'] ?? 0);
        $task = $this->repo->findById($id);
        if ($task === null) {
            return $this->notFoundOrDenied($request, $user, $id, false);
        }
        if (!TaskPolicy::canEdit($user, $task)) {
            return $this->notFoundOrDenied($request, $user, $id, true);
        }

        $status = $request->postTrimmed('status');
        if (!in_array($status, ['open', 'in_progress', 'done', 'cancelled'], true)) {
            $this->session->flash('error', 'Status tugas tidak valid.');
            return Response::redirect('/tasks');
        }

        $this->repo->updateStatus($id, $status);
        $this->audit->log((int) $user['id'], 'task.status_change', 'task', $id, 'success', $request, [
            'from' => $task['status'],
            'to' => $status,
        ]);

        $this->session->flash('success', 'Status tugas berhasil diperbarui.');
        return Response::redirect('/tasks');
    }

    /**
     * @param array<string, string> $params
     */
    public function delete(Request $request, array $params): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $id = (int) ($params['id'] ?? 0);
        $task = $this->repo->findById($id);
        if ($task === null) {
            return $this->notFoundOrDenied($request, $user, $id, false);
        }
        if (!TaskPolicy::canEdit($user, $task)) {
            return $this->notFoundOrDenied($request, $user, $id, true);
        }

        $this->repo->delete($id);
        $this->audit->log((int) $user['id'], 'task.delete', 'task', $id, 'success', $request);
        $this->session->flash('success', 'Tugas berhasil dihapus.');
        return Response::redirect('/tasks');
    }

    /**
     * @param array<string, mixed> $user
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, mixed>}
     */
    private function validateInput(Request $request, array $user): array
    {
        $tz = $this->settings->getAppSettings()['timezone'];
        $title = $request->postTrimmed('title');
        $description = $request->postTrimmed('description');
        $dueRaw = $request->postTrimmed('due_at');
        $status = $request->postTrimmed('status', 'open');
        $priority = $request->postTrimmed('priority', 'normal');
        $module = $request->postTrimmed('module', 'general');
        $visibility = $request->postTrimmed('visibility', 'shared');
        $assignedRaw = $request->postTrimmed('assigned_to');

        $allowedModules = TaskPolicy::allowedModules($user);
        $allowedVisibilities = TaskPolicy::allowedVisibilities($user);

        if (($user['role'] ?? '') !== 'owner') {
            $visibility = 'shared';
        }

        $validator = new Validator();
        $validator
            ->required('title', $title, 'Judul tugas')
            ->maxLength('title', $title, 180, 'Judul tugas')
            ->maxLength('description', $description, 2000, 'Deskripsi')
            ->inList('status', $status, ['open', 'in_progress', 'done', 'cancelled'], 'Status')
            ->inList('priority', $priority, ['low', 'normal', 'high'], 'Prioritas')
            ->inList('module', $module, $allowedModules, 'Modul')
            ->inList('visibility', $visibility, $allowedVisibilities, 'Visibilitas');

        $dueUtc = null;
        if ($dueRaw !== '') {
            $dueUtc = DateTimeHelper::localInputToUtc($dueRaw, $tz);
            if ($dueUtc === null) {
                $validator->addError('due_at', 'Format tenggat waktu tidak valid.');
            }
        }

        $assignedTo = null;
        if ($assignedRaw !== '' && ctype_digit($assignedRaw)) {
            $assignee = $this->users->findById((int) $assignedRaw);
            if ($assignee !== null && (int) $assignee['is_active'] === 1) {
                $assignedTo = (int) $assignee['id'];
            } else {
                $validator->addError('assigned_to', 'Penanggung jawab tidak ditemukan atau tidak aktif.');
            }
        }

        $formState = [
            'title' => $title,
            'description' => $description,
            'due_at_local' => $dueRaw,
            'status' => $status,
            'priority' => $priority,
            'module' => $module,
            'visibility' => $visibility,
            'assigned_to' => $assignedRaw,
        ];

        $data = [
            'title' => $title,
            'description' => $description,
            'due_at' => $dueUtc,
            'status' => $status,
            'priority' => $priority,
            'module' => $module,
            'visibility' => $visibility,
            'assigned_to' => $assignedTo,
        ];

        return [$data, $validator->errors(), $formState];
    }

    /**
     * @param array<string, mixed> $user
     */
    private function notFoundOrDenied(Request $request, array $user, int $id, bool $denied): Response
    {
        if ($denied) {
            $this->audit->log((int) $user['id'], 'access.denied', 'task', $id, 'denied', $request);
            return Response::html(
                $this->view->render('errors/error', [
                    'title' => '403 — Akses Ditolak',
                    'code' => 403,
                    'heading' => 'Akses Tugas Ditolak',
                    'message' => 'Anda tidak memiliki izin untuk mengakses tugas ini.',
                ]),
                403
            );
        }

        return Response::html(
            $this->view->render('errors/error', [
                'title' => '404 — Tugas Tidak Ditemukan',
                'code' => 404,
                'heading' => 'Tugas Tidak Ditemukan',
                'message' => 'Tugas yang Anda cari tidak tersedia.',
            ]),
            404
        );
    }
}
