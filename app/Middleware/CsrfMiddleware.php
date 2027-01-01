<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class CsrfMiddleware
{
    public function __construct(
        private readonly Csrf $csrf,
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
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $submitted = $request->post('_csrf', $request->header('x-csrf-token'));
            if (!$this->csrf->verify($submitted)) {
                $this->audit->log(
                    $this->auth->id(),
                    'security.csrf_failed',
                    'route',
                    $request->path(),
                    'denied',
                    $request
                );

                if ($request->wantsJson()) {
                    return Response::json(['error' => 'Token keamanan (CSRF) tidak valid atau kedaluwarsa.'], 403);
                }

                $layout = $this->auth->check() ? 'layouts/app' : 'layouts/auth';
                return Response::html(
                    $this->view->render('errors/error', [
                        'title' => '403 — Permintaan Tidak Valid',
                        'code' => 403,
                        'heading' => 'Token Keamanan Tidak Valid',
                        'message' => 'Sesi formulir tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman dan coba lagi.',
                    ], $layout),
                    403
                );
            }
        }

        return $next($request);
    }
}
