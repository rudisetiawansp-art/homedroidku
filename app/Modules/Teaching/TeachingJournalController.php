<?php

declare(strict_types=1);

namespace App\Modules\Teaching;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\DateTimeHelper;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Modules\Settings\SettingsRepository;
use DateTimeImmutable;

final class TeachingJournalController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly TeachingJournalRepository $journals,
        private readonly LessonPlanRepository $plans,
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $ownerId = (int) $this->auth->id();
        $planParam = $request->query('lesson_plan_id');
        $planId = ($planParam !== '' && ctype_digit($planParam)) ? (int) $planParam : null;
        $search = $request->query('q');

        return Response::html(
            $this->view->render('teaching/journals/index', [
                'title' => 'Jurnal Pelaksanaan',
                'activeNav' => 'teaching_journals',
                'journals' => $this->journals->list($ownerId, $planId, $search),
                'plans' => $this->plans->list($ownerId),
                'planFilter' => $planParam,
                'searchQuery' => $search,
            ])
        );
    }

    public function createForm(Request $request): Response
    {
        $ownerId = (int) $this->auth->id();
        $tz = DateTimeHelper::safeTimezone($this->settings->getAppSettings()['timezone']);
        $todayDate = (new DateTimeImmutable('now', $tz))->format('Y-m-d');

        $journal = [
            'lesson_plan_id' => '',
            'teaching_date' => $todayDate,
            'actual_topic' => '',
            'implementation_notes' => '',
            'learning_outcomes' => '',
            'reflection' => '',
            'mark_plan_used' => '1',
        ];

        $planParam = $request->query('lesson_plan_id');
        if ($planParam !== '' && ctype_digit($planParam)) {
            $plan = $this->plans->findById($ownerId, (int) $planParam);
            if ($plan !== null) {
                $journal['lesson_plan_id'] = (string) $plan['id'];
                $journal['actual_topic'] = (string) ($plan['topic'] ?: $plan['title']);
            }
        }

        return Response::html(
            $this->view->render('teaching/journals/form', [
                'title' => 'Catat Jurnal Mengajar',
                'activeNav' => 'teaching_journals',
                'mode' => 'create',
                'action' => '/teaching/journals/create',
                'journal' => $journal,
                'plans' => $this->plans->list($ownerId),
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
                $this->view->render('teaching/journals/form', [
                    'title' => 'Catat Jurnal Mengajar',
                    'activeNav' => 'teaching_journals',
                    'mode' => 'create',
                    'action' => '/teaching/journals/create',
                    'journal' => $form,
                    'plans' => $this->plans->list($ownerId),
                    'errors' => $errors,
                ]),
                422
            );
        }

        $id = $this->journals->create($ownerId, $data);
        if (!empty($data['lesson_plan_id']) && $request->post('mark_plan_used') === '1') {
            $this->plans->markUsed($ownerId, (int) $data['lesson_plan_id']);
        }

        $this->audit->log($ownerId, 'teaching.journal_create', 'teaching_journal', $id, 'success', $request, [
            'lesson_plan_id' => $data['lesson_plan_id'],
        ]);

        $this->session->flash('success', 'Jurnal pelaksanaan pembelajaran berhasil dicatat.');
        return Response::redirect('/teaching/journals');
    }

    /**
     * @param array<string, string> $params
     */
    public function editForm(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        $journal = $this->journals->findById($ownerId, $id);
        if ($journal === null) {
            return $this->notFound();
        }

        return Response::html(
            $this->view->render('teaching/journals/form', [
                'title' => 'Edit Jurnal Mengajar',
                'activeNav' => 'teaching_journals',
                'mode' => 'edit',
                'action' => '/teaching/journals/' . $id . '/edit',
                'journal' => $journal,
                'plans' => $this->plans->list($ownerId),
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
        if ($this->journals->findById($ownerId, $id) === null) {
            return $this->notFound();
        }

        [$data, $errors, $form] = $this->validateInput($request, $ownerId);
        if ($errors !== []) {
            $form['id'] = $id;
            return Response::html(
                $this->view->render('teaching/journals/form', [
                    'title' => 'Edit Jurnal Mengajar',
                    'activeNav' => 'teaching_journals',
                    'mode' => 'edit',
                    'action' => '/teaching/journals/' . $id . '/edit',
                    'journal' => $form,
                    'plans' => $this->plans->list($ownerId),
                    'errors' => $errors,
                ]),
                422
            );
        }

        $this->journals->update($ownerId, $id, $data);
        $this->audit->log($ownerId, 'teaching.journal_update', 'teaching_journal', $id, 'success', $request);
        $this->session->flash('success', 'Jurnal pelaksanaan berhasil diperbarui.');
        return Response::redirect('/teaching/journals');
    }

    /**
     * @param array<string, string> $params
     */
    public function delete(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        if ($this->journals->findById($ownerId, $id) === null) {
            $this->session->flash('error', 'Jurnal tidak ditemukan.');
            return Response::redirect('/teaching/journals');
        }

        $this->journals->delete($ownerId, $id);
        $this->audit->log($ownerId, 'teaching.journal_delete', 'teaching_journal', $id, 'success', $request);
        $this->session->flash('success', 'Jurnal pelaksanaan berhasil dihapus.');
        return Response::redirect('/teaching/journals');
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, string>}
     */
    private function validateInput(Request $request, int $ownerId): array
    {
        $planRaw = $request->postTrimmed('lesson_plan_id');
        $date = $request->postTrimmed('teaching_date');
        $topic = $request->postTrimmed('actual_topic');
        $impl = $request->postTrimmed('implementation_notes');
        $outcomes = $request->postTrimmed('learning_outcomes');
        $reflection = $request->postTrimmed('reflection');

        $validator = new Validator();
        $validator
            ->required('teaching_date', $date, 'Tanggal pelaksanaan')
            ->required('actual_topic', $topic, 'Topik / materi aktual')
            ->maxLength('actual_topic', $topic, 250, 'Topik / materi aktual')
            ->maxLength('implementation_notes', $impl, 5000, 'Catatan pelaksanaan')
            ->maxLength('learning_outcomes', $outcomes, 4000, 'Hasil pembelajaran')
            ->maxLength('reflection', $reflection, 4000, 'Refleksi');

        if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $validator->addError('teaching_date', 'Format tanggal harus YYYY-MM-DD.');
        }

        $planId = null;
        if ($planRaw !== '') {
            if (ctype_digit($planRaw) && $this->plans->findById($ownerId, (int) $planRaw) !== null) {
                $planId = (int) $planRaw;
            } else {
                $validator->addError('lesson_plan_id', 'Rencana pembelajaran tidak ditemukan.');
            }
        }

        $form = [
            'lesson_plan_id' => $planRaw,
            'teaching_date' => $date,
            'actual_topic' => $topic,
            'implementation_notes' => $impl,
            'learning_outcomes' => $outcomes,
            'reflection' => $reflection,
            'mark_plan_used' => $request->post('mark_plan_used'),
        ];

        $data = [
            'lesson_plan_id' => $planId,
            'teaching_date' => $date,
            'actual_topic' => $topic,
            'implementation_notes' => $impl,
            'learning_outcomes' => $outcomes,
            'reflection' => $reflection,
        ];

        return [$data, $validator->errors(), $form];
    }

    private function notFound(): Response
    {
        return Response::html(
            $this->view->render('errors/error', [
                'title' => '404 — Jurnal Tidak Ditemukan',
                'code' => 404,
                'heading' => 'Jurnal Tidak Ditemukan',
                'message' => 'Data jurnal pelaksanaan tidak tersedia.',
            ]),
            404
        );
    }
}
