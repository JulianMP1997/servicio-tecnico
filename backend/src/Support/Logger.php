<?php

declare(strict_types=1);

namespace App\Support;

use Throwable;

/**
 * Registro de errores no controlados en backend/storage/logs/app.log.
 *
 * Se usa desde el manejador global de api/index.php. No reemplaza al
 * visor de errores de PHP: es un archivo de texto simple y apendable.
 */
final class Logger
{
    public static function error(Throwable $e): void
    {
        // dirname(__DIR__, 2) sube desde src/Support hasta backend/.
        $directory = dirname(__DIR__, 2) . '/storage/logs';

        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $line = sprintf(
            "[%s] %s %s | %s: %s en %s:%d\n%s\n\n",
            date('Y-m-d H:i:s'),
            $_SERVER['REQUEST_METHOD'] ?? 'CLI',
            $_SERVER['REQUEST_URI'] ?? '-',
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString()
        );

        @file_put_contents($directory . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}
