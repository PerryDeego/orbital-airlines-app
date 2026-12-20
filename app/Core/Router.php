<?php
declare(strict_types=1);

namespace App\Core;

use App\Middleware\AuthMiddleware;

/**
 * Minimal regex router supporting {param} placeholders and middleware.
 */
final class Router
{
    /** @var array<int, array{method:string, pattern:string, regex:string, handler:mixed, middleware:array}> */
    private array $routes = [];

    public function get(string $pattern, mixed $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    public function post(string $pattern, mixed $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    private function add(string $method, string $pattern, mixed $handler, array $middleware): void
    {
        $regex = '#^' . preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', rtrim($pattern, '/') ?: '/') . '$#';
        $this->routes[] = [
            'method'     => $method,
            'pattern'    => $pattern,
            'regex'      => $regex,
            'handler'    => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(string $method, string $path): void
    {
        $path = '/' . trim(parse_url($path, PHP_URL_PATH) ?: '/', '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

            foreach ($route['middleware'] as $middleware) {
                AuthMiddleware::handle($middleware);
            }

            $handler = $route['handler'];
            if (is_string($handler) && str_contains($handler, '@')) {
                [$class, $action] = explode('@', $handler, 2);
                $class = ltrim(str_replace('/', '\\', $class), '\\');
                if (!str_starts_with($class, 'App\\')) {
                    $class = 'App\\Controllers\\' . $class;
                }
                if (!class_exists($class) || !method_exists($class, $action)) {
                    throw new \RuntimeException("Handler {$class}@{$action} not found");
                }
                $controller = new $class();
                call_user_func_array([$controller, $action], array_values($params));
                return;
            }
            if (is_callable($handler)) {
                call_user_func_array($handler, array_values($params));
                return;
            }
        }

        // Distinguish 405 from 404.
        foreach ($this->routes as $route) {
            if ($route['method'] !== $method && preg_match($route['regex'], $path)) {
                http_response_code(405);
                View::render('errors/404', ['title' => 'Method not allowed', 'message' => 'That action is not supported on this URL.'], 'passenger/layouts/main');
                return;
            }
        }
        http_response_code(404);
        View::render('errors/404', ['title' => 'Page not found', 'message' => 'The page you are looking for has changed gates or never existed.'], 'passenger/layouts/main');
    }
}
