<?php

declare(strict_types=1);

namespace App\Modules\Teaching;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\FileStorage;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Modules\Documents\DocumentRepository;

final class LessonPlanController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly LessonPlanRepository $plans,
        private readonly TeachingMasterRepository $master,
        private readonly TeachingScheduleRepository $schedules,
        private readonly TeachingJournalRepository $journals,
        private readonly DocumentRepository $documents,
        private readonly FileStorage $storage,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $ownerId = (int) $this->auth->id();
        $status = $request->query('status');
        $subjectId = $request->query('subject_id');
        $classId = $request->query('class_id');
        $periodId = $request->query('period_id');
        $search = $request->query('q');

        return Response::html(
            $this->view->render('teaching/plans/index', [
                'title' => 'Perencanaan Pembelajaran',
                'activeNav' => 'teaching_plans',
                'plans' => $this->plans->list($ownerId, $status, $subjectId, $classId, $periodId, $search),
                'periods' => $this->master->listPeriods($ownerId),
                'subjects' => $this->master->listSubjects($ownerId, false),
                'classes' => $this->master->listClasses($ownerId, false),
                'statusFilter' => $status,
                'subjectFilter' => $subjectId,
                'classFilter' => $classId,
                'periodFilter' => $periodId,
                'searchQuery' => $search,
            ])
        );
    }

    public function createForm(Request $request): Response
    {
        $ownerId = (int) $this->auth->id();
        $activePeriod = $this->master->findActivePeriod($ownerId);

        $plan = [
            'academic_period_id' => $activePeriod !== null ? (string) $activePeriod['id'] : '',
            'teaching_schedule_id' => '',
            'subject_id' => '',
            'class_id' => '',
            'plan_date' => '',
            'title' => '',
            'topic' => '',
            'learning_objectives' => '',
            'learning_materials' => '',
            'learning_activities' => '',
            'assessment_plan' => '',
            'reflection' => '',
            'status' => 'draft',
        ];

        // Optional pre-fill from schedule_id
        $scheduleParam = $request->query('schedule_id');
        if ($scheduleParam !== '' && ctype_digit($scheduleParam)) {
            $sched = $this->schedules->findById($ownerId, (int) $scheduleParam);
            if ($sched !== null) {
                $plan['teaching_schedule_id'] = (string) $sched['id'];
                $plan['academic_period_id'] = (string) ($sched['academic_period_id'] ?? $plan['academic_period_id']);
                $plan['subject_id'] = (string) $sched['subject_id'];
                $plan['class_id'] = (string) $sched['class_id'];
            }
        }

        return Response::html(
            $this->view->render('teaching/plans/form', [
                'title' => 'Buat Rencana Pembelajaran',
                'activeNav' => 'teaching_plans',
                'mode' => 'create',
                'action' => '/teaching/plans/create',
                'plan' => $plan,
                'periods' => $this->master->listPeriods($ownerId),
                'subjects' => $this->master->listSubjects($ownerId, true),
                'classes' => $this->master->listClasses($ownerId, true),
                'schedules' => $this->schedules->list($ownerId, null, true),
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
                $this->view->render('teaching/plans/form', [
                    'title' => 'Buat Rencana Pembelajaran',
                    'activeNav' => 'teaching_plans',
                    'mode' => 'create',
                    'action' => '/teaching/plans/create',
                    'plan' => $form,
                    'periods' => $this->master->listPeriods($ownerId),
                    'subjects' => $this->master->listSubjects($ownerId, true),
                    'classes' => $this->master->listClasses($ownerId, true),
                    'schedules' => $this->schedules->list($ownerId, null, true),
                    'weekdays' => TeachingScheduleRepository::WEEKDAYS,
                    'errors' => $errors,
                ]),
                422
            );
        }

        $id = $this->plans->create($ownerId, $data);
        $this->audit->log($ownerId, 'teaching.plan_create', 'lesson_plan', $id, 'success', $request, [
            'status' => $data['status'],
        ]);

        $this->session->flash('success', 'Rencana pembelajaran berhasil disimpan.');
        return Response::redirect('/teaching/plans/' . $id);
    }

    /**
     * @param array<string, string> $params
     */
    public function show(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        $plan = $this->plans->findById($ownerId, $id);
        if ($plan === null) {
            return $this->notFound();
        }

        $attachments = $this->plans->listAttachments($id);
        $attachedIds = array_map(static fn (array $d): int => (int) $d['id'], $attachments);
        $availableDocs = array_values(array_filter(
            $this->documents->listAll('teaching'),
            static fn (array $d): bool => !in_array((int) $d['id'], $attachedIds, true)
        ));

        return Response::html(
            $this->view->render('teaching/plans/show', [
                'title' => (string) $plan['title'],
                'activeNav' => 'teaching_plans',
                'plan' => $plan,
                'attachments' => $attachments,
                'availableDocs' => $availableDocs,
                'journals' => $this->journals->list($ownerId, $id),
                'weekdays' => TeachingScheduleRepository::WEEKDAYS,
            ])
        );
    }

    /**
     * @param array<string, string> $params
     */
    public function editForm(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        $plan = $this->plans->findById($ownerId, $id);
        if ($plan === null) {
            return $this->notFound();
        }

        return Response::html(
            $this->view->render('teaching/plans/form', [
                'title' => 'Edit Rencana Pembelajaran',
                'activeNav' => 'teaching_plans',
                'mode' => 'edit',
                'action' => '/teaching/plans/' . $id . '/edit',
                'plan' => $plan,
                'periods' => $this->master->listPeriods($ownerId),
                'subjects' => $this->master->listSubjects($ownerId, false),
                'classes' => $this->master->listClasses($ownerId, false),
                'schedules' => $this->schedules->list($ownerId, null, false),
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
        if ($this->plans->findById($ownerId, $id) === null) {
            return $this->notFound();
        }

        [$data, $errors, $form] = $this->validateInput($request, $ownerId);
        if ($errors !== []) {
            $form['id'] = $id;
            return Response::html(
                $this->view->render('teaching/plans/form', [
                    'title' => 'Edit Rencana Pembelajaran',
                    'activeNav' => 'teaching_plans',
                    'mode' => 'edit',
                    'action' => '/teaching/plans/' . $id . '/edit',
                    'plan' => $form,
                    'periods' => $this->master->listPeriods($ownerId),
                    'subjects' => $this->master->listSubjects($ownerId, false),
                    'classes' => $this->master->listClasses($ownerId, false),
                    'schedules' => $this->schedules->list($ownerId, null, false),
                    'weekdays' => TeachingScheduleRepository::WEEKDAYS,
                    'errors' => $errors,
                ]),
                422
            );
        }

        $this->plans->update($ownerId, $id, $data);
        $this->audit->log($ownerId, 'teaching.plan_update', 'lesson_plan', $id, 'success', $request, [
            'status' => $data['status'],
        ]);

        $this->session->flash('success', 'Rencana pembelajaran berhasil diperbarui.');
        return Response::redirect('/teaching/plans/' . $id);
    }

    /**
     * @param array<string, string> $params
     */
    public function duplicate(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        $newId = $this->plans->duplicateAsDraft($ownerId, $id);
        if ($newId === null) {
            return $this->notFound();
        }

        $this->audit->log($ownerId, 'teaching.plan_duplicate', 'lesson_plan', $newId, 'success', $request, [
            'source_id' => $id,
        ]);
        $this->session->flash('success', 'Salinan draft rencana pembelajaran berhasil dibuat dari template.');
        return Response::redirect('/teaching/plans/' . $newId . '/edit');
    }

    /**
     * @param array<string, string> $params
     */
    public function delete(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        if ($this->plans->findById($ownerId, $id) === null) {
            $this->session->flash('error', 'Rencana pembelajaran tidak ditemukan.');
            return Response::redirect('/teaching/plans');
        }

        $this->plans->delete($ownerId, $id);
        $this->audit->log($ownerId, 'teaching.plan_delete', 'lesson_plan', $id, 'success', $request);
        $this->session->flash('success', 'Rencana pembelajaran berhasil dihapus.');
        return Response::redirect('/teaching/plans');
    }

    /**
     * @param array<string, string> $params
     */
    public function attachDocument(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $planId = (int) ($params['id'] ?? 0);
        if ($this->plans->findById($ownerId, $planId) === null) {
            return $this->notFound();
        }

        $docRaw = $request->postTrimmed('document_id');
        if (!ctype_digit($docRaw)) {
            $this->session->flash('error', 'Pilih dokumen yang valid untuk dilampirkan.');
            return Response::redirect('/teaching/plans/' . $planId);
        }

        $doc = $this->documents->findById((int) $docRaw);
        if ($doc === null || (int) $doc['owner_user_id'] !== $ownerId) {
            $this->session->flash('error', 'Dokumen tidak ditemukan.');
            return Response::redirect('/teaching/plans/' . $planId);
        }

        $this->plans->attachDocument($planId, (int) $doc['id']);
        $this->audit->log($ownerId, 'teaching.plan_attach_doc', 'lesson_plan', $planId, 'success', $request, [
            'document_id' => (int) $doc['id'],
        ]);
        $this->session->flash('success', 'Dokumen berhasil dilampirkan pada rencana pembelajaran.');
        return Response::redirect('/teaching/plans/' . $planId);
    }

    /**
     * @param array<string, string> $params
     */
    public function uploadDocument(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $planId = (int) ($params['id'] ?? 0);
        if ($this->plans->findById($ownerId, $planId) === null) {
            return $this->notFound();
        }

        $file = $request->file('document_file');
        $desc = $request->postTrimmed('description');
        if ($file === null) {
            $this->session->flash('error', 'Silakan pilih file untuk dilampirkan.');
            return Response::redirect('/teaching/plans/' . $planId);
        }

        $stored = $this->storage->storeUploadedFile($file);
        if (!$stored['ok']) {
            $this->session->flash('error', (string) ($stored['error'] ?? 'File tidak valid.'));
            return Response::redirect('/teaching/plans/' . $planId);
        }

        $docId = $this->documents->create([
            'owner_user_id' => $ownerId,
            'module' => 'teaching',
            'visibility' => 'private',
            'original_name' => $stored['original_name'],
            'stored_name' => $stored['stored_name'],
            'storage_path' => $stored['storage_path'],
            'mime_type' => $stored['mime_type'],
            'size_bytes' => $stored['size_bytes'],
            'checksum_sha256' => $stored['checksum_sha256'],
            'description' => mb_substr($desc, 0, 1000),
        ]);

        $this->plans->attachDocument($planId, $docId);
        $this->audit->log($ownerId, 'teaching.plan_upload_doc', 'lesson_plan', $planId, 'success', $request, [
            'document_id' => $docId,
        ]);

        $this->session->flash('success', 'File berhasil diunggah ke penyimpanan privat dan dilampirkan.');
        return Response::redirect('/teaching/plans/' . $planId);
    }

    /**
     * @param array<string, string> $params
     */
    public function detachDocument(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $planId = (int) ($params['id'] ?? 0);
        $docId = (int) ($params['docId'] ?? 0);
        if ($this->plans->findById($ownerId, $planId) === null) {
            return $this->notFound();
        }

        $this->plans->detachDocument($planId, $docId);
        $this->audit->log($ownerId, 'teaching.plan_detach_doc', 'lesson_plan', $planId, 'success', $request, [
            'document_id' => $docId,
        ]);
        $this->session->flash('success', 'Lampiran dilepas dari rencana pembelajaran (file tetap tersimpan di arsip).');
        return Response::redirect('/teaching/plans/' . $planId);
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, string>}
     */
    private function validateInput(Request $request, int $ownerId): array
    {
        $periodRaw = $request->postTrimmed('academic_period_id');
        $scheduleRaw = $request->postTrimmed('teaching_schedule_id');
        $subjectRaw = $request->postTrimmed('subject_id');
        $classRaw = $request->postTrimmed('class_id');
        $planDate = $request->postTrimmed('plan_date');
        $title = $request->postTrimmed('title');
        $topic = $request->postTrimmed('topic');
        $objectives = $request->postTrimmed('learning_objectives');
        $materials = $request->postTrimmed('learning_materials');
        $activities = $request->postTrimmed('learning_activities');
        $assessment = $request->postTrimmed('assessment_plan');
        $reflection = $request->postTrimmed('reflection');
        $status = $request->postTrimmed('status', 'draft');

        $validator = new Validator();
        $validator
            ->required('title', $title, 'Judul rencana pembelajaran')
            ->maxLength('title', $title, 200, 'Judul rencana pembelajaran')
            ->maxLength('topic', $topic, 250, 'Materi / topik')
            ->maxLength('learning_objectives', $objectives, 4000, 'Tujuan pembelajaran')
            ->maxLength('learning_materials', $materials, 4000, 'Sumber / bahan')
            ->maxLength('learning_activities', $activities, 6000, 'Aktivitas pembelajaran')
            ->maxLength('assessment_plan', $assessment, 4000, 'Rencana asesmen')
            ->maxLength('reflection', $reflection, 4000, 'Refleksi')
            ->inList('status', $status, LessonPlanRepository::STATUSES, 'Status');

        if ($planDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $planDate) !== 1) {
            $validator->addError('plan_date', 'Format tanggal rencana harus YYYY-MM-DD.');
        }

        $scheduleId = null;
        if ($scheduleRaw !== '') {
            if (ctype_digit($scheduleRaw)) {
                $sched = $this->schedules->findById($ownerId, (int) $scheduleRaw);
                if ($sched !== null) {
                    $scheduleId = (int) $sched['id'];
                    // Auto-fill period/subject/class from schedule if omitted
                    if ($periodRaw === '' && !empty($sched['academic_period_id'])) {
                        $periodRaw = (string) $sched['academic_period_id'];
                    }
                    if ($subjectRaw === '') {
                        $subjectRaw = (string) $sched['subject_id'];
                    }
                    if ($classRaw === '') {
                        $classRaw = (string) $sched['class_id'];
                    }
                } else {
                    $validator->addError('teaching_schedule_id', 'Jadwal mengajar tidak ditemukan.');
                }
            } else {
                $validator->addError('teaching_schedule_id', 'Jadwal mengajar tidak valid.');
            }
        }

        $periodId = null;
        if ($periodRaw !== '') {
            if (ctype_digit($periodRaw) && $this->master->findPeriodById($ownerId, (int) $periodRaw) !== null) {
                $periodId = (int) $periodRaw;
            } else {
                $validator->addError('academic_period_id', 'Periode akademik tidak valid.');
            }
        }

        $subjectId = null;
        if ($subjectRaw !== '') {
            if (ctype_digit($subjectRaw) && $this->master->findSubjectById($ownerId, (int) $subjectRaw) !== null) {
                $subjectId = (int) $subjectRaw;
            } else {
                $validator->addError('subject_id', 'Mata pelajaran tidak valid.');
            }
        }

        $classId = null;
        if ($classRaw !== '') {
            if (ctype_digit($classRaw) && $this->master->findClassById($ownerId, (int) $classRaw) !== null) {
                $classId = (int) $classRaw;
            } else {
                $validator->addError('class_id', 'Kelas tidak valid.');
            }
        }

        $form = [
            'academic_period_id' => $periodRaw,
            'teaching_schedule_id' => $scheduleRaw,
            'subject_id' => $subjectRaw,
            'class_id' => $classRaw,
            'plan_date' => $planDate,
            'title' => $title,
            'topic' => $topic,
            'learning_objectives' => $objectives,
            'learning_materials' => $materials,
            'learning_activities' => $activities,
            'assessment_plan' => $assessment,
            'reflection' => $reflection,
            'status' => $status,
        ];

        $data = [
            'academic_period_id' => $periodId,
            'teaching_schedule_id' => $scheduleId,
            'subject_id' => $subjectId,
            'class_id' => $classId,
            'plan_date' => $planDate,
            'title' => $title,
            'topic' => $topic,
            'learning_objectives' => $objectives,
            'learning_materials' => $materials,
            'learning_activities' => $activities,
            'assessment_plan' => $assessment,
            'reflection' => $reflection,
            'status' => $status,
        ];

        return [$data, $validator->errors(), $form];
    }

    private function notFound(): Response
    {
        return Response::html(
            $this->view->render('errors/error', [
                'title' => '404 — Rencana Tidak Ditemukan',
                'code' => 404,
                'heading' => 'Rencana Pembelajaran Tidak Ditemukan',
                'message' => 'Data rencana pembelajaran tidak tersedia.',
            ]),
            404
        );
    }
}
