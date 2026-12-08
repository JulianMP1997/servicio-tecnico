# API REST · TechFix

Base URL local:

```text
http://localhost:8080/api
```

Con Apache/XAMPP en un subdirectorio:

```text
http://localhost/servicio-tecnico/api
```

Todas las peticiones y respuestas usan `application/json; charset=utf-8`.

---

## Formato de respuestas

### Éxito

```json
{
  "success": true,
  "message": "Clientes obtenidos correctamente.",
  "data": []
}
```

### Error de validación

```json
{
  "success": false,
  "message": "Los datos enviados no son válidos.",
  "errors": {
    "nombre": ["El campo nombre es obligatorio."],
    "email": ["El email ya está registrado."]
  }
}
```

### Conflicto de regla de negocio

```json
{
  "success": false,
  "message": "El equipo ya tiene una orden de reparación abierta.",
  "errors": {
    "equipo_id": ["Debe finalizar la orden vigente antes de crear una nueva."]
  }
}
```

---

## Salud

### `GET /health`

Verifica que la API y la conexión a la base estén disponibles.

**Respuesta `200`**

```json
{
  "success": true,
  "message": "Servicio disponible.",
  "data": {
    "aplicacion": "Servicio Técnico",
    "estado": "ok",
    "base_de_datos": "servicio_tecnico_db",
    "fecha_hora": "2026-12-02T14:18:14-03:00"
  }
}
```

---

## Estados

### `GET /estados`

**Respuesta `200`**

```json
{
  "success": true,
  "message": "Estados disponibles.",
  "data": [
    { "valor": "pendiente", "label": "Pendiente", "abierto": true },
    { "valor": "en_proceso", "label": "En proceso", "abierto": true },
    { "valor": "finalizada", "label": "Finalizada", "abierto": false }
  ]
}
```

---

## Estadísticas

### `GET /estadisticas`

Devuelve los indicadores del panel y las últimas seis órdenes.

**Respuesta `200`**

```json
{
  "success": true,
  "message": "Resumen obtenido correctamente.",
  "data": {
    "clientes": 5,
    "equipos": 6,
    "ordenes_total": 7,
    "ordenes_abiertas": 4,
    "ordenes_finalizadas": 3,
    "equipos_con_orden_abierta": 4,
    "por_estado": [
      { "estado": "pendiente", "label": "Pendiente", "total": 3 },
      { "estado": "en_proceso", "label": "En proceso", "total": 1 },
      { "estado": "finalizada", "label": "Finalizada", "total": 3 }
    ],
    "recientes": []
  }
}
```

---

## Clientes

### `GET /clientes`

Parámetros opcionales:

| Parámetro | Tipo | Descripción |
|---|---|---|
| `search` | string | Busca por nombre, email o teléfono |

**Respuesta `200`**

```json
{
  "success": true,
  "message": "Clientes obtenidos correctamente.",
  "data": [
    {
      "id": 1,
      "nombre": "María González",
      "email": "maria.gonzalez@example.com",
      "telefono": "+54 11 5555-1234",
      "equipos_count": 2,
      "ordenes_abiertas_count": 2,
      "created_at": "2026-12-02T14:17:18-03:00",
      "updated_at": "2026-12-02T14:17:18-03:00"
    }
  ]
}
```

### `POST /clientes`

**Cuerpo**

```json
{
  "nombre": "María González",
  "email": "maria.gonzalez@example.com",
  "telefono": "+54 11 5555-1234"
}
```

Reglas:

- `nombre`: obligatorio, 2–120 caracteres.
- `email`: obligatorio, formato válido, único.
- `telefono`: obligatorio, mínimo 6 dígitos, caracteres permitidos `0-9 + ( ) - espacios`.

**Respuesta `201`** con el cliente creado.

**Errores**

- `422`: datos inválidos o email duplicado.

### `GET /clientes/{id}`

Devuelve el cliente y sus equipos (cada uno con su orden abierta, si existe).

### `PUT /clientes/{id}` · `PATCH /clientes/{id}`

Permite actualizar uno o más campos. Se validan las mismas reglas y la unicidad del email excluyendo el propio cliente.

### `DELETE /clientes/{id}`

**Respuesta `200`** si se elimina.

**Error `409`** si el cliente tiene equipos registrados.

---

## Equipos

### `GET /equipos`

Parámetros opcionales:

| Parámetro | Tipo | Descripción |
|---|---|---|
| `search` | string | Busca por tipo, marca, modelo, serie o cliente |
| `cliente_id` | integer | Filtra por cliente |
| `disponible` | `1` | Solo equipos sin orden abierta |

**Respuesta `200`**

```json
{
  "success": true,
  "message": "Equipos obtenidos correctamente.",
  "data": [
    {
      "id": 3,
      "cliente_id": 3,
      "tipo": "Impresora",
      "marca": "HP",
      "modelo": "LaserJet Pro M404dn",
      "numero_serie": "HP-M404-77821",
      "cliente": {
        "id": 3,
        "nombre": "Lucía Fernández",
        "email": "lucia.fernandez@example.com",
        "telefono": "+54 11 5555-3456"
      },
      "orden_abierta": null,
      "ordenes_count": 1,
      "created_at": "2026-12-02T14:17:18-03:00",
      "updated_at": "2026-12-02T14:17:18-03:00"
    }
  ]
}
```

### `POST /equipos`

**Cuerpo**

