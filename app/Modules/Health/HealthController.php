<?php

declare(strict_types=1);

namespace App\Modules\Health;

use App\Core\Database;
use App\Core\DateTimeHelper;
use App\Core\Request;
use App\Core\Response;

final class HealthController
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Minimal health endpoint — never expose config, paths, env vars, or PHP versions.
     */
    public function check(Request $request): Response
    {
        $dbOk = $this->db->healthCheck();
        $status = $dbOk ? 200 : 503;

        return Response::json([
            'status' => $dbOk ? 'ok' : 'degraded',
            'database' => $dbOk ? 'ok' : 'error',
            'time_utc' => DateTimeHelper::nowUtc(),
        ], $status);
    }
}
