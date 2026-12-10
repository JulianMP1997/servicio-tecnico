<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\ValidationException;

/**
 * Normaliza y limpia los datos recibidos antes de validarlos y persistirlos.
 *
 * La sanitización no reemplaza la validación: ambos pasos son obligatorios.
 * Orden recomendado en cada alta/edición:
 *   1. Sanitizer::map()   -> limpiar
 *   2. new Validator()    -> validar reglas
 *   3. Modelo::create()   -> guardar
 */
final class Sanitizer
{
    /**
     * Texto de una línea: quita HTML, caracteres de control y espacios extra.
     */
    public static function text(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $value = strip_tags((string) $value);
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';

        return trim($value);
    }

    /**
     * Conserva saltos de línea para descripciones y diagnósticos.
     */
    public static function multiline(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $value = strip_tags((string) $value);
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        $value = preg_replace('/[ \t]+/u', ' ', $value) ?? '';
        $value = preg_replace("/\n{3,}/", "\n\n", $value) ?? '';

        return trim($value);
    }

    /** Email en minúsculas (evita duplicados por mayúsculas). */
    public static function email(mixed $value): ?string
    {
        $value = self::text($value);

        return $value === null ? null : mb_strtolower($value);
    }

    /** Teléfono: conserva solo dígitos, +, paréntesis, guiones y espacios. */
    public static function phone(mixed $value): ?string
    {
        $value = self::text($value);

        if ($value === null) {
            return null;
        }

        // Solo se permiten caracteres habituales de un teléfono.
        $value = preg_replace('/[^0-9+()\-\s]/u', '', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';

        return trim($value);
    }

    /** Fecha en formato AAAA-MM-DD (descarta cualquier hora). */
    public static function date(mixed $value): ?string
    {
        $value = self::text($value);

        return $value === null ? null : substr($value, 0, 10);
    }

    /** Entero válido o null (no acepta booleanos ni arreglos). */
    public static function integer(mixed $value): ?int
    {
        if ($value === null || $value === '' || is_bool($value) || is_array($value)) {
            return null;
        }

        $filtered = filter_var($value, FILTER_VALIDATE_INT);

        return $filtered === false ? null : (int) $filtered;
    }

    /**
     * Sanitiza un arreglo de datos según un mapa de campos => tipo.
     *
     * Tipos disponibles: 'text' (por defecto), 'multiline', 'email',
     * 'phone', 'date' e 'integer'. Los campos que no vienen en $data
     * se omiten, lo que permite usarlo tanto en altas como en ediciones
     * parciales.
     *
     * Ejemplo:
     *   Sanitizer::map($input, ['nombre' => 'text', 'email' => 'email'])
     *
     * @param array<string, mixed> $data
     * @param array<string, string> $map
     * @return array<string, mixed>
     */
    public static function map(array $data, array $map): array
    {
        $clean = [];

        foreach ($map as $field => $type) {
            if (!array_key_exists($field, $data)) {
                continue;
            }

            $clean[$field] = match ($type) {
                'multiline' => self::multiline($data[$field]),
                'email' => self::email($data[$field]),
                'phone' => self::phone($data[$field]),
                'date' => self::date($data[$field]),
                'integer' => self::integer($data[$field]),
                default => self::text($data[$field]),
            };
        }

        return $clean;
    }

    /**
     * @param array<string, mixed> $data
     * @throws ValidationException
     */
    public static function ensureObject(array $data): void
    {
        if ($data !== [] && array_is_list($data)) {
            throw new ValidationException([
                'body' => ['El cuerpo de la solicitud debe ser un objeto JSON.'],
            ]);
        }
    }
}
