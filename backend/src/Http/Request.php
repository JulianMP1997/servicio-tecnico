<?php

declare(strict_types=1);

namespace App\Http;

use App\Exceptions\HttpException;

/**
 * Encapsula la lectura de la petición HTTP (query string y cuerpo JSON).
 */
final class Request
{
    private ?array $body = null;

    public function __construct(
        private readonly array $query,
        private readonly array $server
    ) {
    }

    public static function capture(): self
    {
        return new self($_GET, $_SERVER);
    }

    public function method(): string
    {
        return strtoupper($this->server['REQUEST_METHOD'] ?? 'GET');
    }

    /**
     * Devuelve la ruta sin la carpeta del proyecto ni el prefijo /api.
     */
    public function path(): string
    {
        $uri = parse_url($this->server['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $uri = rawurldecode($uri);

        $scriptDir = str_replace('\\', '/', dirname($this->server['SCRIPT_NAME'] ?? ''));
        $scriptDir = rtrim($scriptDir, '/');

        if ($scriptDir !== '' && $scriptDir !== '.' && str_starts_with($uri, $scriptDir)) {
            $uri = substr($uri, strlen($scriptDir));
        } else {
            $pos = strpos($uri, '/api');
            if ($pos !== false) {
                $uri = substr($uri, $pos + 4);
            }
        }

        $uri = '/' . trim($uri, '/');

        return $uri === '/' ? '/' : rtrim($uri, '/');
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $body = $this->body();

        return array_key_exists($key, $body) ? $body[$key] : $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->body());
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->body();
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));

        return $this->server[$key] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    private function body(): array
    {
        if ($this->body !== null) {
            return $this->body;
        }

        $raw = file_get_contents('php://input') ?: '';
        $contentType = strtolower($this->server['CONTENT_TYPE'] ?? '');

        if ($raw === '') {
            return $this->body = [];
        }

        if (str_contains($contentType, 'application/json') || str_starts_with(ltrim($raw), '{') || str_starts_with(ltrim($raw), '[')) {
            $decoded = json_decode($raw, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new HttpException('El cuerpo de la solicitud no contiene un JSON válido.', 400);
            }

            if (!is_array($decoded)) {
                throw new HttpException('El cuerpo de la solicitud debe ser un objeto JSON.', 400);
            }

            return $this->body = $decoded;
        }

        // Soporte auxiliar para formularios tradicionales.
        $form = [];
        parse_str($raw, $form);

        return $this->body = $form;
    }
}
