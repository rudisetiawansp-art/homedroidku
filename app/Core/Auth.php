<?php

declare(strict_types=1);

namespace App\Core;

final class Auth
{
    /** @var array<string, mixed>|null */
    private ?array $cachedUser = null;
    private bool $resolved = false;

    public function __construct(
        private readonly Database $db,
        private readonly Session $session,
        private readonly Csrf $csrf,
        private readonly RateLimiter $rateLimiter,
        private readonly AuditLogger $audit
    ) {
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function user(): ?array
    {
        if ($this->resolved) {
            return $this->cachedUser;
        }
        $this->resolved = true;

        $userId = $this->session->get('auth_user_id');
        if (!is_int($userId) && !(is_string($userId) && ctype_digit($userId))) {
            return null;
        }

        $stmt = $this->db->pdo()->prepare(
            'SELECT id, full_name, username, role, is_active, must_change_password, last_login_at
             FROM users
             WHERE id = :id AND is_active = 1
             LIMIT 1'
        );
        $stmt->execute([':id' => (int) $userId]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            $this->session->remove('auth_user_id');
            return null;
        }

        $this->cachedUser = $row;
        return $row;
    }

    public function id(): ?int
    {
        $user = $this->user();
        return $user !== null ? (int) $user['id'] : null;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function isOwner(): bool
    {
        $user = $this->user();
        return $user !== null && ($user['role'] ?? '') === 'owner';
    }

    /**
     * @return array{ok: bool, throttled?: bool, message: string}
     */
    public function attempt(string $username, string $password, Request $request): array
    {
        $cleanUsername = trim($username);
        $ip = $request->ip();

        if ($this->rateLimiter->isLoginThrottled($ip, $cleanUsername)) {
            $this->audit->log(
                null,
                'auth.login_throttled',
                'user',
                $cleanUsername,
                'denied',
                $request,
                ['username' => $cleanUsername]
            );
            return [
                'ok' => false,
                'throttled' => true,
                'message' => 'Terlalu banyak percobaan login gagal. Silakan tunggu beberapa menit lalu coba lagi.',
            ];
        }

        $stmt = $this->db->pdo()->prepare(
            'SELECT id, full_name, username, password_hash, role, is_active, must_change_password
             FROM users
             WHERE username = :username
             LIMIT 1'
        );
        $stmt->execute([':username' => $cleanUsername]);
        $user = $stmt->fetch();

        if (!is_array($user) || (int) $user['is_active'] !== 1 || !self::verifyPassword($password, (string) $user['password_hash'])) {
            $this->rateLimiter->recordLoginAttempt($ip, $cleanUsername, false);
            $this->audit->log(
                is_array($user) ? (int) $user['id'] : null,
                'auth.login',
                'user',
                is_array($user) ? (int) $user['id'] : $cleanUsername,
                'failure',
                $request,
                ['username' => $cleanUsername]
            );
            return [
                'ok' => false,
                'message' => 'Username atau password salah, atau akun tidak aktif.',
            ];
        }

        // Rehash if PHP algorithm parameters improved
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $rehash = $this->db->pdo()->prepare('UPDATE users SET password_hash = :hash, updated_at = :now WHERE id = :id');
            $rehash->execute([
                ':hash' => self::hashPassword($password),
                ':now' => DateTimeHelper::nowUtc(),
                ':id' => (int) $user['id'],
            ]);
        }

        $this->rateLimiter->recordLoginAttempt($ip, $cleanUsername, true);

        // Regenerate session ID and rotate CSRF token after login
        $this->session->regenerate();
        $this->session->set('auth_user_id', (int) $user['id']);
        $this->csrf->rotate();

        $now = DateTimeHelper::nowUtc();
        $update = $this->db->pdo()->prepare('UPDATE users SET last_login_at = :now, updated_at = :now WHERE id = :id');
        $update->execute([':now' => $now, ':id' => (int) $user['id']]);

        $this->cachedUser = [
            'id' => (int) $user['id'],
            'full_name' => $user['full_name'],
            'username' => $user['username'],
            'role' => $user['role'],
            'is_active' => (int) $user['is_active'],
            'must_change_password' => (int) $user['must_change_password'],
            'last_login_at' => $now,
        ];
        $this->resolved = true;

        $this->audit->log(
            (int) $user['id'],
            'auth.login',
            'user',
            (int) $user['id'],
            'success',
            $request,
            ['role' => $user['role']]
        );

        return ['ok' => true, 'message' => 'Berhasil masuk.'];
    }

    public function logout(Request $request): void
    {
        $userId = $this->id();
        if ($userId !== null) {
            $this->audit->log($userId, 'auth.logout', 'user', $userId, 'success', $request);
        }
        $this->cachedUser = null;
        $this->resolved = false;
        $this->session->destroy();
    }
}
