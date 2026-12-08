# TechFix · Gestión de órdenes de reparación

Trabajo práctico final de **Programación 3** — Caso 07: servicio técnico.

Sistema web para administrar clientes, equipos recibidos y las órdenes de reparación asociadas. Incluye API REST en PHP con Eloquent ORM, base de datos MySQL/MariaDB y frontend en JavaScript vanilla consumiendo la API con `Fetch`.

---

## 1. Funcionalidades

- Registro, edición, búsqueda y consulta de **clientes**.
- Registro, edición, búsqueda y filtrado de **equipos** por cliente.
- Creación de **órdenes de reparación** con fecha de ingreso, problema, diagnóstico y estado.
- Consulta de órdenes **por cliente** y **por estado**.
- Actualización del **diagnóstico** y del **estado** de una orden.
- Panel con indicadores: clientes, equipos, órdenes abiertas, finalizadas y distribución por estado.
- Validación de datos en cliente y servidor, sanitización y respuestas JSON con códigos HTTP adecuados.
- Diseño responsive con navegación por hash, modales, notificaciones y estados de carga.

Estados disponibles:

| Valor | Etiqueta | ¿Cuenta como abierta? |
|---|---|---|
| `pendiente` | Pendiente | Sí |
| `en_proceso` | En proceso | Sí |
| `finalizada` | Finalizada | No (estado terminal) |

---

## 2. Arquitectura

Arquitectura **cliente-servidor monolítica**:

```text
Navegador
  └── HTML + CSS + JavaScript (Fetch)
        └── /api/*  →  Front controller PHP
                          ├── Router
                          ├── Controllers
                          ├── Services (reglas de negocio)
                          ├── Models (Eloquent ORM)
                          └── MySQL / MariaDB
```

- **Frontend**: `index.html`, `assets/css/styles.css`, `assets/js/api.js`, `assets/js/app.js`.
- **Backend**: `api/index.php` como front controller y `backend/src` con router, controladores, servicios, modelos, recursos, validadores y sanitizadores.
- **Persistencia**: MySQL/MariaDB mediante `illuminate/database` (Eloquent ORM).
- **Instalador**: `database/install.php` + `database/schema.sql` + `database/seed.php`.
- **Pruebas**: `tests/api_test.php` (integración HTTP).

### Estructura de carpetas

```text
servicio-tecnico/
├── index.html                 # Shell del frontend
├── router.php                 # Router para php -S (desarrollo)
├── .htaccess                  # Protege carpetas internas en Apache
├── assets/
│   ├── css/styles.css
│   └── js/
│       ├── api.js             # Cliente Fetch + ApiError
│       └── app.js             # Estado, vistas, formularios y validación
├── api/
│   ├── index.php              # Front controller REST
│   └── .htaccess              # Rewrite hacia index.php
├── backend/
│   ├── composer.json
│   ├── bootstrap.php          # Dotenv + Capsule + Eloquent
│   ├── config/database.php
│   ├── .env / .env.example
│   └── src/
│       ├── Controllers/       # Cliente, Equipo, Orden, Dashboard
│       ├── Services/          # Reglas de negocio y transacciones
│       ├── Models/            # Cliente, Equipo, OrdenReparacion
│       ├── Resources/         # Serialización JSON
│       ├── Support/           # Sanitizer, Validator, EstadoOrden, Logger
│       ├── Http/              # Request, Response, Router
│       └── Exceptions/        # HTTP 404/409/422/500
├── database/
│   ├── crear_base.sql         # Script SQL autónomo (base + tablas + trigger)
│   ├── schema.sql             # Tablas (usado por el instalador)
│   ├── install.php            # Instalador por línea de comandos
│   └── seed.php               # Datos de demostración
├── tests/api_test.php
└── docs/
    ├── API.md
    └── DER.md
```

---

## 3. Puesta en marcha

### Requisitos

- PHP **8.1 o superior** con extensiones `pdo_mysql`, `mbstring` y `curl`.
- Composer.
- MySQL 8 o MariaDB 10.4+ (incluido en XAMPP).
- Apache con `mod_rewrite` o el servidor embebido de PHP.

### Instalación rápida (servidor embebido)

