<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

final class TaskPolicy
{
    /**
     * Owner can view private & shared across all modules.
     * Family Member baseline policy: shared non-teaching tasks only.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $task
     */
    public static function canView(array $user, array $task): bool
    {
        if (($user['role'] ?? '') === 'owner') {
            return true;
        }
        return ($task['visibility'] ?? '') === 'shared'
            && ($task['module'] ?? '') !== 'teaching';
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $task
     */
    public static function canEdit(array $user, array $task): bool
    {
        return self::canView($user, $task);
    }

    /**
     * @param array<string, mixed> $user
     * @return list<string>
     */
    public static function allowedModules(array $user): array
    {
        if (($user['role'] ?? '') === 'owner') {
            return ['general', 'teaching', 'bakery'];
        }
        return ['general', 'bakery'];
    }

    /**
     * @param array<string, mixed> $user
     * @return list<string>
     */
    public static function allowedVisibilities(array $user): array
    {
        if (($user['role'] ?? '') === 'owner') {
            return ['private', 'shared'];
        }
        return ['shared'];
    }
}
