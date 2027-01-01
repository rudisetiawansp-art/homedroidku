<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class OwnerOnlyMiddleware
{
    public function __construct(
        private readonly Auth $auth,
        private readonly AuditLogger $audit,
        private readonly View $view
    ) {
    }

    /**
     * @param callable(Request): Response $next
     */
    public function __invoke(Request $request, callable $next): Response
    {
        if (!$this->auth->isOwner()) {
            $this->audit->log(
                $this->auth->id(),
                'access.denied',
                'route',
                $request->path(),
                'denied',
                $request,
                ['required_role' => 'owner']
            );

            if ($request->wantsJson()) {
                return Response::json(['error' => 'Akses ditolak. Hanya Owner yang berwenang.'], 403);
            }

            return Response::html(
                $this->view->render('errors/error', [
                    'title' => '403 — Akses Ditolak',
                    'code' => 403,
                    'heading' => 'Akses Ditolak',
                    'message' => 'Halaman ini hanya dapat diakses oleh Owner.',
                ], 'layouts/app'),
                403
            );
        }

        return $next($request);
    }
}
