# Modelo entidad-relación

```mermaid
erDiagram
    CLIENTES ||--o{ EQUIPOS : "posee"
    EQUIPOS ||--o{ ORDENES_REPARACION : "recibe"

    CLIENTES {
        bigint id PK
        varchar nombre
        varchar email UK
        varchar telefono
        datetime created_at
        datetime updated_at
    }

    EQUIPOS {
        bigint id PK
        bigint cliente_id FK
        varchar tipo
        varchar marca
        varchar modelo
        varchar numero_serie UK
        datetime created_at
        datetime updated_at
    }

    ORDENES_REPARACION {
        bigint id PK
        bigint equipo_id FK
        date fecha_ingreso
        text descripcion_problema
        text diagnostico
        enum estado
        datetime fecha_finalizacion
        tinyint orden_abierta "generada"
        datetime created_at
        datetime updated_at
    }
```

## Relaciones

| Relación | Cardinalidad | Implementación Eloquent |
|---|---|---|
| Cliente → Equipos | 1 a N | `Cliente::equipos()` |
| Equipo → Órdenes | 1 a N | `Equipo::ordenes()` |
| Cliente → Órdenes | 1 a N (through) | `Cliente::ordenes()` |
| Equipo → Orden abierta | 1 a 1 (condicional) | `Equipo::ordenAbierta()` |

## Restricciones e índices relevantes

### `clientes`

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_clientes_email (email)`
- `KEY idx_clientes_nombre (nombre)`

### `equipos`

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_equipos_numero_serie (numero_serie)`
- `KEY idx_equipos_cliente (cliente_id)`
- `FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE RESTRICT`

### `ordenes_reparacion`

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_orden_abierta_por_equipo (equipo_id, orden_abierta)`
- `KEY idx_ordenes_equipo (equipo_id)`
- `KEY idx_ordenes_estado (estado)`
- `KEY idx_ordenes_fecha_ingreso (fecha_ingreso)`
- `FOREIGN KEY (equipo_id) REFERENCES equipos(id) ON DELETE RESTRICT`

## Columna generada `orden_abierta`

```sql
orden_abierta TINYINT(1) GENERATED ALWAYS AS (
    CASE WHEN estado = 'finalizada' THEN NULL ELSE 1 END
) STORED
```

Comportamiento:

| Estado de la orden | `orden_abierta` |
|---|---|
| `pendiente` | `1` |
| `en_proceso` | `1` |
| `finalizada` | `NULL` |

El índice único `(equipo_id, orden_abierta)` permite:

- Muchas órdenes **finalizadas** para el mismo equipo (`NULL` no colisiona en un índice único).
- **Una sola orden abierta** por equipo (valor `1` único por `equipo_id`).

Esta es la garantía a nivel de base de datos de la regla 2, incluso ante peticiones concurrentes.

## Trigger de protección

```sql
CREATE TRIGGER trg_orden_finalizada_no_reabrir
BEFORE UPDATE ON ordenes_reparacion
FOR EACH ROW
BEGIN
    IF OLD.estado = 'finalizada' AND NEW.estado <> 'finalizada' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Una orden finalizada no puede volver a un estado abierto.';
    END IF;
END
```

Garantiza la regla 3 incluso si se intenta modificar el estado por fuera de la API.

## Diagrama de estados

```text
        ┌────────────┐
        │ pendiente  │
        └─────┬──────┘
              │
              ▼
        ┌────────────┐
        │ en_proceso │
        └─────┬──────┘
              │
              ▼
        ┌────────────┐
        │ finalizada │  ← estado terminal
        └────────────┘
```

Se permite también pasar directamente de `pendiente` a `finalizada`. No se permite salir de `finalizada`.
