#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Script ini hanya dapat dijalankan melalui CLI.\n");
    exit(1);
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Core\AuditLogger;
use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;
use App\Core\Validator;
use App\Modules\Users\UserRepository;

$root = dirname(__DIR__);
$config = new Config($root);
$db = new Database($config->getString('db_path'));

// Ensure schema exists first
$migrator = new Migrator($db, $config->rootPath('database/migrations'));
$migrator->migrate();

$users = new UserRepository($db);
if ($users->countOwners() > 0) {
    fwrite(STDERR, "Akun Owner sudah ada. Installer ini hanya untuk pembuatan Owner pertama kali.\n");
    exit(1);
}

$opts = getopt('', ['name:', 'username:', 'password:']);
$fullName = is_string($opts['name'] ?? null) ? trim($opts['name']) : '';
$username = is_string($opts['username'] ?? null) ? trim($opts['username']) : '';
$password = is_string($opts['password'] ?? null) ? $opts['password'] : '';

if ($fullName === '') {
    fwrite(STDOUT, "Nama lengkap Owner: ");
    $fullName = trim((string) fgets(STDIN));
}
if ($username === '') {
    fwrite(STDOUT, "Username Owner: ");
    $username = trim((string) fgets(STDIN));
}
if ($password === '') {
    fwrite(STDOUT, "Password Owner (min 8 karakter): ");
    $password = rtrim((string) fgets(STDIN), "\r\n");
}

$validator = new Validator();
$validator
    ->required('full_name', $fullName, 'Nama lengkap')
    ->maxLength('full_name', $fullName, 120, 'Nama lengkap')
    ->required('username', $username, 'Username')
    ->username('username', $username)
    ->required('password', $password, 'Password')
    ->minLength('password', $password, 8, 'Password');

if (!$validator->fails() && $users->findByUsername($username) !== null) {
    $validator->addError('username', 'Username sudah digunakan.');
}

if ($validator->fails()) {
    foreach ($validator->errors() as $err) {
        fwrite(STDERR, "Error: {$err}\n");
    }
    exit(1);
}

$id = $users->create($fullName, $username, $password, 'owner', false);
$audit = new AuditLogger($db);
$audit->log($id, 'owner.bootstrap', 'user', $id, 'success', null, ['username' => $username]);

fwrite(STDOUT, "Owner pertama berhasil dibuat: {$fullName} (@{$username}, ID #{$id}).\n");
