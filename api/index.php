<?php

declare(strict_types=1);

use App\Controllers\ClienteController;
use App\Controllers\DashboardController;
use App\Controllers\EquipoController;
use App\Controllers\OrdenController;
use App\Exceptions\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Support\Logger;
use Illuminate\Database\Capsule\Manager as DB;

require_once __DIR__ . '/../backend/bootstrap.php';

/*
 * CORS: la aplicación es monolítica y se sirve desde el mismo origen, pero
 * se habilitan peticiones desde otros puertos durante el desarrollo.
 */
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, X-Requested-With');
header('Access-Control-Max-Age: 86400');

set_exception_handler(static function (Throwable $e): void {
    if ($e instanceof HttpException) {
        Response::error($e->getMessage(), $e->statusCode(), $e->errors());
    }

    Logger::error($e);

    $debug = filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $errors = $debug ? ['debug' => [$e->getMessage()]] : null;

    Response::error('Ocurrió un error interno en el servidor. Intente nuevamente.', 500, $errors);
});

$router = new Router();

$router->get('/health', static function (): void {
    DB::connection()->select('SELECT 1');

    Response::success([
        'aplicacion' => $_ENV['APP_NAME'] ?? 'Servicio Técnico',
        'estado' => 'ok',
        'base_de_datos' => DB::connection()->getDatabaseName(),
        'fecha_hora' => date('c'),
    ], 'Servicio disponible.');
});

$router->get('/estadisticas', [DashboardController::class, 'resumen']);
$router->get('/estados', [DashboardController::class, 'estados']);

$router->get('/clientes', [ClienteController::class, 'index']);
$router->post('/clientes', [ClienteController::class, 'store']);
$router->get('/clientes/{id}', [ClienteController::class, 'show']);
$router->put('/clientes/{id}', [ClienteController::class, 'update']);
$router->patch('/clientes/{id}', [ClienteController::class, 'update']);
$router->delete('/clientes/{id}', [ClienteController::class, 'destroy']);

$router->get('/equipos', [EquipoController::class, 'index']);
$router->post('/equipos', [EquipoController::class, 'store']);
$router->get('/equipos/{id}', [EquipoController::class, 'show']);
$router->put('/equipos/{id}', [EquipoController::class, 'update']);
$router->patch('/equipos/{id}', [EquipoController::class, 'update']);
$router->delete('/equipos/{id}', [EquipoController::class, 'destroy']);

$router->get('/ordenes', [OrdenController::class, 'index']);
$router->post('/ordenes', [OrdenController::class, 'store']);
$router->get('/ordenes/{id}', [OrdenController::class, 'show']);
$router->put('/ordenes/{id}', [OrdenController::class, 'update']);
$router->patch('/ordenes/{id}', [OrdenController::class, 'update']);

$router->dispatch(Request::capture());
