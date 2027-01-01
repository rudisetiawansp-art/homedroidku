<?php

declare(strict_types=1);

namespace App\Modules\Documents;

final class DocumentPolicy
{
    /**
     * Owner can access all documents.
     * Family Member cannot access private, personal, or teaching documents.
     * Only explicitly shared bakery/shared documents would ever be downloadable by family_member.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $document
     */
    public static function canDownload(array $user, array $document): bool
    {
        if (($user['role'] ?? '') === 'owner') {
            return true;
        }
        return ($document['visibility'] ?? '') === 'shared'
            && in_array((string) ($document['module'] ?? ''), ['bakery', 'shared'], true);
    }

    /**
     * @param array<string, mixed> $user
     */
    public static function canManage(array $user): bool
    {
        return ($user['role'] ?? '') === 'owner';
    }
}