```json
{
  "cliente_id": 1,
  "tipo": "Notebook",
  "marca": "Lenovo",
  "modelo": "IdeaPad 3 15ALC6",
  "numero_serie": "LNV-IP3-2024-001"
}
```

Reglas:

- `cliente_id`: obligatorio y debe existir.
- `tipo`: obligatorio, 2–50 caracteres.
- `marca` y `modelo`: obligatorios, hasta 80 caracteres.
- `numero_serie`: obligatorio, 2–100 caracteres, único.

**Respuesta `201`** con el equipo creado.

### `GET /equipos/{id}`

Devuelve el equipo, su cliente y el historial de órdenes.

### `PUT /equipos/{id}` · `PATCH /equipos/{id}`

Actualiza los campos enviados. La serie se valida como única excluyendo el propio equipo.

### `DELETE /equipos/{id}`

**Error `409`** si el equipo tiene órdenes asociadas (se conserva el historial).

---

## Órdenes de reparación

### `GET /ordenes`

Parámetros opcionales:

| Parámetro | Tipo | Descripción |
|---|---|---|
| `search` | string | Busca por problema, diagnóstico, equipo, serie o cliente |
| `estado` | enum | `pendiente`, `en_proceso` o `finalizada` |
| `cliente_id` | integer | Filtra por cliente propietario del equipo |
| `cliente` | string | Filtra por nombre de cliente (búsqueda parcial, sin distinguir mayúsculas) |
| `abiertas` | `1` | Solo órdenes abiertas |

**Respuesta `200`**

```json
{
  "success": true,
  "message": "Órdenes de reparación obtenidas correctamente.",
  "data": [
    {
      "id": 8,
      "codigo": "ORD-0008",
      "equipo_id": 5,
      "fecha_ingreso": "2026-12-02",
      "descripcion_problema": "El puerto de carga no hace contacto.",
      "diagnostico": "Pendiente de revisión.",
      "estado": "pendiente",
      "estado_label": "Pendiente",
      "fecha_finalizacion": null,
      "equipo": {
        "id": 5,
        "tipo": "Tablet",
        "marca": "Samsung",
        "modelo": "Galaxy Tab S7",
        "numero_serie": "SAM-TABS7-88120"
      },
      "cliente": {
        "id": 4,
        "nombre": "Javier Sosa",
        "email": "javier.sosa@example.com",
        "telefono": "+54 11 5555-4567"
      },
      "created_at": "2026-12-02T14:17:18-03:00",
      "updated_at": "2026-12-02T14:17:18-03:00"
    }
  ]
}
```

Si `estado` no es válido, responde `422`.

### `POST /ordenes`

**Cuerpo**

```json
{
  "equipo_id": 5,
  "fecha_ingreso": "2026-12-02",
  "descripcion_problema": "El puerto de carga no hace contacto y la batería no carga.",
  "diagnostico": "Pendiente de revisión.",
  "estado": "pendiente"
}
```

Reglas:

- `equipo_id`: obligatorio y debe existir → si no, `422`.
- `fecha_ingreso`: obligatoria, formato `AAAA-MM-DD`, no futura.
- `descripcion_problema`: obligatoria, 10–2000 caracteres.
- `diagnostico`: opcional, hasta 2000 caracteres.
- `estado`: opcional; por defecto `pendiente`. No se permite crear directamente como `finalizada`.
- **Regla 2**: si el equipo ya tiene una orden `pendiente` o `en_proceso`, responde `409`.

**Respuesta `201`** con la orden creada.

### `GET /ordenes/{id}`

**Respuesta `200`** con el detalle completo.

**Error `404`** si no existe.

### `PUT /ordenes/{id}` · `PATCH /ordenes/{id}`

Permite actualizar:

```json
{
  "diagnostico": "Fuente de alimentación reemplazada.",
  "estado": "finalizada"
}
```

Reglas:

- `estado` debe ser `pendiente`, `en_proceso` o `finalizada`.
- Al pasar a `finalizada` se completa `fecha_finalizacion`.
- **Regla 3**: si la orden ya está `finalizada`, cualquier intento de volver a `pendiente` o `en_proceso` responde `409`.
- Se permite corregir el `diagnostico` de una orden finalizada sin cambiar el estado.
- No se permite reabrir una orden finalizada.

---

## Ejemplos con cURL

```bash
# Listar clientes
curl http://localhost:8080/api/clientes

# Crear un cliente
curl -X POST http://localhost:8080/api/clientes \
  -H "Content-Type: application/json" \
  -d '{"nombre":"Ana Pérez","email":"ana@example.com","telefono":"+54 11 5555-0000"}'

# Crear una orden
curl -X POST http://localhost:8080/api/ordenes \
  -H "Content-Type: application/json" \
  -d '{"equipo_id":5,"fecha_ingreso":"2026-12-02","descripcion_problema":"No enciende luego de un corte de luz."}'

# Actualizar estado y diagnóstico
curl -X PATCH http://localhost:8080/api/ordenes/1 \
  -H "Content-Type: application/json" \
  -d '{"diagnostico":"Fuente reemplazada.","estado":"finalizada"}'

# Consultar órdenes por cliente y estado
curl "http://localhost:8080/api/ordenes?cliente_id=1&estado=pendiente"
```

> En PowerShell, usar `curl.exe` con un archivo JSON o `Invoke-RestMethod` para evitar problemas de comillas.
