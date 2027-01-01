<?php

declare(strict_types=1);

namespace App\Modules\Settings;

use App\Core\Config;
use App\Core\Database;
use App\Core\DateTimeHelper;

final class SettingsRepository
{
    public function __construct(
        private readonly Database $db,
        private readonly Config $config
    ) {
    }

    /**
     * @return array{app_name: string, timezone: string, date_format: string, last_backup_at: ?string}
     */
    public function getAppSettings(): array
    {
        $stmt = $this->db->pdo()->query(
            "SELECT setting_key, setting_value FROM app_settings
             WHERE setting_key IN ('app_name', 'timezone', 'date_format', 'last_backup_at')"
        );
        $map = [];
        if ($stmt !== false) {
            foreach ($stmt->fetchAll() as $row) {
                $map[(string) $row['setting_key']] = (string) $row['setting_value'];
            }
        }

        return [
            'app_name' => $map['app_name'] ?? $this->config->getString('app_name', 'MyWork'),
            'timezone' => $map['timezone'] ?? $this->config->getString('app_timezone', 'Asia/Jakarta'),
            'date_format' => $map['date_format'] ?? 'd/m/Y',
            'last_backup_at' => $map['last_backup_at'] ?? null,
        ];
    }

    /**
     * @param array<string, string> $values
     */
    public function saveMany(array $values, int $updatedBy): void
    {
        $allowedKeys = ['app_name', 'timezone', 'date_format'];
        $now = DateTimeHelper::nowUtc();

        $this->db->transaction(static function (\PDO $pdo) use ($values, $allowedKeys, $updatedBy, $now): void {
            $stmt = $pdo->prepare(
                'INSERT INTO app_settings (setting_key, setting_value, updated_by, updated_at)
                 VALUES (:key, :val, :uid, :now)
                 ON CONFLICT(setting_key) DO UPDATE SET
                   setting_value = excluded.setting_value,
                   updated_by = excluded.updated_by,
                   updated_at = excluded.updated_at'
            );

            foreach ($values as $key => $val) {
                if (!in_array($key, $allowedKeys, true)) {
                    continue;
                }
                $stmt->execute([
                    ':key' => $key,
                    ':val' => $val,
                    ':uid' => $updatedBy,
                    ':now' => $now,
                ]);
            }
        });
    }
}
