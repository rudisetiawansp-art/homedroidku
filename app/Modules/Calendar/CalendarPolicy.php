<?php

declare(strict_types=1);

namespace App\Modules\Calendar;

final class CalendarPolicy
{
    /**
     * Owner can view private & shared across all modules.
     * Family Member baseline policy: shared non-teaching events only.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $event
     */
    public static function canView(array $user, array $event): bool
    {
        if (($user['role'] ?? '') === 'owner') {
            return true;
        }
        return ($event['visibility'] ?? '') === 'shared'
            && ($event['module'] ?? '') !== 'teaching';
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $event
     */
    public static function canEdit(array $user, array $event): bool
    {
        return self::canView($user, $event);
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
