<?php

/*
 * Configuración de la conexión a MySQL.
 *
 * Todos los valores se leen de backend/.env (ver .env.example). Si una
 * variable no existe, se usa el valor por defecto indicado con ??.
 *
 * Para cambiar de base de datos no hace falta tocar este archivo:
 * basta con editar DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME y DB_PASSWORD
 * en el .env.
 */
return [
    'driver' => 'mysql',
    'host' => $_ENV['DB_HOST'] ?? '127.0.0.1',
    'port' => (int) ($_ENV['DB_PORT'] ?? 3306),
    'database' => $_ENV['DB_DATABASE'] ?? 'servicio_tecnico_db',
    'username' => $_ENV['DB_USERNAME'] ?? 'root',
    'password' => $_ENV['DB_PASSWORD'] ?? '',
    'charset' => $_ENV['DB_CHARSET'] ?? 'utf8mb4',
    'collation' => $_ENV['DB_COLLATION'] ?? 'utf8mb4_unicode_ci',
    'timezone' => '-03:00',
];
