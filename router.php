<?php

declare(strict_types=1);

/**
 * Router para el servidor embebido de PHP.
 *
 * Uso:
 *   php -S localhost:8080 router.php
 *
 * Solo expone el frontend (index.html y /assets). El código del backend,
 * la base de datos, las pruebas y los logs quedan fuera del alcance público.
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if (preg_match('#(^|/)api(/|$)#', $path) === 1) {
    require __DIR__ . '/api/index.php';

    return true;
}

$root = str_replace('\\', '/', realpath(__DIR__) ?: __DIR__);
$publicDirectory = null;

if ($path === '/' || $path === '/index.html') {
    $publicDirectory = $root;
} elseif (str_starts_with($path, '/assets/')) {
    $publicDirectory = $root . '/assets';
}

if ($publicDirectory !== null) {
    $candidate = realpath(__DIR__ . $path);
    $normalizedCandidate = $candidate !== false ? str_replace('\\', '/', $candidate) : null;
    $normalizedPublic = rtrim($publicDirectory, '/');

    if (
        $normalizedCandidate !== null
        && (
            $normalizedCandidate === $normalizedPublic
            || str_starts_with($normalizedCandidate, $normalizedPublic . '/')
        )
        && is_file($normalizedCandidate)
    ) {
        return false;
    }
}

// Fallback para rutas del frontend (navegación por hash).
readfile(__DIR__ . '/index.html');

return true;
