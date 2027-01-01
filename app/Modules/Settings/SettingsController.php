<?php

declare(strict_types=1);

namespace App\Modules\Settings;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\BackupService;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use DateTimeZone;

final class SettingsController
{
    private const ALLOWED_DATE_FORMATS = ['d/m/Y', 'd-m-Y', 'Y-m-d', 'd M Y'];

    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly SettingsRepository $repo,
        private readonly AuditLogger $audit,
        private readonly BackupService $backup
    ) {
    }

    public function index(Request $request): Response
    {
        return Response::html(
            $this->view->render('settings/index', [
                'title' => 'Pengaturan & Audit',
                'activeNav' => 'settings',
                'settings' => $this->repo->getAppSettings(),
                'allowedDateFormats' => self::ALLOWED_DATE_FORMATS,
                'recentAudits' => $this->audit->recent(25),
                'errors' => [],
            ])
        );
    }

    public function update(Request $request): Response
    {
        $actorId = $this->auth->id();
        if ($actorId === null) {
            return Response::redirect('/login');
        }

        $appName = $request->postTrimmed('app_name');
        $timezone = $request->postTrimmed('timezone');
        $dateFormat = $request->postTrimmed('date_format');

        $validator = new Validator();
        $validator
            ->required('app_name', $appName, 'Nama aplikasi')
            ->maxLength('app_name', $appName, 80, 'Nama aplikasi')
            ->required('timezone', $timezone, 'Zona waktu')
            ->inList('date_format', $dateFormat, self::ALLOWED_DATE_FORMATS, 'Format tanggal');

        if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            $validator->addError('timezone', 'Zona waktu tidak valid (contoh: Asia/Jakarta).');
        }

        if ($validator->fails()) {
            $current = $this->repo->getAppSettings();
            return Response::html(
                $this->view->render('settings/index', [
                    'title' => 'Pengaturan & Audit',
                    'activeNav' => 'settings',
                    'settings' => [
                        'app_name' => $appName,
                        'timezone' => $timezone,
                        'date_format' => $dateFormat,
                        'last_backup_at' => $current['last_backup_at'],
                    ],
                    'allowedDateFormats' => self::ALLOWED_DATE_FORMATS,
                    'recentAudits' => $this->audit->recent(25),
                    'errors' => $validator->errors(),
                ]),
                422
            );
        }

        $this->repo->saveMany([
            'app_name' => $appName,
            'timezone' => $timezone,
            'date_format' => $dateFormat,
        ], $actorId);

        $this->audit->log($actorId, 'settings.update', 'app_settings', 'core', 'success', $request, [
            'app_name' => $appName,
            'timezone' => $timezone,
            'date_format' => $dateFormat,
        ]);

        $this->session->flash('success', 'Pengaturan aplikasi berhasil disimpan.');
        return Response::redirect('/settings');
    }

    public function runBackup(Request $request): Response
    {
        $actorId = $this->auth->id();
        if ($actorId === null) {
            return Response::redirect('/login');
        }

        try {
            $result = $this->backup->createBackup(null, $actorId);
            $this->audit->log($actorId, 'backup.create', 'backup', basename($result['backup_dir']), 'success', $request, [
                'uploads_file_count' => $result['uploads_file_count'],
            ]);
            $this->session->flash(
                'success',
                'Backup berhasil dibuat (' . basename($result['backup_dir']) . '). Salin ke media terpisah secara berkala.'
            );
        } catch (\Throwable $e) {
            $this->audit->log($actorId, 'backup.create', 'backup', null, 'failure', $request);
            $this->session->flash('error', 'Backup gagal dijalankan. Periksa izin direktori penyimpanan.');
        }

        return Response::redirect('/settings');
    }
}