Desde `C:\xampp\htdocs\servicio-tecnico`:

```bash
cd backend
composer install
cd ..

php database/install.php --fresh --seed
php -S localhost:8080 router.php
```

Abrir: **http://localhost:8080/**

El instalador crea la base `servicio_tecnico_db`, las tablas, el trigger de protección y datos de demostración (5 clientes, 6 equipos y 7 órdenes).

### Script SQL de creación de la base de datos

Además del instalador en PHP, el proyecto incluye **`database/crear_base.sql`**: un script SQL autónomo que crea la base `servicio_tecnico_db`, las tres tablas, los índices, las claves foráneas y el trigger de protección.

Se puede ejecutar con el cliente `mysql`:

```bash
mysql -u root -p < database/crear_base.sql
```

O pegar su contenido completo en la pestaña **SQL** de phpMyAdmin.

Después, para cargar los datos de demostración:

```bash
php database/install.php --seed
```

> `php database/install.php` es la vía recomendada porque crea todo y carga la demo en un solo paso. El script `crear_base.sql` permite crear la estructura manualmente o revisarla como parte de la entrega.

### Instalación con Apache / XAMPP

1. Copiar el proyecto en `C:\xampp\htdocs\servicio-tecnico`.
2. Iniciar **Apache** y **MySQL** desde el panel de XAMPP.
3. Ejecutar una vez:

```bash
php database/install.php --fresh --seed
```

4. Abrir **http://localhost/servicio-tecnico/**.

> Si la API devuelve 404, verificar que `mod_rewrite` esté activo y que `AllowOverride All` esté configurado para `htdocs`. El archivo `api/.htaccess` redirige las peticiones a `api/index.php`.

### Configuración

Las credenciales se leen de `backend/.env`:

```env
APP_ENV=development
APP_DEBUG=true
APP_TIMEZONE=America/Argentina/Buenos_Aires

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=servicio_tecnico_db
DB_USERNAME=root
DB_PASSWORD=
```

Si se modifica la base o el usuario, actualizar `.env` y volver a ejecutar el instalador.

### Opciones del instalador

```bash
php database/install.php --fresh --seed   # borra y recrea todo + datos demo
php database/install.php --seed           # crea tablas si faltan + datos demo
php database/install.php --fresh          # base vacía, sin datos demo
```

### Pruebas

Con el servidor levantado:

```bash
php tests/api_test.php
# o indicando otra URL:
php tests/api_test.php http://localhost:8080/api
```

Las pruebas crean datos propios. Para dejar la demo limpia:

```bash
php database/install.php --fresh --seed
```

---

## 4. Modelo de datos

### `clientes`

| Campo | Tipo | Restricciones |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK, autoincremental |
| `nombre` | VARCHAR(120) | obligatorio |
| `email` | VARCHAR(150) | obligatorio, único |
| `telefono` | VARCHAR(30) | obligatorio |
| `created_at`, `updated_at` | DATETIME | timestamps de Eloquent |

### `equipos`

| Campo | Tipo | Restricciones |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `cliente_id` | BIGINT UNSIGNED | FK → `clientes.id`, `ON DELETE RESTRICT` |
| `tipo` | VARCHAR(50) | obligatorio |
| `marca` | VARCHAR(80) | obligatorio |
| `modelo` | VARCHAR(80) | obligatorio |
| `numero_serie` | VARCHAR(100) | obligatorio, único |

### `ordenes_reparacion`

| Campo | Tipo | Restricciones |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `equipo_id` | BIGINT UNSIGNED | FK → `equipos.id`, `ON DELETE RESTRICT` |
| `fecha_ingreso` | DATE | obligatoria, no futura |
| `descripcion_problema` | TEXT | obligatoria, 10–2000 caracteres |
| `diagnostico` | TEXT | opcional, hasta 2000 caracteres |
| `estado` | ENUM | `pendiente`, `en_proceso`, `finalizada` |
| `fecha_finalizacion` | DATETIME | se completa al finalizar |
| `orden_abierta` | TINYINT generada | `1` si está abierta, `NULL` si finalizó |

Relaciones Eloquent:

