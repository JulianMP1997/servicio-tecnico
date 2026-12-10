<?php

declare(strict_types=1);

namespace App\Http;

use App\Exceptions\HttpException;
use App\Exceptions\NotFoundException;

/**
 * Router mínimo con soporte para parámetros dinámicos: /ordenes/{id}
 *
 * No usa un framework: recorre las rutas registradas, compara método y
 * patrón, y ejecuta el handler pasándole la Request y los parámetros.
 */
final class Router
{
    /** @var array<int, array{method: string, pattern: string, handler: mixed}> */
    private array $routes = [];

    public function get(string $path, mixed $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, mixed $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    public function put(string $path, mixed $handler): void
    {
        $this->add('PUT', $path, $handler);
    }

    public function patch(string $path, mixed $handler): void
    {
        $this->add('PATCH', $path, $handler);
    }

    public function delete(string $path, mixed $handler): void
    {
        $this->add('DELETE', $path, $handler);
    }

    /**
     * Convierte /clientes/{id} en una expresión regular con grupo nombrado.
     * Ejemplo: /clientes/{id} -> #^/clientes/(?P<id>[^/]+)$#
     */
    private function add(string $method, string $path, mixed $handler): void
    {
        $pattern = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static fn (array $m): string => '(?P<' . $m[1] . '>[^/]+)',
            rtrim($path, '/') ?: '/'
        );

        $this->routes[] = [
            'method' => $method,
            'pattern' => '#^' . $pattern . '$#',
            'handler' => $handler,
        ];
    }

    /**
     * Resuelve la ruta y ejecuta el handler.
     * Si la ruta existe pero el método no, responde 405; si no existe, 404.
     */
    public function dispatch(Request $request): void
    {
        $method = $request->method();

        // Preflight CORS (útil si el frontend se sirve desde otro puerto).
        if ($method === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        $allowed = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['pattern'], $request->path(), $matches)) {
                continue;
            }

            if ($route['method'] !== $method) {
                $allowed[] = $route['method'];
                continue;
            }

            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            $handler = $route['handler'];

            // El handler puede ser una closure o [Clase::class, 'metodo'].
            if (is_array($handler) && is_string($handler[0])) {
                $handler = [new $handler[0](), $handler[1]];
            }

            $handler($request, $params);

            return;
        }

        if ($allowed !== []) {
            header('Allow: ' . implode(', ', array_unique($allowed)));
            throw new HttpException('Método HTTP no permitido para esta ruta.', 405);
        }

        throw new NotFoundException('La ruta solicitada no existe.');
    }
}
