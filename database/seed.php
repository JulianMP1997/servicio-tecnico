<?php

declare(strict_types=1);

use App\Models\Cliente;
use App\Models\Equipo;
use App\Models\OrdenReparacion;
use App\Support\EstadoOrden;

/**
 * Carga datos de demostración. Se invoca desde database/install.php.
 *
 * Usa los modelos (no SQL suelto), así respeta $fillable y los eventos.
 * El orden importa por las claves foráneas:
 *   primero se borran órdenes, después equipos y por último clientes;
 *   al crear, al revés.
 */
function cargarDatosDemo(bool $force = false): void
{
    require_once __DIR__ . '/../backend/bootstrap.php';

    if (Cliente::query()->count() > 0) {
        if (!$force) {
            echo "Ya existen datos. Se omite el seed (usá --force para recargarlo).\n";

            return;
        }

        // Borrado en orden inverso a las dependencias (FK).
        OrdenReparacion::query()->delete();
        Equipo::query()->delete();
        Cliente::query()->delete();
    }

    // --- Clientes de ejemplo -------------------------------------------------
    $maria = Cliente::create([
        'nombre' => 'María González',
        'email' => 'maria.gonzalez@example.com',
        'telefono' => '+54 11 5555-1234',
    ]);

    $carlos = Cliente::create([
        'nombre' => 'Carlos Ramírez',
        'email' => 'carlos.ramirez@example.com',
        'telefono' => '+54 11 5555-2345',
    ]);

    $lucia = Cliente::create([
        'nombre' => 'Lucía Fernández',
        'email' => 'lucia.fernandez@example.com',
        'telefono' => '+54 11 5555-3456',
    ]);

    $javier = Cliente::create([
        'nombre' => 'Javier Sosa',
        'email' => 'javier.sosa@example.com',
        'telefono' => '+54 11 5555-4567',
    ]);

    $sofia = Cliente::create([
        'nombre' => 'Sofía Peralta',
        'email' => 'sofia.peralta@example.com',
        'telefono' => '+54 11 5555-5678',
    ]);

    // --- Equipos de ejemplo --------------------------------------------------
    $notebook = Equipo::create([
        'cliente_id' => $maria->id,
        'tipo' => 'Notebook',
        'marca' => 'Lenovo',
        'modelo' => 'IdeaPad 3 15ALC6',
        'numero_serie' => 'LNV-IP3-2024-001',
    ]);

    $pc = Equipo::create([
        'cliente_id' => $carlos->id,
        'tipo' => 'PC de escritorio',
        'marca' => 'Armada',
        'modelo' => 'Ryzen 5 5600G / 16 GB',
        'numero_serie' => 'PC-CR-2023-114',
    ]);

    $impresora = Equipo::create([
        'cliente_id' => $lucia->id,
        'tipo' => 'Impresora',
        'marca' => 'HP',
        'modelo' => 'LaserJet Pro M404dn',
        'numero_serie' => 'HP-M404-77821',
    ]);

    $iphone = Equipo::create([
        'cliente_id' => $maria->id,
        'tipo' => 'Celular',
        'marca' => 'Apple',
        'modelo' => 'iPhone 12',
        'numero_serie' => 'APL-IP12-559013',
    ]);

    $tablet = Equipo::create([
        'cliente_id' => $javier->id,
        'tipo' => 'Tablet',
        'marca' => 'Samsung',
        'modelo' => 'Galaxy Tab S7',
        'numero_serie' => 'SAM-TABS7-88120',
    ]);

    $consola = Equipo::create([
        'cliente_id' => $sofia->id,
        'tipo' => 'Consola',
        'marca' => 'Sony',
        'modelo' => 'PlayStation 5',
        'numero_serie' => 'SON-PS5-004512',
    ]);

    /*
     * --- Órdenes de ejemplo -------------------------------------------------
     * Hay órdenes en los tres estados. Las finalizadas incluyen
     * fecha_finalizacion; las abiertas, no.
     */
    OrdenReparacion::create([
        'equipo_id' => $notebook->id,
        'fecha_ingreso' => date('Y-m-d', strtotime('-2 days')),
        'descripcion_problema' => 'No enciende. El cliente indica que dejó de funcionar luego de un corte de energía.',
        'diagnostico' => 'Fuente de alimentación dañada. Se solicitó repuesto.',
        'estado' => EstadoOrden::PENDIENTE,
    ]);

    OrdenReparacion::create([
        'equipo_id' => $pc->id,
        'fecha_ingreso' => date('Y-m-d', strtotime('-4 days')),
        'descripcion_problema' => 'Se reinicia solo al abrir juegos o aplicaciones exigentes.',
        'diagnostico' => 'Sobrecalentamiento del procesador por pasta térmica seca. Limpieza y cambio en curso.',
        'estado' => EstadoOrden::EN_PROCESO,
    ]);

    OrdenReparacion::create([
        'equipo_id' => $impresora->id,
        'fecha_ingreso' => date('Y-m-d', strtotime('-12 days')),
        'descripcion_problema' => 'Atasca papel de forma constante y deja marcas negras en las hojas.',
        'diagnostico' => 'Rodillo de arrastre desgastado y tóner con pérdida. Se reemplazaron ambas piezas.',
        'estado' => EstadoOrden::FINALIZADA,
        'fecha_finalizacion' => date('Y-m-d H:i:s', strtotime('-9 days 15:30')),
    ]);

    OrdenReparacion::create([
        'equipo_id' => $iphone->id,
        'fecha_ingreso' => date('Y-m-d', strtotime('-30 days')),
        'descripcion_problema' => 'Pantalla rota por caída. El táctil responde de forma intermitente.',
        'diagnostico' => 'Módulo de pantalla reemplazado. Equipo probado y entregado conforme.',
        'estado' => EstadoOrden::FINALIZADA,
        'fecha_finalizacion' => date('Y-m-d H:i:s', strtotime('-27 days 11:00')),
    ]);

    OrdenReparacion::create([
        'equipo_id' => $iphone->id,
        'fecha_ingreso' => date('Y-m-d', strtotime('-1 day')),
        'descripcion_problema' => 'La batería se agota muy rápido y el equipo se apaga con frío.',
        'diagnostico' => null,
        'estado' => EstadoOrden::PENDIENTE,
    ]);

    OrdenReparacion::create([
        'equipo_id' => $tablet->id,
        'fecha_ingreso' => date('Y-m-d', strtotime('-20 days')),
        'descripcion_problema' => 'El puerto de carga no hace contacto y la batería no carga.',
        'diagnostico' => 'Limpieza profunda del puerto y reemplazo del flex de carga. Funcionando correctamente.',
        'estado' => EstadoOrden::FINALIZADA,
        'fecha_finalizacion' => date('Y-m-d H:i:s', strtotime('-18 days 17:45')),
    ]);

    OrdenReparacion::create([
        'equipo_id' => $consola->id,
        'fecha_ingreso' => date('Y-m-d'),
        'descripcion_problema' => 'Se apaga sola a los pocos minutos de encender y el ventilador hace ruido.',
        'diagnostico' => 'Posible obstrucción en el sistema de refrigeración. Pendiente de desarme.',
        'estado' => EstadoOrden::PENDIENTE,
    ]);

    echo "Datos de demostración cargados: 5 clientes, 6 equipos y 7 órdenes.\n";
}
