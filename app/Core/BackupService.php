<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use Phar;
use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class BackupService
{
    public function __construct(
        private readonly Database $db,
        private readonly Config $config
    ) {
    }

    /**
     * Create a consistent SQLite backup (via VACUUM INTO) and archive uploads separately.
     *
     * @return array{
     *   backup_dir: string,
     *   db_file: string,
     *   db_sha256: string,
     *   uploads_archive: ?string,
     *   uploads_sha256: ?string,
     *   uploads_file_count: int,
     *   created_at_utc: string
     * }
     */
    public function createBackup(?string $targetBaseDir = null, ?int $actorUserId = null): array
    {
        if ($this->db->path() === ':memory:') {
            throw new RuntimeException('Backup tidak dapat dijalankan pada database in-memory.');
        }

        $baseDir = $targetBaseDir !== null && trim($targetBaseDir) !== ''
            ? rtrim($targetBaseDir, "/\\")
            : $this->config->storagePath('backups');

        if (!is_dir($baseDir) && !mkdir($baseDir, 0750, true) && !is_dir($baseDir)) {
            throw new RuntimeException("Gagal membuat direktori backup: {$baseDir}");
        }

        $timestamp = gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3));
        $backupDir = $baseDir . DIRECTORY_SEPARATOR . 'mywork_backup_' . $timestamp;
        if (!mkdir($backupDir, 0750, true) && !is_dir($backupDir)) {
            throw new RuntimeException("Gagal membuat folder backup: {$backupDir}");
        }

        // 1. Consistent SQLite snapshot using VACUUM INTO (safe with WAL active)
        $dbDest = $backupDir . DIRECTORY_SEPARATOR . 'mywork.sqlite';
        $quotedDest = $this->db->pdo()->quote($dbDest);
        $this->db->pdo()->exec("VACUUM INTO {$quotedDest}");

        if (!is_file($dbDest)) {
            throw new RuntimeException('File backup SQLite gagal dibuat.');
        }
        $dbSha = hash_file('sha256', $dbDest) ?: '';

        // 2. Archive uploads directory separately
        $uploadsDir = $this->config->storagePath('uploads');
        $uploadsFiles = $this->listFiles($uploadsDir);
        $uploadsArchive = null;
        $uploadsSha = null;

        if ($uploadsFiles !== []) {
            $tarPath = $backupDir . DIRECTORY_SEPARATOR . 'uploads.tar';
            $gzPath = $tarPath . '.gz';
            $phar = new PharData($tarPath);
            $phar->buildFromDirectory($uploadsDir);
            $phar->compress(Phar::GZ);
            unset($phar);
            Phar::unlinkArchive($tarPath);

            if (!is_file($gzPath)) {
                throw new RuntimeException('Arsip backup uploads gagal dibuat.');
            }
            $uploadsArchive = $gzPath;
            $uploadsSha = hash_file('sha256', $gzPath) ?: '';
        }

        $createdAtUtc = DateTimeHelper::nowUtc();

        $manifest = [
            'version' => '1.0',
            'created_at_utc' => $createdAtUtc,
            'database' => [
                'file' => 'mywork.sqlite',
                'size_bytes' => filesize($dbDest) ?: 0,
                'sha256' => $dbSha,
            ],
            'uploads' => [
                'archive' => $uploadsArchive !== null ? basename($uploadsArchive) : null,
                'file_count' => count($uploadsFiles),
                'sha256' => $uploadsSha,
            ],
        ];

        file_put_contents(
            $backupDir . DIRECTORY_SEPARATOR . 'manifest.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );

        // Record last_backup_at in app_settings
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO app_settings (setting_key, setting_value, updated_by, updated_at)
             VALUES (:key, :val, :uid, :now)
             ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_by = excluded.updated_by, updated_at = excluded.updated_at'
        );
        $stmt->execute([
            ':key' => 'last_backup_at',
            ':val' => $createdAtUtc,
            ':uid' => $actorUserId,
            ':now' => $createdAtUtc,
        ]);

        return [
            'backup_dir' => $backupDir,
            'db_file' => $dbDest,
            'db_sha256' => $dbSha,
            'uploads_archive' => $uploadsArchive,
            'uploads_sha256' => $uploadsSha,
            'uploads_file_count' => count($uploadsFiles),
            'created_at_utc' => $createdAtUtc,
        ];
    }

    /**
     * Restore a backup directory into a target storage directory and verify DB integrity.
     *
     * @return array{
     *   ok: bool,
     *   db_path: string,
     *   uploads_dir: string,
     *   integrity_check: string,
     *   foreign_key_issues: int,
     *   restored_uploads: int
     * }
     */
    public static function restoreBackup(string $backupDir, string $targetStorageDir): array
    {
        $backupDir = rtrim($backupDir, "/\\");
        $manifestPath = $backupDir . DIRECTORY_SEPARATOR . 'manifest.json';
        if (!is_file($manifestPath)) {
            throw new RuntimeException("manifest.json tidak ditemukan di: {$backupDir}");
        }

        $raw = file_get_contents($manifestPath);
        $manifest = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($manifest) || !isset($manifest['database']['file'])) {
            throw new RuntimeException('Format manifest.json tidak valid.');
        }

        $srcDb = $backupDir . DIRECTORY_SEPARATOR . basename((string) $manifest['database']['file']);
        if (!is_file($srcDb)) {
            throw new RuntimeException('File database backup tidak ditemukan.');
        }

        $expectedDbSha = (string) ($manifest['database']['sha256'] ?? '');
        $actualDbSha = hash_file('sha256', $srcDb) ?: '';
        if ($expectedDbSha !== '' && !hash_equals($expectedDbSha, $actualDbSha)) {
            throw new RuntimeException('Checksum SHA-256 database backup tidak cocok (kemungkinan file rusak).');
        }

        $targetStorageDir = rtrim($targetStorageDir, "/\\");
        if (!is_dir($targetStorageDir) && !mkdir($targetStorageDir, 0750, true) && !is_dir($targetStorageDir)) {
            throw new RuntimeException("Gagal membuat direktori target restore: {$targetStorageDir}");
        }

        $destDb = $targetStorageDir . DIRECTORY_SEPARATOR . 'mywork.sqlite';
        // Remove stale WAL/SHM files if overwriting an existing DB location
        @unlink($destDb . '-wal');
        @unlink($destDb . '-shm');
        if (!copy($srcDb, $destDb)) {
            throw new RuntimeException('Gagal menyalin database ke lokasi restore.');
        }

        // Verify restored SQLite database integrity & foreign keys
        $pdo = new PDO('sqlite:' . $destDb, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON;');
        $integrity = (string) $pdo->query('PRAGMA integrity_check;')->fetchColumn();
        $fkRows = $pdo->query('PRAGMA foreign_key_check;')->fetchAll();
        $pdo = null;

        if (strtolower($integrity) !== 'ok' || $fkRows !== []) {
            throw new RuntimeException("Verifikasi database restore gagal: integrity={$integrity}, fk_issues=" . count($fkRows));
        }

        // Restore uploads archive if present
        $destUploads = $targetStorageDir . DIRECTORY_SEPARATOR . 'uploads';
        if (!is_dir($destUploads)) {
            mkdir($destUploads, 0750, true);
        }

        $restoredUploads = 0;
        $archiveName = $manifest['uploads']['archive'] ?? null;
        if (is_string($archiveName) && $archiveName !== '') {
            $srcArchive = $backupDir . DIRECTORY_SEPARATOR . basename($archiveName);
            if (!is_file($srcArchive)) {
                throw new RuntimeException("Arsip uploads tidak ditemukan: {$srcArchive}");
            }
            $expectedUpSha = (string) ($manifest['uploads']['sha256'] ?? '');
            $actualUpSha = hash_file('sha256', $srcArchive) ?: '';
            if ($expectedUpSha !== '' && !hash_equals($expectedUpSha, $actualUpSha)) {
                throw new RuntimeException('Checksum SHA-256 arsip uploads tidak cocok.');
            }

            $phar = new PharData($srcArchive);
            $phar->extractTo($destUploads, null, true);
            unset($phar);
            $restoredUploads = count(self::listFilesStatic($destUploads));
        }

        return [
            'ok' => true,
            'db_path' => $destDb,
            'uploads_dir' => $destUploads,
            'integrity_check' => $integrity,
            'foreign_key_issues' => count($fkRows),
            'restored_uploads' => $restoredUploads,
        ];
    }

    /**
     * @return list<string>
     */
    private function listFiles(string $dir): array
    {
        return self::listFilesStatic($dir);
    }

    /**
     * @return list<string>
     */
    private static function listFilesStatic(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $files = [];
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($it as $fileInfo) {
            if ($fileInfo->isFile()) {
                $files[] = $fileInfo->getPathname();
            }
        }
        return $files;
    }
}
