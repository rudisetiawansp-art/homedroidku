<?php

declare(strict_types=1);

namespace App\Core;

final class RateLimiter
{
    public function __construct(
        private readonly Database $db,
        private readonly Config $config
    ) {
    }

    public function isLoginThrottled(string $ip, string $username): bool
    {
        $maxAttempts = $this->config->getInt('login_max_attempts', 5);
        $windowSeconds = $this->config->getInt('login_window_seconds', 900);
        $sinceUtc = DateTimeHelper::utcFromOffsetSeconds(-$windowSeconds);
        $key = $this->attemptKey($ip, $username);

        $stmtKey = $this->db->pdo()->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE attempt_key = :key AND success = 0 AND attempted_at >= :since'
        );
        $stmtKey->execute([':key' => $key, ':since' => $sinceUtc]);
        if ((int) $stmtKey->fetchColumn() >= $maxAttempts) {
            return true;
        }

        // Also guard against credential stuffing across usernames from one IP
        $stmtIp = $this->db->pdo()->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE ip_address = :ip AND success = 0 AND attempted_at >= :since'
        );
        $stmtIp->execute([':ip' => $ip, ':since' => $sinceUtc]);
        return (int) $stmtIp->fetchColumn() >= ($maxAttempts * 3);
    }

    public function recordLoginAttempt(string $ip, string $username, bool $success): void
    {
        $key = $this->attemptKey($ip, $username);
        $now = DateTimeHelper::nowUtc();

        if ($success) {
            $del = $this->db->pdo()->prepare('DELETE FROM login_attempts WHERE attempt_key = :key AND success = 0');
            $del->execute([':key' => $key]);
        }

        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO login_attempts (attempt_key, ip_address, username, success, attempted_at)
             VALUES (:key, :ip, :username, :success, :attempted_at)'
        );
        $stmt->execute([
            ':key' => $key,
            ':ip' => $ip,
            ':username' => strtolower(trim($username)),
            ':success' => $success ? 1 : 0,
            ':attempted_at' => $now,
        ]);

        // Periodic lightweight cleanup of old records (> 7 days)
        $cutoff = DateTimeHelper::utcFromOffsetSeconds(-7 * 86400);
        $cleanup = $this->db->pdo()->prepare('DELETE FROM login_attempts WHERE attempted_at < :cutoff');
        $cleanup->execute([':cutoff' => $cutoff]);
    }

    private function attemptKey(string $ip, string $username): string
    {
        return hash('sha256', trim($ip) . '|' . strtolower(trim($username)));
    }
}
