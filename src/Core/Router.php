<?php

declare(strict_types=1);

namespace Ghca\Platforms\Core;

final class Router
{
    /** @var array<int, array{method:string, regex:string, handler:callable, paramNames:array<int,string>}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    private function add(string $method, string $pattern, callable $handler): void
    {
        $paramNames = [];
        $regex = preg_replace_callback(
            '#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#',
            function (array $m) use (&$paramNames): string {
                $paramNames[] = $m[1];
                return '([^/]+)';
            },
            $pattern
        );

        $this->routes[] = [
            'method' => $method,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
            'paramNames' => $paramNames,
        ];
    }

    public function dispatch(string $method, string $uri): void
    {
        // Treat HEAD as GET for routing purposes (health checks, CDNs, and
        // some browsers issue HEAD requests); the web server strips the
        // response body for HEAD automatically.
        if ($method === 'HEAD') {
            $method = 'GET';
        }

        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path = rtrim($path, '/');
        if ($path === '') {
            $path = '/';
        }

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            if (preg_match($route['regex'], $path, $matches)) {
                array_shift($matches);
                $params = $route['paramNames'] === [] ? [] : array_combine($route['paramNames'], $matches);
                call_user_func($route['handler'], $params ?: []);
                return;
            }
        }

        http_response_code(404);
        require dirname(__DIR__, 2) . '/templates/errors/404.php';
    }
}
