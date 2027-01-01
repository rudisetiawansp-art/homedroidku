<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class View
{
    /** @var array<string, mixed> */
    private array $shared = [];

    public function __construct(private readonly string $viewsPath)
    {
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $vars = array_merge($this->shared, $data);
        $content = $this->renderFile($template, $vars);

        if ($layout === null) {
            return $content;
        }

        $vars['content'] = $content;
        return $this->renderFile($layout, $vars);
    }

    public static function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function renderFile(string $template, array $vars): string
    {
        $safeTemplate = str_replace(['..', '\\'], ['', '/'], ltrim($template, '/'));
        $file = rtrim($this->viewsPath, "/\\") . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $safeTemplate) . '.php';

        if (!is_file($file)) {
            throw new RuntimeException("Template tidak ditemukan: {$safeTemplate}");
        }

        $e = static fn (mixed $v): string => self::e($v);
        extract($vars, EXTR_SKIP);

        ob_start();
        try {
            require $file;
            $output = ob_get_clean();
            return $output === false ? '' : $output;
        } catch (\Throwable $ex) {
            ob_end_clean();
            throw $ex;
        }
    }
}
