#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Script ini hanya dapat dijalankan melalui CLI.\n");
    exit(1);
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Core\AuditLogger;
use App\Core\BackupService;
use App\Core\Config;
use App\Core\Database;

$root = dirname(__DIR__);
$config = new Config($root);
$db = new Database($config->getString('db_path'));
$service = new BackupService($db, $config);

$targetDir = $argv[1] ?? null;
$result = $service->createBackup(is_string($targetDir) ? $targetDir : null, null);

$audit = new AuditLogger($db);
$audit->log(null, 'backup.create_cli', 'backup', basename($result['backup_dir']), 'success', null, [
    'uploads_file_count' => $result['uploads_file_count'],
]);

fwrite(STDOUT, "Backup berhasil dibuat:\n");
fwrite(STDOUT, "  Direktori : {$result['backup_dir']}\n");
fwrite(STDOUT, "  Database  : {$result['db_file']} (SHA-256: {$result['db_sha256']})\n");
if ($result['uploads_archive'] !== null) {
    fwrite(STDOUT, "  Uploads   : {$result['uploads_archive']} ({$result['uploads_file_count']} file, SHA-256: {$result['uploads_sha256']})\n");
} else {
    fwrite(STDOUT, "  Uploads   : 0 file\n");
}
fwrite(STDOUT, "  Waktu UTC : {$result['created_at_utc']}\n");
