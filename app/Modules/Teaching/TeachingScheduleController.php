<?php

declare(strict_types=1);

namespace App\Modules\Teaching;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;

final class TeachingScheduleController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly TeachingScheduleRepository $schedules,
        private readonly TeachingMasterRepository $master,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $ownerId = (int) $this->auth->id();
        $periodParam = $request->query('period_id');
        $periodId = ($periodParam !== '' && ctype_digit($periodParam)) ? (int) $periodParam : null;

        $rows = $this->schedules->list($ownerId, $periodId, false);
        $grouped = [];
        foreach (TeachingScheduleRepository::WEEKDAYS as $dayNum => $dayName) {
            $grouped[$dayNum] = ['name' => $dayName, 'items' => []];
        }
        foreach ($rows as $row) {
            $d = (int) $row['weekday'];
            if (isset($grouped[$d])) {
                $grouped[$d]['items'][] = $row;
            }
        }

        return Response::html(
            $this->view->render('teaching/schedules/index', [
                'title' => 'Jadwal Mengajar',
                'activeNav' => 'teaching_schedules',
                'groupedSchedules' => $grouped,
                'totalCount' => count($rows),
                'periods' => $this->master->listPeriods($ownerId),
                'periodFilter' => $periodParam,
            ])
        );
    }

    public function createForm(Request $request): Response
    {
        $ownerId = (int) $this->auth->id();
        $activePeriod = $this->master->findActivePeriod($ownerId);

        return Response::html(
            $this->view->render('teaching/schedules/form', [
                'title' => 'Tambah Jadwal Mengajar',
                'activeNav' => 'teaching_schedules',
                'mode' => 'create',
                'action' => '/teaching/schedules/create',
                'schedule' => [
                    'academic_period_id' => $activePeriod !== null ? (string) $activePeriod['id'] : '',
                    'subject_id' => '',
                    'class_id' => '',
                    'weekday' => '1',
                    'start_time' => '07:30',
                    'end_time' => '09:00',
                    'room' => '',
                    'notes' => '',
                ],
                'periods' => $this->master->listPeriods($ownerId),
                'subjects' => $this->master->listSubjects($ownerId, true),
                'classes' => $this->master->listClasses($ownerId, true),
                'weekdays' => TeachingScheduleRepository::WEEKDAYS,
                'errors' => [],
            ])
        );
    }

    public function store(Request $request): Response
    {
        $ownerId = (int) $this->auth->id();
        [$data, $errors, $form] = $this->validateInput($request, $ownerId);

        if ($errors !== []) {
            return Response::html(
                $this->view->render('teaching/schedules/form', [
                    'title' => 'Tambah Jadwal Mengajar',
                    'activeNav' => 'teaching_schedules',
                    'mode' => 'create',
                    'action' => '/teaching/schedules/create',
                    'schedule' => $form,
                    'periods' => $this->master->listPeriods($ownerId),
                    'subjects' => $this->master->listSubjects($ownerId, true),
                    'classes' => $this->master->listClasses($ownerId, true),
                    'weekdays' => TeachingScheduleRepository::WEEKDAYS,
                    'errors' => $errors,
                ]),
                422
            );
        }

        $id = $this->schedules->create($ownerId, $data);
        $this->audit->log($ownerId, 'teaching.schedule_create', 'teaching_schedule', $id, 'success', $request);
        $this->session->flash('success', 'Jadwal mengajar berhasil ditambahkan.');
        return Response::redirect('/teaching/schedules');
    }

    /**
     * @param array<string, string> $params
     */
    public function editForm(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        $row = $this->schedules->findById($ownerId, $id);
        if ($row === null) {
            return $this->notFound();
        }

        return Response::html(
            $this->view->render('teaching/schedules/form', [
                'title' => 'Edit Jadwal Mengajar',
                'activeNav' => 'teaching_schedules',
                'mode' => 'edit',
                'action' => '/teaching/schedules/' . $id . '/edit',
                'schedule' => $row,
                'periods' => $this->master->listPeriods($ownerId),
                'subjects' => $this->master->listSubjects($ownerId, false),
                'classes' => $this->master->listClasses($ownerId, false),
                'weekdays' => TeachingScheduleRepository::WEEKDAYS,
                'errors' => [],
            ])
        );
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        if ($this->schedules->findById($ownerId, $id) === null) {
            return $this->notFound();
        }

        [$data, $errors, $form] = $this->validateInput($request, $ownerId);
        if ($errors !== []) {
            $form['id'] = $id;
            return Response::html(
                $this->view->render('teaching/schedules/form', [
                    'title' => 'Edit Jadwal Mengajar',
                    'activeNav' => 'teaching_schedules',
                    'mode' => 'edit',
                    'action' => '/teaching/schedules/' . $id . '/edit',
                    'schedule' => $form,
                    'periods' => $this->master->listPeriods($ownerId),
                    'subjects' => $this->master->listSubjects($ownerId, false),
                    'classes' => $this->master->listClasses($ownerId, false),
                    'weekdays' => TeachingScheduleRepository::WEEKDAYS,
                    'errors' => $errors,
                ]),
                422
            );
        }

        $this->schedules->update($ownerId, $id, $data);
        $this->audit->log($ownerId, 'teaching.schedule_update', 'teaching_schedule', $id, 'success', $request);
        $this->session->flash('success', 'Jadwal mengajar berhasil diperbarui.');
        return Response::redirect('/teaching/schedules');
    }

    /**
     * @param array<string, string> $params
     */
    public function toggleStatus(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        $row = $this->schedules->findById($ownerId, $id);
        if ($row === null) {
            $this->session->flash('error', 'Jadwal tidak ditemukan.');
            return Response::redirect('/teaching/schedules');
        }

        $next = (int) $row['is_active'] !== 1;
        $this->schedules->setActive($ownerId, $id, $next);
        $this->audit->log($ownerId, 'teaching.schedule_status', 'teaching_schedule', $id, 'success', $request, ['is_active' => $next]);
        $this->session->flash('success', 'Status jadwal berhasil diperbarui.');
        return Response::redirect('/teaching/schedules');
    }

    /**
     * @param array<string, string> $params
     */
    public function delete(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        if ($this->schedules->findById($ownerId, $id) === null) {
            $this->session->flash('error', 'Jadwal tidak ditemukan.');
            return Response::redirect('/teaching/schedules');
        }

        $this->schedules->delete($ownerId, $id);
        $this->audit->log($ownerId, 'teaching.schedule_delete', 'teaching_schedule', $id, 'success', $request);
        $this->session->flash('success', 'Jadwal mengajar berhasil dihapus.');
        return Response::redirect('/teaching/schedules');
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, string>}
     */
    private function validateInput(Request $request, int $ownerId): array
    {
        $periodRaw = $request->postTrimmed('academic_period_id');
        $subjectRaw = $request->postTrimmed('subject_id');
        $classRaw = $request->postTrimmed('class_id');
        $weekdayRaw = $request->postTrimmed('weekday');
        $startTime = $request->postTrimmed('start_time');
        $endTime = $request->postTrimmed('end_time');
        $room = $request->postTrimmed('room');
        $notes = $request->postTrimmed('notes');

        $validator = new Validator();
        $validator
            ->required('subject_id', $subjectRaw, 'Mata pelajaran')
            ->required('class_id', $classRaw, 'Kelas')
            ->inList('weekday', $weekdayRaw, ['1', '2', '3', '4', '5', '6', '7'], 'Hari')
            ->required('start_time', $startTime, 'Jam mulai')
            ->required('end_time', $endTime, 'Jam selesai')
            ->maxLength('room', $room, 80, 'Ruang')
            ->maxLength('notes', $notes, 500, 'Catatan');

        $periodId = null;
        if ($periodRaw !== '') {
            if (ctype_digit($periodRaw) && $this->master->findPeriodById($ownerId, (int) $periodRaw) !== null) {
                $periodId = (int) $periodRaw;
            } else {
                $validator->addError('academic_period_id', 'Periode akademik tidak valid.');
            }
        }

        $subjectId = 0;
        if ($subjectRaw !== '') {
            if (ctype_digit($subjectRaw) && $this->master->findSubjectById($ownerId, (int) $subjectRaw) !== null) {
                $subjectId = (int) $subjectRaw;
            } else {
                $validator->addError('subject_id', 'Mata pelajaran tidak valid.');
            }
        }

        $classId = 0;
        if ($classRaw !== '') {
            if (ctype_digit($classRaw) && $this->master->findClassById($ownerId, (int) $classRaw) !== null) {
                $classId = (int) $classRaw;
            } else {
                $validator->addError('class_id', 'Kelas tidak valid.');
            }
        }

        if ($startTime !== '' && preg_match('/^\d{2}:\d{2}$/', $startTime) !== 1) {
            $validator->addError('start_time', 'Format jam mulai harus JJ:MM.');
        }
        if ($endTime !== '' && preg_match('/^\d{2}:\d{2}$/', $endTime) !== 1) {
            $validator->addError('end_time', 'Format jam selesai harus JJ:MM.');
        }
        if ($startTime !== '' && $endTime !== '' && $endTime <= $startTime) {
            $validator->addError('end_time', 'Jam selesai harus lebih besar dari jam mulai.');
        }

        $form = [
            'academic_period_id' => $periodRaw,
            'subject_id' => $subjectRaw,
            'class_id' => $classRaw,
            'weekday' => $weekdayRaw,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'room' => $room,
            'notes' => $notes,
        ];

        $data = [
            'academic_period_id' => $periodId,
            'subject_id' => $subjectId,
            'class_id' => $classId,
            'weekday' => (int) $weekdayRaw,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'room' => $room,
            'notes' => $notes,
        ];

        return [$data, $validator->errors(), $form];
    }

    private function notFound(): Response
    {
        return Response::html(
            $this->view->render('errors/error', [
                'title' => '404 — Jadwal Tidak Ditemukan',
                'code' => 404,
                'heading' => 'Jadwal Mengajar Tidak Ditemukan',
                'message' => 'Data jadwal mengajar tidak tersedia.',
            ]),
            404
        );
    }
}
