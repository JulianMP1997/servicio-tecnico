<?php

declare(strict_types=1);

/**
 * Pruebas de integración de la API REST.
 *
 * Requisitos:
 *   - Base de datos instalada con database/install.php --fresh --seed
 *   - Servidor PHP en ejecución (por defecto http://localhost:8080)
 *
 * Uso:
 *   php tests/api_test.php
 *   php tests/api_test.php http://localhost:8080/api
 *
 * Las pruebas crean datos propios. Para dejar la demo limpia, volver a
 * ejecutar: php database/install.php --fresh --seed
 *
 * Cómo leer este archivo:
 *   - request()      ejecuta una petición HTTP y devuelve status + body.
 *   - expectStatus() comprueba el código HTTP esperado.
 *   - check()        comprueba una condición cualquiera.
 *   - data()         extrae el bloque `data` del envelope.
 *   - errors()       extrae los errores por campo.
 *
 * Para agregar una prueba:
 *   $r = request('POST', '/clientes', [...]);
 *   expectStatus('POST /clientes responde 201', $r, 201);
 *   check('El cliente trae id', (data($r)['id'] ?? 0) > 0);
 */

$baseUrl = rtrim($argv[1] ?? 'http://localhost:8080/api', '/');
$passed = 0;
$failed = 0;

/**
 * Ejecuta una petición HTTP contra la API y devuelve la respuesta cruda.
 * No lanza excepciones: los tests deciden qué esperar.
 *
 * @return array{status:int, body:?array, raw:string, error:string}
 */
function request(string $method, string $path, ?array $body = null, ?string $rawBody = null): array
{
    global $baseUrl;

    $ch = curl_init($baseUrl . $path);
    $headers = ['Accept: application/json'];

    if ($body !== null || $rawBody !== null) {
        $headers[] = 'Content-Type: application/json';
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 15,
    ]);

    if ($rawBody !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $rawBody);
    } elseif ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    }

    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    return [
        'status' => $status,
        'body' => is_string($raw) ? json_decode($raw, true) : null,
        'raw' => is_string($raw) ? $raw : '',
        'error' => $error,
    ];
}

/** Registra el resultado de una comprobación y actualiza los contadores. */
function check(string $name, bool $condition, string $detail = ''): void
{
    global $passed, $failed;

    if ($condition) {
        $passed++;
        echo "[OK]   {$name}\n";

        return;
    }

    $failed++;
    echo "[FAIL] {$name}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
}

/** Comprueba que la respuesta tenga el código HTTP esperado. */
function expectStatus(string $name, array $response, int $expected): void
{
    check(
        $name,
        $response['status'] === $expected,
        "esperado HTTP {$expected}, recibido {$response['status']} ({$response['raw']})"
    );
}

/** Contenido de `data` en una respuesta exitosa. */
function data(array $response): mixed
{
    return $response['body']['data'] ?? null;
}

/** Errores por campo de una respuesta 422/409. */
function errors(array $response): array
{
    return $response['body']['errors'] ?? [];
}

echo "Probando API en {$baseUrl}\n";
echo str_repeat('-', 72) . "\n";

/* --------------------------------------------------------------------- */
/* Salud y consultas básicas                                             */
/* --------------------------------------------------------------------- */

$health = request('GET', '/health');
expectStatus('GET /health responde 200', $health, 200);
check('La API informa estado ok', (data($health)['estado'] ?? null) === 'ok');

$clientes = request('GET', '/clientes');
expectStatus('GET /clientes responde 200', $clientes, 200);
check('El seed contiene al menos 5 clientes', count(data($clientes) ?? []) >= 5);

$busqueda = request('GET', '/clientes?search=' . rawurlencode('María'));
expectStatus('GET /clientes?search responde 200', $busqueda, 200);
check(
    'La búsqueda de clientes devuelve coincidencias',
    count(data($busqueda) ?? []) >= 1
);

$equipos = request('GET', '/equipos');
expectStatus('GET /equipos responde 200', $equipos, 200);
check('El seed contiene al menos 6 equipos', count(data($equipos) ?? []) >= 6);

$ordenes = request('GET', '/ordenes');
expectStatus('GET /ordenes responde 200', $ordenes, 200);
check('El seed contiene al menos 7 órdenes', count(data($ordenes) ?? []) >= 7);

/* --------------------------------------------------------------------- */
/* Validación y sanitización de clientes                                */
/* --------------------------------------------------------------------- */

$invalidCliente = request('POST', '/clientes', [
    'nombre' => '<b>A</b>',
    'email' => 'no-es-un-email',
    'telefono' => 'abc',
]);
expectStatus('POST /clientes inválido responde 422', $invalidCliente, 422);
check('Se informan errores por campo', isset(errors($invalidCliente)['email'], errors($invalidCliente)['telefono']));

