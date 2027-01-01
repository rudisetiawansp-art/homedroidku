<?php

declare(strict_types=1);

namespace App\Modules\Teaching;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\DateTimeHelper;
use App\Core\FileStorage;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Modules\Documents\DocumentRepository;
use App\Modules\Settings\SettingsRepository;
use DateTimeImmutable;

final class TeachingOverviewController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly TeachingMasterRepository $master,
        private readonly TeachingScheduleRepository $schedules,
        private readonly LessonPlanRepository $plans,
        private readonly TeachingJournalRepository $journals,
        private readonly DocumentRepository $documents,
        private readonly FileStorage $storage,
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $ownerId = (int) $this->auth->id();
        $tz = DateTimeHelper::safeTimezone($this->settings->getAppSettings()['timezone']);
        $todayWeekday = (int) (new DateTimeImmutable('now', $tz))->format('N');

        $activePeriod = $this->master->findActivePeriod($ownerId);
        $activePeriodId = $activePeriod !== null ? (int) $activePeriod['id'] : null;

        return Response::html(
            $this->view->render('teaching/index', [
                'title' => 'Teaching Workspace',
                'activeNav' => 'teaching',
                'activePeriod' => $activePeriod,
                'todayWeekday' => $todayWeekday,
                'todayLabel' => TeachingScheduleRepository::WEEKDAYS[$todayWeekday] ?? 'Hari Ini',
                'todaySchedules' => $this->schedules->listByWeekday($ownerId, $todayWeekday, $activePeriodId),
                'planCounts' => $this->plans->statusCounts($ownerId),
                'journalCount' => $this->journals->countAll($ownerId),
                'subjectCount' => count($this->master->listSubjects($ownerId, true)),
                'classCount' => count($this->master->listClasses($ownerId, true)),
                'teachingDocCount' => count($this->documents->listAll('teaching')),
                'recentPlans' => $this->plans->listRecent($ownerId, 5),
                'recentJournals' => $this->journals->listRecent($ownerId, 5),
            ])
        );
    }

    public function archive(Request $request): Response
    {
        $ownerId = (int) $this->auth->id();
        $search = $request->query('q');

        $teachingDocs = $this->documents->listAll('teaching', $search);
        $templatePlans = $this->plans->list($ownerId, '', '', '', '', $search);

        return Response::html(
            $this->view->render('teaching/archive', [
                'title' => 'Arsip & Template Teaching',
                'activeNav' => 'teaching_archive',
                'documents' => $teachingDocs,
                'plans' => $templatePlans,
                'searchQuery' => $search,
            ])
        );
    }

    public function uploadArchiveDocument(Request $request): Response
    {
        $ownerId = (int) $this->auth->id();
        $description = $request->postTrimmed('description');
        $file = $request->file('document_file');

        if ($file === null) {
            $this->session->flash('error', 'Silakan pilih file perangkat ajar untuk diunggah.');
            return Response::redirect('/teaching/archive');
        }

        $stored = $this->storage->storeUploadedFile($file);
        if (!$stored['ok']) {
            $this->audit->log($ownerId, 'document.upload', 'document', null, 'failure', $request, [
                'module' => 'teaching',
                'reason' => $stored['error'] ?? 'invalid',
            ]);
            $this->session->flash('error', (string) ($stored['error'] ?? 'File tidak valid.'));
            return Response::redirect('/teaching/archive');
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
            'description' => mb_substr($description, 0, 1000),
        ]);

        $this->audit->log($ownerId, 'document.upload', 'document', $docId, 'success', $request, [
            'module' => 'teaching',
            'visibility' => 'private',
        ]);

        $this->session->flash('success', 'Dokumen perangkat ajar berhasil diunggah ke arsip privat.');
        return Response::redirect('/teaching/archive');
    }
}
