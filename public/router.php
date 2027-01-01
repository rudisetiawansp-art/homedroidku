<?php

declare(strict_types=1);

// Router script for PHP built-in server:
// php -S 0.0.0.0:$PORT -t public public/router.php

$uriPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$publicDir = __DIR__;

if (is_string($uriPath)) {
    // Allowlisted PWA root static files
    $pwaRootFiles = [
        '/manifest.webmanifest' => 'application/manifest+json; charset=UTF-8',
        '/sw.js' => 'application/javascript; charset=UTF-8',
        '/offline.html' => 'text/html; charset=UTF-8',
    ];
    if (isset($pwaRootFiles[$uriPath])) {
        $target = $publicDir . DIRECTORY_SEPARATOR . ltrim($uriPath, '/');
        if (is_file($target)) {
            header('Content-Type: ' . $pwaRootFiles[$uriPath]);
            header('X-Content-Type-Options: nosniff');
            if ($uriPath === '/sw.js') {
                header('Service-Worker-Allowed: /');
                header('Cache-Control: no-cache');
            }
            readfile($target);
            return true;
        }
    }

    if ($uriPath !== '/' && str_starts_with($uriPath, '/assets/')) {
        $file = realpath($publicDir . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $uriPath), DIRECTORY_SEPARATOR));
        $assetsBase = realpath($publicDir . DIRECTORY_SEPARATOR . 'assets');
        if ($file !== false && $assetsBase !== false && str_starts_with($file, $assetsBase . DIRECTORY_SEPARATOR) && is_file($file)) {
            return false;
        }
    }
}

require __DIR__ . DIRECTORY_SEPARATOR . 'index.php';
