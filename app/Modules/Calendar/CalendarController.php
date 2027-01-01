<?php

declare(strict_types=1);

namespace App\Modules\Calendar;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\DateTimeHelper;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Modules\Settings\SettingsRepository;

final class CalendarController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly CalendarRepository $repo,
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

        $module = $request->query('module');
        $search = $request->query('q');
        $events = $this->repo->listForUser($user, $module, $search);

        return Response::html(
            $this->view->render('calendar/index', [
                'title' => 'Agenda & Kalender',
                'activeNav' => 'calendar',
                'events' => $events,
                'moduleFilter' => $module,
                'searchQuery' => $search,
                'allowedModules' => CalendarPolicy::allowedModules($user),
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
            $this->view->render('calendar/form', [
                'title' => 'Tambah Agenda',
                'activeNav' => 'calendar',
                'mode' => 'create',
                'action' => '/calendar/create',
                'event' => [
                    'title' => '',
                    'description' => '',
                    'location' => '',
                    'starts_at_local' => '',
                    'ends_at_local' => '',
                    'all_day' => 0,
                    'module' => 'general',
                    'visibility' => $this->auth->isOwner() ? 'private' : 'shared',
                ],
                'allowedModules' => CalendarPolicy::allowedModules($user),
                'allowedVisibilities' => CalendarPolicy::allowedVisibilities($user),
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
                $this->view->render('calendar/form', [
                    'title' => 'Tambah Agenda',
                    'activeNav' => 'calendar',
                    'mode' => 'create',
                    'action' => '/calendar/create',
                    'event' => $formState,
                    'allowedModules' => CalendarPolicy::allowedModules($user),
                    'allowedVisibilities' => CalendarPolicy::allowedVisibilities($user),
                    'errors' => $errors,
                ]),
                422
            );
        }

        $data['created_by'] = (int) $user['id'];
        $id = $this->repo->create($data);

        $this->audit->log((int) $user['id'], 'calendar.create', 'calendar_event', $id, 'success', $request, [
            'module' => $data['module'],
            'visibility' => $data['visibility'],
        ]);

        $this->session->flash('success', 'Agenda baru berhasil disimpan.');
        return Response::redirect('/calendar');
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
        $event = $this->repo->findById($id);
        if ($event === null) {
            return $this->notFoundOrDenied($request, $user, $id, false);
        }

        if (!CalendarPolicy::canEdit($user, $event)) {
            return $this->notFoundOrDenied($request, $user, $id, true);
        }

        $tz = $this->settings->getAppSettings()['timezone'];
        $formState = [
            'id' => $event['id'],
            'title' => (string) $event['title'],
            'description' => (string) ($event['description'] ?? ''),
            'location' => (string) ($event['location'] ?? ''),
            'starts_at_local' => DateTimeHelper::utcToLocalInput((string) $event['starts_at'], $tz),
            'ends_at_local' => DateTimeHelper::utcToLocalInput($event['ends_at'] !== null ? (string) $event['ends_at'] : null, $tz),
            'all_day' => (int) $event['all_day'],
            'module' => (string) $event['module'],
            'visibility' => (string) $event['visibility'],
        ];

        return Response::html(
            $this->view->render('calendar/form', [
                'title' => 'Edit Agenda',
                'activeNav' => 'calendar',
                'mode' => 'edit',
                'action' => '/calendar/' . $id . '/edit',
                'event' => $formState,
                'allowedModules' => CalendarPolicy::allowedModules($user),
                'allowedVisibilities' => CalendarPolicy::allowedVisibilities($user),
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
        $event = $this->repo->findById($id);
        if ($event === null) {
            return $this->notFoundOrDenied($request, $user, $id, false);
        }
        if (!CalendarPolicy::canEdit($user, $event)) {
            return $this->notFoundOrDenied($request, $user, $id, true);
        }

        [$data, $errors, $formState] = $this->validateInput($request, $user);
        $formState['id'] = $id;

        if ($errors !== []) {
            return Response::html(
                $this->view->render('calendar/form', [
                    'title' => 'Edit Agenda',
                    'activeNav' => 'calendar',
                    'mode' => 'edit',
                    'action' => '/calendar/' . $id . '/edit',
                    'event' => $formState,
                    'allowedModules' => CalendarPolicy::allowedModules($user),
                    'allowedVisibilities' => CalendarPolicy::allowedVisibilities($user),
                    'errors' => $errors,
                ]),
                422
            );
        }

        $this->repo->update($id, $data);
        $this->audit->log((int) $user['id'], 'calendar.update', 'calendar_event', $id, 'success', $request, [
            'module' => $data['module'],
            'visibility' => $data['visibility'],
        ]);

        $this->session->flash('success', 'Agenda berhasil diperbarui.');
        return Response::redirect('/calendar');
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
        $event = $this->repo->findById($id);
        if ($event === null) {
            return $this->notFoundOrDenied($request, $user, $id, false);
        }
        if (!CalendarPolicy::canEdit($user, $event)) {
            return $this->notFoundOrDenied($request, $user, $id, true);
        }

        $this->repo->delete($id);
        $this->audit->log((int) $user['id'], 'calendar.delete', 'calendar_event', $id, 'success', $request);
        $this->session->flash('success', 'Agenda berhasil dihapus.');
        return Response::redirect('/calendar');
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
        $location = $request->postTrimmed('location');
        $startsRaw = $request->postTrimmed('starts_at');
        $endsRaw = $request->postTrimmed('ends_at');
        $allDay = $request->post('all_day') === '1' ? 1 : 0;
        $module = $request->postTrimmed('module', 'general');
        $visibility = $request->postTrimmed('visibility', 'shared');

        $allowedModules = CalendarPolicy::allowedModules($user);
        $allowedVisibilities = CalendarPolicy::allowedVisibilities($user);

        // Enforce server-side visibility baseline for non-owners
        if (($user['role'] ?? '') !== 'owner') {
            $visibility = 'shared';
        }

        $validator = new Validator();
        $validator
            ->required('title', $title, 'Judul agenda')
            ->maxLength('title', $title, 180, 'Judul agenda')
            ->maxLength('description', $description, 2000, 'Deskripsi')
            ->maxLength('location', $location, 180, 'Lokasi')
            ->inList('module', $module, $allowedModules, 'Modul')
            ->inList('visibility', $visibility, $allowedVisibilities, 'Visibilitas')
            ->required('starts_at', $startsRaw, 'Waktu mulai');

        $startsUtc = DateTimeHelper::localInputToUtc($startsRaw, $tz);
        if ($startsRaw !== '' && $startsUtc === null) {
            $validator->addError('starts_at', 'Format waktu mulai tidak valid.');
        }

        $endsUtc = null;
        if ($endsRaw !== '') {
            $endsUtc = DateTimeHelper::localInputToUtc($endsRaw, $tz);
            if ($endsUtc === null) {
                $validator->addError('ends_at', 'Format waktu selesai tidak valid.');
            } elseif ($startsUtc !== null && $endsUtc < $startsUtc) {
                $validator->addError('ends_at', 'Waktu selesai tidak boleh lebih awal dari waktu mulai.');
            }
        }

        $formState = [
            'title' => $title,
            'description' => $description,
            'location' => $location,
            'starts_at_local' => $startsRaw,
            'ends_at_local' => $endsRaw,
            'all_day' => $allDay,
            'module' => $module,
            'visibility' => $visibility,
        ];

        $data = [
            'title' => $title,
            'description' => $description,
            'location' => $location,
            'starts_at' => $startsUtc ?? '',
            'ends_at' => $endsUtc,
            'all_day' => $allDay,
            'module' => $module,
            'visibility' => $visibility,
            'color_key' => $module,
        ];

        return [$data, $validator->errors(), $formState];
    }

    /**
     * @param array<string, mixed> $user
     */
    private function notFoundOrDenied(Request $request, array $user, int $id, bool $denied): Response
    {
        if ($denied) {
            $this->audit->log((int) $user['id'], 'access.denied', 'calendar_event', $id, 'denied', $request);
            return Response::html(
                $this->view->render('errors/error', [
                    'title' => '403 — Akses Ditolak',
                    'code' => 403,
                    'heading' => 'Akses Agenda Ditolak',
                    'message' => 'Anda tidak memiliki izin untuk mengakses agenda ini.',
                ]),
                403
            );
        }

        return Response::html(
            $this->view->render('errors/error', [
                'title' => '404 — Agenda Tidak Ditemukan',
                'code' => 404,
                'heading' => 'Agenda Tidak Ditemukan',
                'message' => 'Agenda yang Anda cari tidak tersedia.',
            ]),
            404
        );
    }
}
