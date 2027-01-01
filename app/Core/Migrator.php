<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

final class Migrator
{
    public function __construct(
        private readonly Database $db,
        private readonly string $migrationsDir
    ) {
    }

    /**
     * Run all pending SQL migrations in filename order.
     *
     * @return list<string> List of newly applied migration versions
     */
    public function migrate(): array
    {
        if (!is_dir($this->migrationsDir)) {
            throw new RuntimeException("Direktori migrasi tidak ditemukan: {$this->migrationsDir}");
        }

        $pdo = $this->db->pdo();
        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version TEXT PRIMARY KEY,
                applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            );'
        );

        $applied = $this->getAppliedVersions($pdo);
        $files = glob(rtrim($this->migrationsDir, "/\\") . DIRECTORY_SEPARATOR . '*.sql');
        if ($files === false) {
            return [];
        }
        sort($files, SORT_STRING);

        $newlyApplied = [];
        foreach ($files as $file) {
            $version = basename($file, '.sql');
            if (isset($applied[$version])) {
                continue;
            }

            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException("Gagal membaca file migrasi: {$file}");
            }

            $this->db->transaction(static function (PDO $tx) use ($sql, $version): void {
                $tx->exec($sql);
                $stmt = $tx->prepare('INSERT OR IGNORE INTO schema_migrations (version, applied_at) VALUES (:version, :applied_at)');
                $stmt->execute([
                    ':version' => $version,
                    ':applied_at' => DateTimeHelper::nowUtc(),
                ]);
            });

            $newlyApplied[] = $version;
        }

        return $newlyApplied;
    }

    /**
     * @return array<string, string> version => applied_at
     */
    public function getAppliedVersions(?PDO $pdo = null): array
    {
        $pdo ??= $this->db->pdo();
        $check = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='schema_migrations'");
        if ($check === false || $check->fetchColumn() === false) {
            return [];
        }

        $stmt = $pdo->query('SELECT version, applied_at FROM schema_migrations ORDER BY version ASC');
        if ($stmt === false) {
            return [];
        }

        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[(string) $row['version']] = (string) $row['applied_at'];
        }
        return $result;
    }
}
