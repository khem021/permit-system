<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Small pattern router. A route may declare the roles allowed to reach it;
 * that check happens here, before any controller runs, so a forgotten check
 * inside a controller cannot expose a page.
 */
final class Router
{
    /** @var array<int,array{method:string,regex:string,keys:string[],handler:array,roles:?string[]}> */
    private array $routes = [];

    public function get(string $path, array $handler, ?array $roles = null): void
    {
        $this->add('GET', $path, $handler, $roles);
    }

    public function post(string $path, array $handler, ?array $roles = null): void
    {
        $this->add('POST', $path, $handler, $roles);
    }

    private function add(string $method, string $path, array $handler, ?array $roles): void
    {
        $keys  = [];
        $regex = preg_replace_callback('#\{(\w+)\}#', function (array $m) use (&$keys): string {
            $keys[] = $m[1];
            return '([^/]+)';
        }, $path);
        $this->routes[] = [
            'method'  => $method,
            'regex'   => '#^' . $regex . '$#',
            'keys'    => $keys,
            'handler' => $handler,
            'roles'   => $roles,
        ];
    }

    public function dispatch(Request $request): void
    {
        $pathMatched = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path, $m)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $request->method) {
                continue;
            }
            if ($route['roles'] !== null) {
                Auth::require($route['roles']);
            }
            Csrf::check($request);

            $params = [];
            foreach ($route['keys'] as $i => $key) {
                $params[$key] = $m[$i + 1];
            }
            [$class, $action] = $route['handler'];
            $controller = new $class();
            $controller->$action($request, $params);
            return;
        }
        throw new HttpException($pathMatched ? 405 : 404);
    }
}
