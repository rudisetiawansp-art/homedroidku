<?php

declare(strict_types=1);

namespace App\Core;

final class AuditLogger
{
    private const FORBIDDEN_KEY_PATTERN = '/(password|passwd|secret|token|api_key|apikey|authorization|cookie|private_key)/i';

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public function log(
        ?int $actorUserId,
        string $action,
        ?string $entityType = null,
        string|int|null $entityId = null,
        string $result = 'success',
        ?Request $request = null,
        array $metadata = []
    ): void {
        if (!in_array($result, ['success', 'failure', 'denied'], true)) {
            $result = 'success';
        }

        $safeMeta = $this->sanitizeMetadata($metadata);
        $metaJson = $safeMeta === [] ? null : json_encode($safeMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, result, ip_address, user_agent, metadata_json, created_at)
             VALUES (:actor_user_id, :action, :entity_type, :entity_id, :result, :ip_address, :user_agent, :metadata_json, :created_at)'
        );
        $stmt->execute([
            ':actor_user_id' => $actorUserId,
            ':action' => $action,
            ':entity_type' => $entityType,
            ':entity_id' => $entityId !== null ? (string) $entityId : null,
            ':result' => $result,
            ':ip_address' => $request?->ip(),
            ':user_agent' => $request?->userAgent(),
            ':metadata_json' => $metaJson,
            ':created_at' => DateTimeHelper::nowUtc(),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(int $limit = 30): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT a.*, u.username AS actor_username, u.full_name AS actor_name
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.actor_user_id
             ORDER BY a.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':limit', max(1, min(200, $limit)), \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    private function sanitizeMetadata(array $metadata): array
    {
        $clean = [];
        foreach ($metadata as $key => $value) {
            $keyStr = (string) $key;
            if (preg_match(self::FORBIDDEN_KEY_PATTERN, $keyStr) === 1) {
                $clean[$keyStr] = '[REDACTED]';
                continue;
            }
            if (is_array($value)) {
                $clean[$keyStr] = $this->sanitizeMetadata($value);
            } elseif (is_scalar($value) || $value === null) {
                $clean[$keyStr] = is_string($value) ? mb_substr($value, 0, 500) : $value;
            }
        }
        return $clean;
    }
}
