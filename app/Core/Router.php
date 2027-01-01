<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    /**
     * @var list<array{
     *   method: string,
     *   pattern: string,
     *   regex: string,
     *   handler: callable(Request, array<string, string>): Response,
     *   middlewares: list<callable(Request, callable(Request): Response): Response>
     * }>
     */
    private array $routes = [];

    /**
     * @param callable(Request, array<string, string>): Response $handler
     * @param list<callable(Request, callable(Request): Response): Response> $middlewares
     */
    public function get(string $pattern, callable $handler, array $middlewares = []): void
    {
        $this->add('GET', $pattern, $handler, $middlewares);
    }

    /**
     * @param callable(Request, array<string, string>): Response $handler
     * @param list<callable(Request, callable(Request): Response): Response> $middlewares
     */
    public function post(string $pattern, callable $handler, array $middlewares = []): void
    {
        $this->add('POST', $pattern, $handler, $middlewares);
    }

    /**
     * @param callable(Request, array<string, string>): Response $handler
     * @param list<callable(Request, callable(Request): Response): Response> $middlewares
     */
    public function add(string $method, string $pattern, callable $handler, array $middlewares = []): void
    {
        $normalized = $pattern === '/' ? '/' : rtrim($pattern, '/');
        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([^}]+))?\}/',
            static function (array $m): string {
                $name = $m[1];
                $constraint = $m[2] ?? '[^/]+';
                return '(?P<' . $name . '>' . $constraint . ')';
            },
            $normalized
        );

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normalized,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
            'middlewares' => $middlewares,
        ];
    }

    public function dispatch(Request $request, View $view): Response
    {
        $method = $request->method();
        $path = $request->path();
        $pathMatchedOtherMethod = false;

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }
            if ($route['method'] !== $method) {
                $pathMatchedOtherMethod = true;
                continue;
            }

            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }

            $handler = $route['handler'];
            $pipeline = static fn (Request $req): Response => $handler($req, $params);

            foreach (array_reverse($route['middlewares']) as $middleware) {
                $next = $pipeline;
                $pipeline = static fn (Request $req): Response => $middleware($req, $next);
            }

            return $pipeline($request);
        }

        if ($pathMatchedOtherMethod) {
            if ($request->wantsJson()) {
                return Response::json(['error' => 'Metode tidak diizinkan.'], 405);
            }
            return Response::html(
                $view->render('errors/error', [
                    'title' => '405 — Metode Tidak Diizinkan',
                    'code' => 405,
                    'heading' => 'Metode Tidak Diizinkan',
                    'message' => 'Permintaan tidak dapat diproses dengan metode HTTP ini.',
                ], 'layouts/auth'),
                405
            );
        }

        if ($request->wantsJson()) {
            return Response::json(['error' => 'Halaman tidak ditemukan.'], 404);
        }

        return Response::html(
            $view->render('errors/error', [
                'title' => '404 — Halaman Tidak Ditemukan',
                'code' => 404,
                'heading' => 'Halaman Tidak Ditemukan',
                'message' => 'Alamat yang Anda buka tidak tersedia pada aplikasi MyWork.',
            ], 'layouts/auth'),
            404
        );
    }
}
