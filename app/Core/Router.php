<?php

declare(strict_types=1);

namespace Hub\Core;

final class Router
{
    private array $routes = [];

    /** Paths may hold {name} for a slug or reference, passed to the action in order. */
    public function get(string $path, callable $action): void
    {
        $this->routes[] = ['GET', $path, $action];
    }

    public function post(string $path, callable $action): void
    {
        $this->routes[] = ['POST', $path, $action];
    }

    /** For other computers calling us, such as a payment provider. The action checks who is calling. */
    public function hook(string $path, callable $action): void
    {
        $this->routes[] = ['HOOK', $path, $action];
    }

    public function run(string $method, string $uri): void
    {
        $path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
        $path = $path === '/' ? '/' : rtrim($path, '/');
        $method = $method === 'HEAD' ? 'GET' : $method;
        $pathExists = false;

        foreach ($this->routes as [$routeMethod, $routePath, $action]) {
            $pattern = '#^' . preg_replace('/\{\w+\}/', '([A-Za-z0-9-]+)', $routePath) . '$#D';
            if (!preg_match($pattern, $path, $match)) {
                continue;
            }
            $pathExists = true;
            if ($routeMethod === 'HOOK' && $method === 'POST') {
                $action();
                return;
            }
            if ($routeMethod === $method) {
                if ($method === 'POST') {
                    // PHP empties $_POST when a form is bigger than post_max_size.
                    if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
                        throw new HttpError(413);
                    }
                    Session::checkToken();
                }
                $action(...array_slice($match, 1));
                return;
            }
        }
        throw new HttpError($pathExists ? 405 : 404);
    }
}
