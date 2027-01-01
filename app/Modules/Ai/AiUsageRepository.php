<?php

declare(strict_types=1);

namespace App\Modules\Ai;

use App\Core\Database;
use App\Core\DateTimeHelper;
use PDO;

final class AiUsageRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    public function countUserCallsSince(int $userId, string $sinceUtc): int
    {
        $stmt = $this->db->pdo()->prepare(
            "SELECT COUNT(*) FROM ai_usage_logs
             WHERE user_id = :uid AND created_at >= :since AND status IN ('success', 'error')"
        );
        $stmt->execute([':uid' => $userId, ':since' => $sinceUtc]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Record AI usage metadata only — NEVER store raw prompts, responses, or API keys.
     */
    public function record(
        int $userId,
        string $workspace,
        string $featureKey,
        string $providerKey,
        ?string $modelKey,
        string $status,
        int $inputChars,
        int $outputChars,
        ?int $durationMs,
        ?string $errorCode = null
    ): int {
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO ai_usage_logs
               (user_id, workspace, feature_key, provider_key, model_key, status, input_chars, output_chars, duration_ms, error_code, created_at)
             VALUES
               (:user_id, :workspace, :feature_key, :provider_key, :model_key, :status, :input_chars, :output_chars, :duration_ms, :error_code, :created_at)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':workspace' => $workspace,
            ':feature_key' => $featureKey,
            ':provider_key' => $providerKey,
            ':model_key' => $modelKey,
            ':status' => $status,
            ':input_chars' => max(0, $inputChars),
            ':output_chars' => max(0, $outputChars),
            ':duration_ms' => $durationMs !== null ? max(0, $durationMs) : null,
            ':error_code' => $errorCode,
            ':created_at' => DateTimeHelper::nowUtc(),
        ]);
        return (int) $this->db->pdo()->lastInsertId();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listRecentForUser(int $userId, bool $isOwner, int $limit = 15): array
    {
        if ($isOwner) {
            $stmt = $this->db->pdo()->prepare(
                'SELECT a.*, u.username
                 FROM ai_usage_logs a
                 JOIN users u ON u.id = a.user_id
                 ORDER BY a.id DESC
                 LIMIT :limit'
            );
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        } else {
            $stmt = $this->db->pdo()->prepare(
                "SELECT a.*, u.username
                 FROM ai_usage_logs a
                 JOIN users u ON u.id = a.user_id
                 WHERE a.user_id = :uid AND a.workspace = 'bakery'
                 ORDER BY a.id DESC
                 LIMIT :limit"
            );
            $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