$email = 'prueba.' . time() . '@example.com';
$nuevoCliente = request('POST', '/clientes', [
    'nombre' => '<script>alert(1)</script>Cliente de Prueba',
    'email' => strtoupper($email),
    'telefono' => '+54 11 4000-1234',
]);
expectStatus('POST /clientes válido responde 201', $nuevoCliente, 201);
$cliente = data($nuevoCliente);
$clienteId = (int) ($cliente['id'] ?? 0);
check('El nombre se sanitiza (sin etiquetas HTML)', !str_contains((string) ($cliente['nombre'] ?? ''), '<'));
check('El email se normaliza a minúsculas', ($cliente['email'] ?? '') === $email);

$duplicado = request('POST', '/clientes', [
    'nombre' => 'Otro Cliente',
    'email' => $email,
    'telefono' => '+54 11 4000-5678',
]);
expectStatus('POST /clientes con email duplicado responde 422', $duplicado, 422);

$actualizado = request('PUT', "/clientes/{$clienteId}", [
    'nombre' => 'Cliente de Prueba Actualizado',
    'email' => $email,
    'telefono' => '+54 11 4000-9999',
]);
expectStatus('PUT /clientes/{id} responde 200', $actualizado, 200);
check('El cliente se actualiza', (data($actualizado)['telefono'] ?? '') === '+54 11 4000-9999');

/* --------------------------------------------------------------------- */
/* Equipos                                                              */
/* --------------------------------------------------------------------- */

$equipoSinCliente = request('POST', '/equipos', [
    'cliente_id' => 999999,
    'tipo' => 'Notebook',
    'marca' => 'Marca',
    'modelo' => 'Modelo',
    'numero_serie' => 'TEST-SIN-CLIENTE-' . time(),
]);
expectStatus('POST /equipos con cliente inexistente responde 422', $equipoSinCliente, 422);
check('Se informa el error de cliente', isset(errors($equipoSinCliente)['cliente_id']));

$serie = 'TEST-SERIE-' . time();
$nuevoEquipo = request('POST', '/equipos', [
    'cliente_id' => $clienteId,
    'tipo' => 'Notebook',
    'marca' => 'Marca de Prueba',
    'modelo' => 'Modelo de Prueba',
    'numero_serie' => $serie,
]);
expectStatus('POST /equipos válido responde 201', $nuevoEquipo, 201);
$equipo = data($nuevoEquipo);
$equipoId = (int) ($equipo['id'] ?? 0);
check('El equipo queda asociado al cliente', (int) ($equipo['cliente_id'] ?? 0) === $clienteId);
check('El equipo nuevo no tiene orden abierta', ($equipo['orden_abierta'] ?? null) === null);

$equipoDuplicado = request('POST', '/equipos', [
    'cliente_id' => $clienteId,
    'tipo' => 'Notebook',
    'marca' => 'Otra marca',
    'modelo' => 'Otro modelo',
    'numero_serie' => $serie,
]);
expectStatus('POST /equipos con serie duplicada responde 422', $equipoDuplicado, 422);

/* --------------------------------------------------------------------- */
/* Reglas de negocio de las órdenes                                     */
/* --------------------------------------------------------------------- */

$ordenSinEquipo = request('POST', '/ordenes', [
    'equipo_id' => 999999,
    'fecha_ingreso' => date('Y-m-d'),
    'descripcion_problema' => 'Orden para un equipo que no existe en el sistema.',
]);
expectStatus('Regla 1: orden con equipo inexistente responde 422', $ordenSinEquipo, 422);
check('Se informa el error de equipo', isset(errors($ordenSinEquipo)['equipo_id']));

$ordenDuplicada = request('POST', '/ordenes', [
    'equipo_id' => 1,
    'fecha_ingreso' => date('Y-m-d'),
    'descripcion_problema' => 'Intento de segunda orden abierta para el mismo equipo.',
]);
expectStatus('Regla 2: segunda orden abierta responde 409', $ordenDuplicada, 409);

$nuevaOrden = request('POST', '/ordenes', [
    'equipo_id' => $equipoId,
    'fecha_ingreso' => date('Y-m-d'),
    'descripcion_problema' => '<b>No enciende</b> y hace un ruido extraño al conectar el cargador.',
    'diagnostico' => 'Pendiente de revisión.',
    'estado' => 'pendiente',
]);
expectStatus('POST /ordenes válida responde 201', $nuevaOrden, 201);
$orden = data($nuevaOrden);
$ordenId = (int) ($orden['id'] ?? 0);
check('La descripción se sanitiza', !str_contains((string) ($orden['descripcion_problema'] ?? ''), '<'));
check('La orden nueva comienza pendiente', ($orden['estado'] ?? '') === 'pendiente');

