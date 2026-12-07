<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    public string $method;
    public string $path;
    /** Sub-directory the app is served from, e.g. /permit-system/public */
    public string $basePath;
    public array $query;
    public array $post;
    public array $files;

    public static function capture(): self
    {
        $r = new self();
        $r->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        $r->basePath = rtrim(str_replace(chr(92), "/", dirname($script)), '/');
        if ($r->basePath === '/' || $r->basePath === '.') {
            $r->basePath = '';
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $uri = explode('?', $uri, 2)[0];

        if ($r->basePath !== '' && strpos($uri, $r->basePath) === 0) {
            $uri = substr($uri, strlen($r->basePath));
        } elseif (substr($r->basePath, -7) === '/public') {
            // Reached through the project-root .htaccess, which rewrites
            // /permit-system/x into /permit-system/public/x without changing
            // the address the browser shows. SCRIPT_NAME therefore carries a
            // /public segment the incoming path does not have. Strip the
            // shorter prefix so the route matches; url() keeps emitting the
            // longer one, which Apache serves either way.
            $withoutPublic = substr($r->basePath, 0, -7);
            if ($withoutPublic !== '' && strpos($uri, $withoutPublic) === 0) {
                $uri = substr($uri, strlen($withoutPublic));
            }
        }
        $r->path  = '/' . trim(rawurldecode($uri), '/');
        $r->query = $_GET;
        $r->post  = $_POST;
        $r->files = $_FILES;
        return $r;
    }

    public function input(string $key, ?string $default = null): ?string
    {
        $value = $this->post[$key] ?? $this->query[$key] ?? $default;
        return is_string($value) ? trim($value) : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->post[$key] ?? $this->query[$key] ?? null;
        return is_numeric($value) ? (int) $value : $default;
    }

    public function has(string $key): bool
    {
        return isset($this->post[$key]) || isset($this->query[$key]);
    }

    public function page(): int
    {
        return max(1, $this->int('page', 1));
    }
}
