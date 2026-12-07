<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    private static string $basePath = '';

    public static function setBasePath(string $base): void
    {
        self::$basePath = $base;
    }

    public static function url(string $path = '/'): string
    {
        return self::$basePath . '/' . ltrim($path, '/');
    }

    /** Renders a view inside the shell layout. */
    public static function render(string $template, array $data = [], string $layout = 'layout/app'): void
    {
        $content = self::capture($template, $data);
        $data['content'] = $content;
        echo self::capture($layout, $data);
    }

    public static function capture(string $template, array $data = []): string
    {
        $file = Config::get('paths.views') . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: {$template}");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }
}
