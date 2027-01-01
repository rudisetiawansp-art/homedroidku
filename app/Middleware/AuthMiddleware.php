<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class AuthMiddleware
{
    public function __construct(
        private readonly Auth $auth,
        private readonly Session $session
    ) {
    }

    /**
     * @param callable(Request): Response $next
     */
    public function __invoke(Request $request, callable $next): Response
    {
        if (!$this->auth->check()) {
            if ($request->wantsJson()) {
                return Response::json(['error' => 'Autentikasi diperlukan.'], 401);
            }
            if ($this->session->wasTimedOut()) {
                $this->session->flash('warning', 'Sesi Anda telah berakhir karena tidak aktif. Silakan masuk kembali.');
            }
            return Response::redirect('/login');
        }

        return $next($request);
    }
}