- `Cliente` **1 → N** `Equipo`.
- `Equipo` **1 → N** `OrdenReparacion`.
- `Cliente` **1 → N** `OrdenReparacion` mediante `hasManyThrough`.
- `Equipo` **1 → 1** orden abierta (`ordenAbierta`).

El diagrama está en [`docs/DER.md`](docs/DER.md).

---

## 5. Reglas de negocio (garantizadas en el servidor)

### Regla 1 · No crear órdenes para equipos inexistentes

- Validación `exists` sobre `equipos.id` en `OrdenService`.
- Verificación dentro de la transacción con `lockForUpdate()`.
- Restricción `FOREIGN KEY` en la base de datos.
- Respuesta: **HTTP 422** con error en `equipo_id`.

### Regla 2 · Un equipo no puede tener más de una orden abierta

- `OrdenService::create()` ejecuta una transacción y bloquea la fila del equipo con `lockForUpdate()`.
- Verifica que no exista otra orden en estado `pendiente` o `en_proceso`.
- La tabla incluye una columna generada `orden_abierta` y el índice único `(equipo_id, orden_abierta)`. Al finalizar, la columna pasa a `NULL` y MySQL permite varias órdenes finalizadas del mismo equipo.
- Si dos peticiones compiten, el índice único actúa como salvaguarda final y el error 1062 se transforma en **HTTP 409**.
- Respuesta: **HTTP 409** con error en `equipo_id`.

### Regla 3 · Una orden finalizada no puede volver a estado abierto

Se protege en tres capas:

1. **Servicio**: `OrdenService::update()` rechaza la transición desde `finalizada`.
2. **Modelo**: evento `updating` de Eloquent lanza `ConflictException` si se intenta reabrir.
3. **Base de datos**: trigger `trg_orden_finalizada_no_reabrir` con `SIGNAL SQLSTATE '45000'`.

Respuesta: **HTTP 409** con error en `estado`.

> Se permite corregir el diagnóstico de una orden finalizada, pero no modificar su estado.

### Transiciones permitidas

```text
pendiente  → en_proceso → finalizada
     ↘__________↗
     (también se puede finalizar directamente)

finalizada → (ningún estado)
```

---

## 6. API REST

Base URL local: `http://localhost:8080/api`

Formato general de respuesta exitosa:

```json
{
  "success": true,
  "message": "Clientes obtenidos correctamente.",
  "data": []
}
```

Formato de error:

```json
{
  "success": false,
  "message": "Los datos enviados no son válidos.",
  "errors": {
    "email": ["El email ya está registrado."]
  }
}
```