$segundaOrden = request('POST', '/ordenes', [
    'equipo_id' => $equipoId,
    'fecha_ingreso' => date('Y-m-d'),
    'descripcion_problema' => 'Segundo intento mientras la orden anterior sigue abierta.',
]);
expectStatus('Regla 2: equipo con orden recién creada responde 409', $segundaOrden, 409);

$enProceso = request('PATCH', "/ordenes/{$ordenId}", [
    'diagnostico' => 'Se detectó una falla en la fuente de alimentación.',
    'estado' => 'en_proceso',
]);
expectStatus('PATCH /ordenes/{id} actualiza diagnóstico y estado', $enProceso, 200);
check('La orden queda en proceso', (data($enProceso)['estado'] ?? '') === 'en_proceso');

$finalizada = request('PATCH', "/ordenes/{$ordenId}", [
    'diagnostico' => 'Fuente reemplazada. Equipo probado y funcionando.',
    'estado' => 'finalizada',
]);
expectStatus('PATCH /ordenes/{id} finaliza la orden', $finalizada, 200);
check('La orden queda finalizada', (data($finalizada)['estado'] ?? '') === 'finalizada');
check('Se registra la fecha de finalización', !empty(data($finalizada)['fecha_finalizacion']));

$reabrir = request('PATCH', "/ordenes/{$ordenId}", ['estado' => 'pendiente']);
expectStatus('Regla 3: reabrir una orden finalizada responde 409', $reabrir, 409);
check('Se informa el error de estado', isset(errors($reabrir)['estado']));

$diagnosticoFinal = request('PATCH', "/ordenes/{$ordenId}", [
    'diagnostico' => 'Diagnóstico corregido sobre una orden finalizada.',
]);
expectStatus('Se permite corregir el diagnóstico de una orden finalizada', $diagnosticoFinal, 200);
check(
    'La orden finalizada conserva su estado',
    (data($diagnosticoFinal)['estado'] ?? '') === 'finalizada'
);

$ordenPosterior = request('POST', '/ordenes', [
    'equipo_id' => $equipoId,
    'fecha_ingreso' => date('Y-m-d'),
    'descripcion_problema' => 'Nuevo ingreso luego de finalizar la reparación anterior.',
]);
expectStatus('Se puede crear una nueva orden tras finalizar la anterior', $ordenPosterior, 201);

/* --------------------------------------------------------------------- */
/* Consultas, filtros y errores HTTP                                    */
/* --------------------------------------------------------------------- */

$porCliente = request('GET', "/ordenes?cliente_id={$clienteId}");
expectStatus('GET /ordenes?cliente_id responde 200', $porCliente, 200);
check('El filtro por cliente devuelve solo sus órdenes', count(data($porCliente) ?? []) >= 2);

$porEstado = request('GET', '/ordenes?estado=finalizada');
expectStatus('GET /ordenes?estado responde 200', $porEstado, 200);
$estadosValidos = array_unique(array_map(static fn ($o) => $o['estado'], data($porEstado) ?? []));
check('El filtro por estado solo devuelve finalizadas', $estadosValidos === ['finalizada']);

$estadoInvalido = request('GET', '/ordenes?estado=inventado');
expectStatus('GET /ordenes con estado inválido responde 422', $estadoInvalido, 422);

$disponibles = request('GET', '/equipos?disponible=1');
expectStatus('GET /equipos?disponible=1 responde 200', $disponibles, 200);
$todosDisponibles = array_reduce(
    data($disponibles) ?? [],
    static fn (bool $carry, array $e): bool => $carry && ($e['orden_abierta'] ?? null) === null,
    true
);
check('Los equipos disponibles no tienen orden abierta', $todosDisponibles);

$detalleCliente = request('GET', "/clientes/{$clienteId}");
expectStatus('GET /clientes/{id} responde 200', $detalleCliente, 200);
check('El detalle del cliente incluye sus equipos', isset(data($detalleCliente)['equipos']));

$eliminarCliente = request('DELETE', "/clientes/{$clienteId}");
expectStatus('No se puede eliminar un cliente con equipos (409)', $eliminarCliente, 409);

$inexistente = request('GET', '/ruta-que-no-existe');
expectStatus('Ruta inexistente responde 404', $inexistente, 404);

$metodoInvalido = request('DELETE', '/health');
expectStatus('Método no permitido responde 405', $metodoInvalido, 405);

$jsonInvalido = request('POST', '/clientes', null, '{"nombre": "roto"');
expectStatus('JSON mal formado responde 400', $jsonInvalido, 400);

/* --------------------------------------------------------------------- */

echo str_repeat('-', 72) . "\n";
echo "Resultado: {$passed} pruebas correctas, {$failed} fallidas.\n";

if ($failed > 0) {
    echo "Revisá los mensajes anteriores y el log backend/storage/logs/app.log\n";
    exit(1);
}

echo "Todas las pruebas pasaron correctamente.\n";
exit(0);
