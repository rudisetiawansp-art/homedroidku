<?php

declare(strict_types=1);

namespace App\Modules\Teaching;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

final class TeachingMasterController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly TeachingMasterRepository $master,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $ownerId = (int) $this->auth->id();

        return Response::html(
            $this->view->render('teaching/master', [
                'title' => 'Periode, Mapel & Kelas',
                'activeNav' => 'teaching_master',
                'periods' => $this->master->listPeriods($ownerId),
                'subjects' => $this->master->listSubjects($ownerId, false),
                'classes' => $this->master->listClasses($ownerId, false),
            ])
        );
    }

    public function storePeriod(Request $request): Response
    {
        $ownerId = (int) $this->auth->id();
        $label = $request->postTrimmed('label');
        $academicYear = $request->postTrimmed('academic_year');
        $semester = $request->postTrimmed('semester', 'ganjil');
        $startsOn = $request->postTrimmed('starts_on');
        $endsOn = $request->postTrimmed('ends_on');
        $isActive = $request->post('is_active') === '1';

        if ($label === '' || $academicYear === '' || !in_array($semester, ['ganjil', 'genap', 'antara'], true)) {
            $this->session->flash('error', 'Label, tahun pelajaran, dan semester wajib diisi dengan benar.');
            return Response::redirect('/teaching/master');
        }

        if ($startsOn !== '' && $endsOn !== '' && $endsOn < $startsOn) {
            $this->session->flash('error', 'Tanggal selesai periode tidak boleh lebih awal dari tanggal mulai.');
            return Response::redirect('/teaching/master');
        }

        if ($this->master->periodExists($ownerId, $academicYear, $semester)) {
            $this->session->flash('error', "Periode {$academicYear} semester {$semester} sudah ada.");
            return Response::redirect('/teaching/master');
        }

        $id = $this->master->createPeriod($ownerId, [
            'label' => mb_substr($label, 0, 120),
            'academic_year' => mb_substr($academicYear, 0, 30),
            'semester' => $semester,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'is_active' => $isActive ? 1 : 0,
        ]);

        $this->audit->log($ownerId, 'teaching.period_create', 'academic_period', $id, 'success', $request);
        $this->session->flash('success', "Periode akademik \"{$label}\" berhasil ditambahkan.");
        return Response::redirect('/teaching/master');
    }

    /**
     * @param array<string, string> $params
     */
    public function activatePeriod(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        if ($this->master->findPeriodById($ownerId, $id) === null) {
            $this->session->flash('error', 'Periode akademik tidak ditemukan.');
            return Response::redirect('/teaching/master');
        }

        $this->master->setActivePeriod($ownerId, $id);
        $this->audit->log($ownerId, 'teaching.period_activate', 'academic_period', $id, 'success', $request);
        $this->session->flash('success', 'Periode akademik aktif berhasil diubah.');
        return Response::redirect('/teaching/master');
    }

    public function storeSubject(Request $request): Response
    {
        $ownerId = (int) $this->auth->id();
        $name = $request->postTrimmed('name');
        $code = $request->postTrimmed('code');

        if ($name === '' || mb_strlen($name) > 120) {
            $this->session->flash('error', 'Nama mata pelajaran wajib diisi (maks 120 karakter).');
            return Response::redirect('/teaching/master');
        }

        if ($this->master->subjectNameExists($ownerId, $name)) {
            $this->session->flash('error', "Mata pelajaran \"{$name}\" sudah terdaftar.");
            return Response::redirect('/teaching/master');
        }

        $id = $this->master->createSubject($ownerId, $name, mb_substr($code, 0, 30));
        $this->audit->log($ownerId, 'teaching.subject_create', 'subject', $id, 'success', $request);
        $this->session->flash('success', "Mata pelajaran \"{$name}\" berhasil ditambahkan.");
        return Response::redirect('/teaching/master');
    }

    /**
     * @param array<string, string> $params
     */
    public function toggleSubject(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        $row = $this->master->findSubjectById($ownerId, $id);
        if ($row === null) {
            $this->session->flash('error', 'Mata pelajaran tidak ditemukan.');
            return Response::redirect('/teaching/master');
        }

        $next = (int) $row['is_active'] !== 1;
        $this->master->setSubjectActive($ownerId, $id, $next);
        $this->audit->log($ownerId, 'teaching.subject_status', 'subject', $id, 'success', $request, ['is_active' => $next]);
        $this->session->flash('success', 'Status mata pelajaran berhasil diperbarui.');
        return Response::redirect('/teaching/master');
    }

    public function storeClass(Request $request): Response
    {
        $ownerId = (int) $this->auth->id();
        $name = $request->postTrimmed('name');
        $gradeLevel = $request->postTrimmed('grade_level');
        $academicYear = $request->postTrimmed('academic_year');
        $notes = $request->postTrimmed('notes');

        if ($name === '' || mb_strlen($name) > 80) {
            $this->session->flash('error', 'Nama kelas wajib diisi (maks 80 karakter).');
            return Response::redirect('/teaching/master');
        }

        if ($this->master->classExists($ownerId, $name, $academicYear)) {
            $this->session->flash('error', "Kelas \"{$name}\" pada tahun pelajaran tersebut sudah terdaftar.");
            return Response::redirect('/teaching/master');
        }

        $id = $this->master->createClass($ownerId, $name, mb_substr($gradeLevel, 0, 30), mb_substr($academicYear, 0, 30), mb_substr($notes, 0, 300));
        $this->audit->log($ownerId, 'teaching.class_create', 'class', $id, 'success', $request);
        $this->session->flash('success', "Kelas \"{$name}\" berhasil ditambahkan.");
        return Response::redirect('/teaching/master');
    }

    /**
     * @param array<string, string> $params
     */
    public function toggleClass(Request $request, array $params): Response
    {
        $ownerId = (int) $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        $row = $this->master->findClassById($ownerId, $id);
        if ($row === null) {
            $this->session->flash('error', 'Kelas tidak ditemukan.');
            return Response::redirect('/teaching/master');
        }

        $next = (int) $row['is_active'] !== 1;
        $this->master->setClassActive($ownerId, $id, $next);
        $this->audit->log($ownerId, 'teaching.class_status', 'class', $id, 'success', $request, ['is_active' => $next]);
        $this->session->flash('success', 'Status kelas berhasil diperbarui.');
        return Response::redirect('/teaching/master');
    }
}
