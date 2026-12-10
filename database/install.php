<?php

declare(strict_types=1);

/*
 * Instalador de la base de datos.
 *
 * Uso (desde la raíz del proyecto):
 *   php database/install.php --fresh --seed
 *
 * Opciones:
 *   --fresh  Elimina y vuelve a crear la base de datos.
 *   --seed   Carga datos de demostración.
 *   --force  Vuelve a cargar el seed aunque ya existan datos.
 *
 * Este script es idempotente: si la base ya existe, no la borra salvo que
 * se indique --fresh. Las tablas se crean con CREATE TABLE IF NOT EXISTS.
 */

if (PHP_SAPI !== 'cli') {
    // Por seguridad, el instalador no debe poder ejecutarse desde el navegador.
    http_response_code(403);
    exit('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once __DIR__ . '/../backend/vendor/autoload.php';

if (file_exists(__DIR__ . '/../backend/.env')) {
    Dotenv\Dotenv::createImmutable(__DIR__ . '/../backend')->load();
}

$options = $argv ?? [];
$fresh = in_array('--fresh', $options, true);
$seed = in_array('--seed', $options, true);
$force = in_array('--force', $options, true);

$host = $_ENV['DB_HOST'] ?? '127.0.0.1';
$port = (int) ($_ENV['DB_PORT'] ?? 3306);
$database = $_ENV['DB_DATABASE'] ?? 'servicio_tecnico_db';
$username = $_ENV['DB_USERNAME'] ?? 'root';
$password = $_ENV['DB_PASSWORD'] ?? '';

// El nombre de la base se interpola en SQL, así que se valida estrictamente.
if (!preg_match('/^[A-Za-z0-9_]+$/', $database)) {
    exit("Nombre de base de datos inválido: {$database}\n");
}

try {
    // Primera conexión sin base seleccionada (para poder crearla).
    $server = new PDO(
        "mysql:host={$host};port={$port};charset=utf8mb4",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    if ($fresh) {
        $server->exec("DROP DATABASE IF EXISTS `{$database}`");
        echo "Base de datos anterior eliminada.\n";
    }

    $server->exec(
        "CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    );

    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    $schema = file_get_contents(__DIR__ . '/schema.sql');

    if ($schema === false) {
        throw new RuntimeException('No se pudo leer database/schema.sql');
    }

    // Se quitan los comentarios de línea para poder dividir por punto y coma.
    // (Los CREATE TABLE no llevan ; dentro, así que el split es seguro.)
    $schema = preg_replace('/^\s*--.*$/m', '', $schema) ?? $schema;
    $statements = preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [];

    foreach ($statements as $statement) {
        $statement = trim($statement);

        if ($statement === '') {
            continue;
        }

        $pdo->exec($statement);
    }

    /*
     * Trigger de respaldo para la regla 3 (una orden finalizada es terminal).
     * Se crea aparte del schema.sql porque necesita DELIMITER, que el
     * instalador no interpreta. Acá se ejecuta como una sola sentencia.
     */
    $pdo->exec('DROP TRIGGER IF EXISTS trg_orden_finalizada_no_reabrir');
    $pdo->exec(
        "CREATE TRIGGER trg_orden_finalizada_no_reabrir
         BEFORE UPDATE ON ordenes_reparacion
         FOR EACH ROW
         BEGIN
             IF OLD.estado = 'finalizada' AND NEW.estado <> 'finalizada' THEN
                 SIGNAL SQLSTATE '45000'
                 SET MESSAGE_TEXT = 'Una orden finalizada no puede volver a un estado abierto.';
             END IF;
         END"
    );

    echo "Base de datos '{$database}' preparada correctamente.\n";
    echo "Tablas: clientes, equipos, ordenes_reparacion.\n";

    if ($seed) {
        require __DIR__ . '/seed.php';
        cargarDatosDemo($force);
    }

    echo "\nListo. Inicie el servidor con:\n";
    echo "  php -S localhost:8080 router.php\n";
    echo "Luego abra: http://localhost:8080/\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Error durante la instalación: {$e->getMessage()}\n");
    exit(1);
}
