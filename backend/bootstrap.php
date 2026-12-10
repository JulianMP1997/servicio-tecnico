<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Events\Dispatcher;

/*
 * Arranque del backend.
 *
 * Responsabilidades de este archivo:
 *   1. Cargar el autoload de Composer (clases propias y dependencias).
 *   2. Leer las variables del archivo .env.
 *   3. Configurar la zona horaria.
 *   4. Inicializar Eloquent (ORM) con la conexión a MySQL.
 *
 * Cualquier script que necesite la base de datos debe incluir este archivo
 * una sola vez con require_once.
 */

require_once __DIR__ . '/vendor/autoload.php';

/*
 * Carga de variables de entorno.
 * createImmutable evita que el proceso sobreescriba variables ya definidas.
 */
if (file_exists(__DIR__ . '/.env')) {
    Dotenv\Dotenv::createImmutable(__DIR__)->load();
}

// Zona horaria usada por PHP para fechas y logs.
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'America/Argentina/Buenos_Aires');

$config = require __DIR__ . '/config/database.php';

// Capsule es el administrador de conexiones de Eloquent fuera de Laravel.
$capsule = new Capsule();
$capsule->addConnection([
    'driver' => $config['driver'],
    'host' => $config['host'],
    'port' => $config['port'],
    'database' => $config['database'],
    'username' => $config['username'],
    'password' => $config['password'],
    'charset' => $config['charset'],
    'collation' => $config['collation'],
    'timezone' => $config['timezone'],
    'prefix' => '',
    'options' => [
        // PDO lanza excepciones ante errores SQL (en vez de devolver false).
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        // Usa consultas preparadas reales de MySQL: evita inyección SQL.
        PDO::ATTR_EMULATE_PREPARES => false,
    ],
]);

/*
 * Eventos de Eloquent.
 * Son necesarios para los hooks del modelo (por ejemplo, el que impide
 * reabrir una orden finalizada en OrdenReparacion::booted()).
 */
$capsule->setEventDispatcher(new Dispatcher(new Container()));

// Deja la conexión disponible de forma global y arranca el ORM.
$capsule->setAsGlobal();
$capsule->bootEloquent();

return $capsule;
