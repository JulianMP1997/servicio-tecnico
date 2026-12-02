<?php

declare(strict_types=1);

namespace App\Support;

use Throwable;

final class Logger
{
    public static function error(Throwable $e): void
    {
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
