#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Script ini hanya dapat dijalankan melalui CLI.\n");
    exit(1);
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Core\BackupService;

$backupDir = $argv[1] ?? '';
$targetStorageDir = $argv[2] ?? '';

if ($backupDir === '' || $targetStorageDir === '') {
    fwrite(STDERR, "Penggunaan: php bin/restore.php <folder_backup> <folder_target_storage>\n");
    exit(1);
}

$result = BackupService::restoreBackup($backupDir, $targetStorageDir);

fwrite(STDOUT, "Restore dan verifikasi berhasil:\n");
fwrite(STDOUT, "  Database        : {$result['db_path']}\n");
fwrite(STDOUT, "  Integrity check : {$result['integrity_check']}\n");
fwrite(STDOUT, "  FK issues       : {$result['foreign_key_issues']}\n");
fwrite(STDOUT, "  Uploads folder  : {$result['uploads_dir']} ({$result['restored_uploads']} file)\n");
