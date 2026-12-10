<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Respuestas JSON homogéneas para toda la API.
 *
 * Formato exitoso:  { success: true,  message: "...", data: ... }
 * Formato de error: { success: false, message: "...", errors: {...} }
 *
 * Todos los métodos terminan en exit (tipo never), así que el controlador
 * no necesita hacer return después de responder.
 */
final class Response
{
    /**
     * Respuesta exitosa genérica (200 por defecto).
     * Para altas usá created(); para el resto, success().
     */
    public static function success(mixed $data = null, string $message = 'OK', int $status = 200): never
    {
        self::json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    /** Alta exitosa: HTTP 201. */
    public static function created(mixed $data, string $message = 'Recurso creado correctamente.'): never
    {
        self::success($data, $message, 201);
    }

    /**
     * Respuesta de error.
     * $errors se usa para errores por campo (validación o conflicto):
     *   ['email' => ['El email ya está registrado.']]
     */
    public static function error(string $message, int $status = 400, ?array $errors = null): never
    {
        $payload = [
            'success' => false,
            'message' => $message,
        ];

        if ($errors !== null) {
            $payload['errors'] = $errors;
        }

        self::json($payload, $status);
    }

    /**
     * Envía el JSON final con los encabezados de seguridad y corta la ejecución.
     */
    public static function json(array $payload, int $status = 200): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
