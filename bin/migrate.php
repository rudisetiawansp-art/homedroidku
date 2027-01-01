#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Script ini hanya dapat dijalankan melalui CLI.\n");
    exit(1);
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;

$root = dirname(__DIR__);
$config = new Config($root);
$db = new Database($config->getString('db_path'));
$migrator = new Migrator($db, $config->rootPath('database/migrations'));

$applied = $migrator->migrate();

if ($applied === []) {
    fwrite(STDOUT, "Database sudah mutakhir (" . $config->getString('db_path') . "). Tidak ada migrasi baru.\n");
} else {
    fwrite(STDOUT, "Migrasi berhasil dijalankan pada " . $config->getString('db_path') . ":\n");
    foreach ($applied as $version) {
        fwrite(STDOUT, "  + {$version}\n");
    }
}