### Endpoints

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/health` | Estado del servicio y de la base |
| `GET` | `/estadisticas` | Indicadores y órdenes recientes |
| `GET` | `/estados` | Estados disponibles |
| `GET` | `/clientes?search=` | Lista/busca clientes |
| `POST` | `/clientes` | Crea un cliente |
| `GET` | `/clientes/{id}` | Cliente + equipos |
| `PUT/PATCH` | `/clientes/{id}` | Actualiza un cliente |
| `DELETE` | `/clientes/{id}` | Elimina si no tiene equipos |
| `GET` | `/equipos?search=&cliente_id=&disponible=1` | Lista/filtra equipos |
| `POST` | `/equipos` | Crea un equipo |
| `GET` | `/equipos/{id}` | Equipo + historial de órdenes |
| `PUT/PATCH` | `/equipos/{id}` | Actualiza un equipo |
| `DELETE` | `/equipos/{id}` | Elimina si no tiene órdenes |
| `GET` | `/ordenes?search=&estado=&cliente_id=&cliente=&abiertas=1` | Lista/filtra órdenes |
| `POST` | `/ordenes` | Crea una orden |
| `GET` | `/ordenes/{id}` | Detalle de una orden |
| `PUT/PATCH` | `/ordenes/{id}` | Actualiza diagnóstico y estado |

### Códigos HTTP utilizados

| Código | Uso |
|---|---|
| `200` | Consulta o actualización correcta |
| `201` | Recurso creado |
| `400` | JSON mal formado |
| `404` | Ruta o recurso inexistente |
| `405` | Método HTTP no permitido |
| `409` | Conflicto con una regla de negocio |
| `422` | Error de validación de datos |
| `500` | Error interno (se registra en `backend/storage/logs/app.log`) |

La documentación detallada con cuerpos de ejemplo está en [`docs/API.md`](docs/API.md).

---

## 7. Validación y sanitización

### Cliente (JavaScript)

- Validación antes de enviar: campos obligatorios, formato de email, teléfono, longitudes, fecha no futura y descripción mínima.
- Mensajes de error por campo, foco en el primer campo inválido y bloqueo del envío.
- Los errores de validación del servidor se muestran en los campos correspondientes.
- Todos los datos dinámicos se insertan con `escapeHtml()` o `textContent` para evitar XSS.

### Servidor (PHP)

- `App\Support\Sanitizer`: `trim`, eliminación de etiquetas HTML, remoción de caracteres de control, normalización de espacios, email a minúsculas y limpieza de teléfonos.
- `App\Support\Validator`: obligatoriedad, longitudes, email, teléfono, enteros, fechas, pertenencia a un conjunto, existencia y unicidad.
- Eloquent/Query Builder con *prepared statements*: previene inyección SQL.
- `fillable` en los modelos: previene asignación masiva de campos no permitidos.
- Límites de longitud y validación de tipos antes de persistir.
- Errores internos registrados en `backend/storage/logs/app.log`; al cliente se le devuelve un mensaje genérico.

---

## 8. Frontend

- JavaScript vanilla, sin frameworks ni dependencias externas.
- `Fetch` centralizado en `assets/js/api.js`; clase `ApiError` con `status` y `errors`.
- Navegación SPA por hash: `#/panel`, `#/clientes`, `#/equipos`, `#/ordenes`.
- Panel con tarjetas, gráfico de dona por estado y últimas órdenes.
- Tablas con búsqueda, filtros por cliente/estado y acciones contextuales.
- Formularios en modales nativos `<dialog>`, con validación y estados de carga.
- Manejo de errores HTTP: mensajes por campo, alertas y notificaciones tipo *toast*.
- Diseño responsive (sidebar off-canvas en móvil, tablas con scroll horizontal).

---

## 9. Pruebas realizadas

`tests/api_test.php` cubre **54 verificaciones**:

- Salud de la API y listados iniciales.
- Validación y sanitización de clientes (incluido intento de XSS).
- Email y número de serie duplicados.
- Cliente inexistente al crear equipos.
- Regla 1: orden con equipo inexistente → 422.
- Regla 2: segunda orden abierta → 409.
- Regla 3: reapertura de orden finalizada → 409.
- Actualización de diagnóstico y estado.
- Filtros por cliente y estado.
- Equipos disponibles.
- Eliminación bloqueada por integridad referencial.
- Rutas inexistentes (404), métodos no permitidos (405) y JSON inválido (400).

También se verificaron directamente en la base:

- El índice único impide insertar dos órdenes abiertas para el mismo equipo.
- El trigger impide reabrir una orden finalizada incluso fuera de la API.

Resultado de la última ejecución: **54/54 pruebas correctas**.

---

## 10. Decisiones de diseño

- **“Orden abierta”** = estado `pendiente` o `en_proceso`. Al finalizar deja de contar como abierta.
- **`finalizada` es terminal**: no se reabre; solo se permite corregir el diagnóstico.
- No se expone eliminación de órdenes: se conserva el historial de reparaciones.
- Se permite crear una nueva orden para un equipo que ya tiene órdenes finalizadas (nuevo ingreso al taller).
- No se implementó autenticación porque la consigna no la requiere; el foco está en las reglas de negocio y el CRUD de las entidades.
- La API es *stateless* y responde siempre JSON, incluso en errores.

---

## 11. Datos de la entrega

- **Materia**: Programación 3
- **Caso**: 07 — Gestión de órdenes de reparación
- **Alumno/a**: PRETZ JULIAN MAXIMILIANO
- **Legajo**: 18385
- **Fecha de entrega**: 08/12/2026

---

## 12. Enlaces útiles

- Documentación de la API: [`docs/API.md`](docs/API.md)
- Diagrama entidad-relación: [`docs/DER.md`](docs/DER.md)
- Esquema SQL: [`database/schema.sql`](database/schema.sql)
