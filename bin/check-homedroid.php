#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Script ini hanya dapat dijalankan melalui CLI.\n");
    exit(1);
}

$root = dirname(__DIR__);
require_once $root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Core\Config;
use App\Core\Database;

$config = new Config($root);
$errors = [];
$warnings = [];

fwrite(STDOUT, "=== MyWork — Homedroid Pre-Deploy Compatibility Check ===\n\n");

// 1. PHP Version
$phpVer = PHP_VERSION;
$phpOk = version_compare($phpVer, '8.2.0', '>=');
fwrite(STDOUT, sprintf("[%s] PHP Version: %s (minimal 8.2.0)\n", $phpOk ? 'OK' : 'FAIL', $phpVer));
if (!$phpOk) {
    $errors[] = 'PHP minimal versi 8.2 diperlukan.';
}

// 2. PDO SQLite driver
$drivers = class_exists('PDO') ? PDO::getAvailableDrivers() : [];
$sqliteOk = in_array('sqlite', $drivers, true);
fwrite(STDOUT, sprintf("[%s] PDO Drivers: %s\n", $sqliteOk ? 'OK' : 'FAIL', implode(', ', $drivers) ?: 'none'));
if (!$sqliteOk) {
    $errors[] = 'Ekstensi pdo_sqlite wajib aktif sebelum menjalankan MyWork.';
}

// 3. Extensions check
foreach (['json', 'mbstring', 'session', 'Phar', 'zlib'] as $ext) {
    $loaded = extension_loaded($ext);
    fwrite(STDOUT, sprintf("[%s] Extension %s\n", $loaded ? 'OK' : 'WARN', $ext));
    if (!$loaded && in_array($ext, ['json', 'mbstring', 'session'], true)) {
        $errors[] = "Ekstensi PHP wajib tidak aktif: {$ext}";
    } elseif (!$loaded) {
        $warnings[] = "Ekstensi {$ext} tidak aktif (dibutuhkan untuk arsip backup .tar.gz).";
    }
}

// 4. Environment safety checks
$appEnv = $config->getString('app_env');
$appDebug = $config->getBool('app_debug');
$port = getenv('PORT') ?: '(belum diset)';
fwrite(STDOUT, sprintf("[INFO] APP_ENV=%s | APP_DEBUG=%s | APP_TIMEZONE=%s | PORT=%s\n", $appEnv, $appDebug ? 'true' : 'false', $config->getString('app_timezone'), $port));
if ($appEnv === 'production' && $appDebug) {
    $warnings[] = 'APP_DEBUG=true pada production tidak disarankan.';
}

// 5. Persistent storage & DB path separation check
$storagePath = $config->storagePath();
$dbPath = $config->getString('db_path');
$realRoot = realpath($root) ?: $root;

if (!is_dir($storagePath)) {
    @mkdir($storagePath, 0750, true);
}
$realStorage = realpath($storagePath);
$storageWritable = $realStorage !== false && is_writable($realStorage);
fwrite(STDOUT, sprintf("[%s] APP_STORAGE_PATH: %s\n", $storageWritable ? 'OK' : 'FAIL', $storagePath));
if (!$storageWritable) {
    $errors[] = "APP_STORAGE_PATH tidak dapat ditulis: {$storagePath}";
} else {
    $probeFile = $realStorage . DIRECTORY_SEPARATOR . '.write_probe_' . bin2hex(random_bytes(4));
    if (@file_put_contents($probeFile, 'ok') === false) {
        $errors[] = "Gagal menulis file uji pada APP_STORAGE_PATH: {$realStorage}";
    } else {
        @unlink($probeFile);
    }

    $rootPrefix = rtrim($realRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (str_starts_with($realStorage . DIRECTORY_SEPARATOR, $rootPrefix)) {
        $warnings[] = 'APP_STORAGE_PATH berada di dalam folder kode/deployment. Pada Homedroid produksi, arahkan ke direktori persisten di LUAR folder checkout agar data tidak hilang saat redeploy.';
    }
}

// 6. SQLite connection & PRAGMA foreign_keys check
if ($sqliteOk && $storageWritable) {
    try {
        $db = new Database($dbPath);
        $fk = (int) $db->pdo()->query('PRAGMA foreign_keys;')->fetchColumn();
        $wal = (string) $db->pdo()->query('PRAGMA journal_mode;')->fetchColumn();
        fwrite(STDOUT, sprintf("[OK] SQLite DB siap (%s | foreign_keys=%d | journal_mode=%s)\n", $dbPath, $fk, $wal));
    } catch (Throwable $e) {
        $errors[] = 'Gagal membuka SQLite DB: ' . $e->getMessage();
        fwrite(STDOUT, "[FAIL] SQLite DB: {$e->getMessage()}\n");
    }
}

fwrite(STDOUT, "\n");
if ($warnings !== []) {
    fwrite(STDOUT, "Peringatan:\n");
    foreach ($warnings as $w) {
        fwrite(STDOUT, "  - {$w}\n");
    }
    fwrite(STDOUT, "\n");
}

if ($errors !== []) {
    fwrite(STDERR, "GAGAL — Perbaiki masalah berikut sebelum deploy:\n");
    foreach ($errors as $err) {
        fwrite(STDERR, "  ! {$err}\n");
    }
    exit(1);
}

fwrite(STDOUT, "SIAP DEPLOY — Semua prasyarat runtime terpenuhi.\n");
exit(0);
