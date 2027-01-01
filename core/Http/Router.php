<?php

declare(strict_types=1);

namespace Milagu\Core\Http;

final class Router
{
    /** @var list<array{method: string, pattern: string, regex: string, params: list<string>, handler: callable}> */
    private array $routes = [];

    /** @var list<array{method: string, pattern: string, regex: string, params: list<string>, handler: callable}> */
    private array $fallbacks = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function put(string $pattern, callable $handler): void
    {
        $this->add('PUT', $pattern, $handler);
    }

    public function delete(string $pattern, callable $handler): void
    {
        $this->add('DELETE', $pattern, $handler);
    }

    public function add(string $method, string $pattern, callable $handler): void
    {
        $this->routes[] = $this->compileRoute($method, $pattern, $handler);
    }

    /**
     * Registers a low-priority route evaluated only after every module's explicit routes miss
     * (e.g. CMS catch-all /{slug} so it never shadows /shop, /courses, /billing, or /watch).
     */
    public function addFallback(string $method, string $pattern, callable $handler): void
    {
        $this->fallbacks[] = $this->compileRoute($method, $pattern, $handler);
    }

    /** @return array{method: string, pattern: string, regex: string, params: list<string>, handler: callable} */
    private function compileRoute(string $method, string $pattern, callable $handler): array
    {
        $normalized = $pattern === '/' ? '/' : rtrim($pattern, '/');
        $params = [];
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', function (array $m) use (&$params): string {
            $params[] = $m[1];
            return '([^/]+)';
        }, $normalized);

        return [
            'method' => strtoupper($method),
            'pattern' => $normalized,
            'regex' => '#^' . $regex . '$#',
            'params' => $params,
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request): ?Response
    {
        $method = $request->method === 'HEAD' ? 'GET' : $request->method;

        foreach ([$this->routes, $this->fallbacks] as $group) {
            foreach ($group as $route) {
                if ($route['method'] !== $method) {
                    continue;
                }
                if (preg_match($route['regex'], $request->path, $matches) === 1) {
                    array_shift($matches);
                    $extracted = [];
                    foreach ($route['params'] as $i => $name) {
                        $extracted[$name] = urldecode($matches[$i] ?? '');
                    }
                    /** @var Response $response */
                    $response = ($route['handler'])($request->withParams($extracted));
                    return $response;
                }
            }
        }

        return null;
    }
}
