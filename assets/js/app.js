'use strict';

/* =====================================================================
   TechFix · Lógica del frontend (SPA sin framework)
   =====================================================================

   MAPA DEL ARCHIVO (todo está en este único archivo, en este orden):

     1. Constantes y estado ....... ESTADOS, ROUTE_META, state
     2. Utilidades ................ $, escapeHtml, fechas, badges
     3. Feedback ................. toast, alertas, estados de tabla
     4. Formularios .............. errores por campo, loading, validaciones
     5. Diálogos ................. abrir/cerrar y precargar modales
     6. Selects .................. combos de cliente y equipo
     7. Carga de datos ........... llamadas a la API (load...)
     8. Render ................... dibujan las tablas y el panel
     9. Navegación ............... rutas por hash (#/panel, #/clientes...)
    10. Envíos ................... submit de cada formulario
    11. Eventos .................. bindEvents(): clicks, inputs, submits
    12. Inicio ................... init(): arranque de la aplicación

   CÓMO AGREGAR UNA ACCIÓN POR FILA (ej. Eliminar):
     a) Agregar el <button data-action="mi-accion" data-id="..."> en el
        render de la tabla correspondiente (renderClientes/Equipos/Ordenes).
     b) Escuchar el click en bindEvents(), dentro del listener del tbody:
        if (button.dataset.action === 'mi-accion') { miFuncion(id); }
     c) Crear la función async que llama a la API y recarga:
        await api.delete(...); await loadCatalogs(false); await loadRoute(state.route);
     d) Manejar el error con un toast (y mirar error.status si es 409).

   CÓMO AGREGAR UN CAMPO A UN FORMULARIO:
     index.html (input + data-error-for) -> open...Dialog (precargar) ->
     submit... (leer y enviar) -> validate... (regla local) -> backend.
   ===================================================================== */

/*
 * Catálogo visual de estados.
 * `badge` es la clase CSS y `color` se usa en el gráfico de torta.
 * Debe coincidir con App\Support\EstadoOrden del backend.
 */
const ESTADOS = {
  pendiente: { label: 'Pendiente', badge: 'badge-pendiente', color: '#f59e0b' },
  en_proceso: { label: 'En proceso', badge: 'badge-en_proceso', color: '#0ea5e9' },
  finalizada: { label: 'Finalizada', badge: 'badge-finalizada', color: '#10b981' },
};

/*
 * Metadatos de cada vista: título, bajada y subtítulo.
 * La clave coincide con la ruta del hash (#/panel, #/clientes, ...).
 */
const ROUTE_META = {
  panel: {
    title: 'Panel general',
    eyebrow: 'Servicio técnico',
    subtitle: 'Resumen de la actividad del taller.',
  },
  clientes: {
    title: 'Clientes',
    eyebrow: 'Cartera',
    subtitle: 'Registrá y consultá los datos de contacto de tus clientes.',
  },
  equipos: {
    title: 'Equipos',
    eyebrow: 'Inventario',
    subtitle: 'Equipos recibidos y asociados a cada cliente.',
  },
  ordenes: {
    title: 'Órdenes de reparación',
    eyebrow: 'Operación',
    subtitle: 'Seguimiento de diagnósticos, estados y reparaciones.',
  },
};

/*
 * Estado en memoria de la SPA.
 *
 * No hay store global: este objeto es la única fuente de verdad.
 * - catalogs: listas completas para los <select>.
 * - clientes/equipos/ordenes: datos de la vista actual (pueden estar filtrados).
 * - seq: contadores para descartar respuestas viejas (ver loadClientes).
 */
const state = {
  route: 'panel',
  catalogs: { clientes: [], equipos: [] },
  clientes: [],
  equipos: [],
  ordenes: [],
  stats: null,
  gestionOrden: null,
  seq: { clientes: 0, equipos: 0, ordenes: 0, panel: 0 },
};

/* ============================== Utilidades ============================== */

// Atajos de selección: $('.clase') y $$('.clase') (todos).
const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));

/**
 * Escapa texto antes de inyectarlo con innerHTML.
 * Es la defensa contra XSS: todo dato que venga de la API pasa por acá.
 */
function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, (character) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
  }[character]));
}

/**
 * Retrasa la ejecución hasta que el usuario deja de escribir.
 * Se usa en los buscadores para no disparar una petición por tecla.
 */
function debounce(callback, wait = 280) {
  let timer = null;

  return (...args) => {
    window.clearTimeout(timer);
    timer = window.setTimeout(() => callback(...args), wait);
  };
}

/** Fecha de hoy en formato AAAA-MM-DD, respetando la zona horaria local. */
function todayISO() {
  const now = new Date();
  const local = new Date(now.getTime() - now.getTimezoneOffset() * 60000);

  return local.toISOString().slice(0, 10);
}

/**
 * Convierte 'AAAA-MM-DD' en Date local.
 * Se arma con new Date(año, mes, día) para evitar el desfase de zona
 * que produce new Date('AAAA-MM-DD') (lo interpreta como UTC).
 */
function parseDateOnly(value) {
  if (!value) {
    return null;
  }

  const [year, month, day] = String(value).slice(0, 10).split('-').map(Number);

  if (!year || !month || !day) {
    return null;
  }

  const date = new Date(year, month - 1, day);

  return Number.isNaN(date.getTime()) ? null : date;
}

/** Fecha corta para tablas: "10 dic 2026". */
function formatDate(value) {
  const date = parseDateOnly(value);

  if (!date) {
    return '—';
  }

  return new Intl.DateTimeFormat('es-AR', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  }).format(date).replace('.', '');
}

/** Fecha y hora para el detalle de una orden finalizada. */
function formatDateTime(value) {
  if (!value) {
    return '—';
  }

  const date = new Date(value);

  if (Number.isNaN(date.getTime())) {
    return '—';
  }

  return new Intl.DateTimeFormat('es-AR', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date);
}

function formatNumber(value) {
  return new Intl.NumberFormat('es-AR').format(Number(value) || 0);
}

/** Iniciales para el avatar: "María González" -> "MG". */
function initials(name) {
  const parts = String(name || '').trim().split(/\s+/).filter(Boolean);

  return ((parts[0]?.[0] || '') + (parts[1]?.[0] || '')).toUpperCase() || '?';
}

/** Devuelve el <span class="badge"> del estado, con color según ESTADOS. */
function estadoBadge(estado) {
  const meta = ESTADOS[estado] || { label: estado || '—', badge: 'badge-neutral' };

  return `<span class="badge ${meta.badge}">${escapeHtml(meta.label)}</span>`;
}

/** Recorta textos largos (diagnósticos) para que no rompan la tabla. */
function truncate(value, max = 110) {
  const text = String(value || '').trim();

  return text.length > max ? `${text.slice(0, max).trim()}…` : text;
}

/* ============================== Feedback ============================== */

/** Pinta el indicador de conexión del encabezado (online/offline/conectando). */
function setConnection(status, text = null) {
  const dot = $('#connection-dot');
  const label = $('#connection-text');

  dot.classList.remove('online', 'offline');

  if (status === 'online') {
    dot.classList.add('online');
    label.textContent = text || 'API conectada';
  } else if (status === 'offline') {
    dot.classList.add('offline');
    label.textContent = text || 'Sin conexión con la API';
  } else {
    label.textContent = text || 'Conectando…';
  }
}

/**
 * Notificación flotante.
 * @param {string} message texto a mostrar
 * @param {'success'|'error'|'warning'|'info'} type color e ícono
 */
function toast(message, type = 'info', title = null) {
  const container = $('#toast-container');
  const titles = {
    success: 'Operación realizada',
    error: 'No se pudo completar',
    warning: 'Atención',
    info: 'Información',
  };
  const icons = { success: '✓', error: '!', warning: '!', info: 'i' };

  const element = document.createElement('div');
  element.className = `toast toast-${type}`;
  element.innerHTML = `
    <span class="toast-icon">${icons[type] || 'i'}</span>
    <div class="toast-body">
      <strong>${escapeHtml(title || titles[type] || titles.info)}</strong>
      <span>${escapeHtml(message)}</span>
    </div>
    <button class="toast-close" type="button" aria-label="Cerrar notificación">×</button>
  `;

  const remove = () => {
    if (!element.isConnected) {
      return;
    }

    element.classList.add('leaving');
    window.setTimeout(() => element.remove(), 220);
  };

  $('.toast-close', element).addEventListener('click', remove);
  container.appendChild(element);
  window.setTimeout(remove, 4800);
}

/** Alerta general arriba del contenido (errores de carga del panel). */
function showGlobalError(message) {
  const alert = $('#global-alert');
  alert.textContent = message;
  alert.className = 'alert alert-error';
  alert.classList.remove('hidden');
}

/** Oculta la alerta general cuando la carga vuelve a funcionar. */
function hideGlobalError() {
  const alert = $('#global-alert');
  alert.classList.add('hidden');
  alert.textContent = '';
}

/**
 * Muestra una fila de "Cargando..." dentro de una tabla.
 * @param {string} selector tbody destino, ej. '#clientes-body'
 * @param {number} colspan columnas de la tabla
 */
function setTableLoading(selector, colspan, text) {
  const body = $(selector);

  if (!body) {
    return;
  }

  body.innerHTML = `
    <tr>
      <td colspan="${colspan}" class="loading-cell">
        <span class="spinner dark"></span> ${escapeHtml(text)}
      </td>
    </tr>
  `;
}

/** Muestra un estado de error dentro de una tabla (falló la API). */
function setTableError(selector, colspan, message) {
  const body = $(selector);

  if (!body) {
    return;
  }

  body.innerHTML = `
    <tr>
      <td colspan="${colspan}" class="empty-cell">
        <div class="empty-state">
          <strong>No se pudieron cargar los datos</strong>
          <span>${escapeHtml(message)}</span>
        </div>
      </td>
    </tr>
  `;
}

/** Fila de tabla vacía, con título y explicación. */
function emptyRow(colspan, title, subtitle) {
  return `
    <tr>
      <td colspan="${colspan}" class="empty-cell">
        <div class="empty-state">
          <strong>${escapeHtml(title)}</strong>
          <span>${escapeHtml(subtitle)}</span>
        </div>
      </td>
    </tr>
  `;
}

/* ============================== Formularios ============================== */

/**
 * Limpia los mensajes de error de un formulario.
 * Los errores por campo se pintan en elementos [data-error-for="campo"].
 */
function clearFormErrors(form) {
  $$('.field-error', form).forEach((element) => {
    element.textContent = '';
  });

  $$('.invalid', form).forEach((element) => {
    element.classList.remove('invalid');
  });

  const alert = $('.form-alert', form);

  if (alert) {
    alert.textContent = '';
    alert.classList.add('hidden');
  }
}

/**
 * Pinta los errores por campo que devuelve la API (422).
 * También marca el input como .invalid y enfoca el primero.
 */
function showFormErrors(form, errors) {
  clearFormErrors(form);
  let firstInvalid = null;

  Object.entries(errors || {}).forEach(([field, messages]) => {
    const message = Array.isArray(messages) ? messages.join(' ') : String(messages);
    const errorElement = $(`[data-error-for="${field}"]`, form);
    const input = $(`[name="${field}"]`, form);

    if (errorElement) {
      errorElement.textContent = message;
    }

    if (input) {
      input.classList.add('invalid');

      if (!firstInvalid) {
        firstInvalid = input;
      }
    }
  });

  if (firstInvalid) {
    firstInvalid.focus();
  }
}

/** Mensaje de error general dentro del formulario. */
function showFormAlert(form, message) {
  const alert = $('.form-alert', form);

  if (!alert) {
    return;
  }

  alert.textContent = message;
  alert.classList.remove('hidden');
}

/*
 * Manejo estándar de errores de formulario.
 * - Si el error trae `errors` (422/409), los pinta por campo.
 * - Siempre muestra un toast con el mensaje general.
 * - En 409 recarga los catálogos porque el conflicto suele deberse a que
 *   otra pestaña cambió los datos.
 *
 * Importante: esta función necesita un <form> real. Para acciones de fila
 * (eliminar, por ejemplo) usar toast() directamente.
 */
function handleFormError(form, error) {
  if (error && error.errors) {
    showFormErrors(form, error.errors);

    const generalMessages = Object.entries(error.errors)
      .filter(([field]) => !form.querySelector(`[name="${field}"]`))
      .flatMap(([, messages]) => (Array.isArray(messages) ? messages : [messages]))
      .join(' ');

    if (generalMessages) {
      showFormAlert(form, generalMessages);
    }
  } else {
    showFormAlert(form, error?.message || 'No se pudo completar la operación.');
  }

  toast(error?.message || 'No se pudo completar la operación.', 'error');

  if (error?.status === 409) {
    loadCatalogs(false);
  }
}

/**
 * Deshabilita el botón y muestra un spinner mientras dura la petición.
 * Guarda el HTML original para restaurarlo al terminar.
 */
function setButtonLoading(button, loading, label = 'Guardando…') {
  if (!button) {
    return;
  }

  if (loading) {
    button.dataset.originalHtml = button.dataset.originalHtml || button.innerHTML;
    button.disabled = true;
    button.innerHTML = `<span class="spinner"></span> ${escapeHtml(label)}`;
  } else {
    button.disabled = false;

    if (button.dataset.originalHtml) {
      button.innerHTML = button.dataset.originalHtml;
    }
  }
}

/** Actualiza el contador "123 / 2000" de los textarea. */
function updateCharCount(textarea) {
  const form = textarea.closest('form');

  if (!form) {
    return;
  }

  const counter = $(`[data-count-for="${textarea.name}"]`, form);

  if (counter) {
    counter.textContent = `${textarea.value.length} / ${textarea.maxLength}`;
  }
}

/**
 * Validación local del cliente (espejo de ClienteService).
 * Sirve para dar feedback inmediato; el backend vuelve a validar igual.
 */
function validateCliente(data) {
  const errors = {};

  if (!data.nombre || data.nombre.trim().length < 2) {
    errors.nombre = ['Ingresá el nombre completo (mínimo 2 caracteres).'];
  } else if (data.nombre.trim().length > 120) {
    errors.nombre = ['El nombre no puede superar los 120 caracteres.'];
  }

  if (!data.email || !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(data.email.trim())) {
    errors.email = ['Ingresá un email válido, por ejemplo cliente@email.com.'];
  }

  const digits = (data.telefono || '').replace(/\D/g, '');

  if (!data.telefono || digits.length < 6 || !/^[0-9+()\-\s]+$/.test(data.telefono)) {
    errors.telefono = ['Ingresá un teléfono válido (mínimo 6 dígitos).'];
  }

  return errors;
}

/** Validación local del equipo (espejo de EquipoService). */
function validateEquipo(data) {
  const errors = {};

  if (!data.cliente_id) {
    errors.cliente_id = ['Seleccioná el cliente propietario del equipo.'];
  }

  if (!data.tipo || data.tipo.trim().length < 2) {
    errors.tipo = ['Seleccioná el tipo de equipo.'];
  }

  if (!data.marca || data.marca.trim().length < 1) {
    errors.marca = ['Ingresá la marca del equipo.'];
  }

  if (!data.modelo || data.modelo.trim().length < 1) {
    errors.modelo = ['Ingresá el modelo del equipo.'];
  }

  if (!data.numero_serie || data.numero_serie.trim().length < 2) {
    errors.numero_serie = ['Ingresá el número de serie (mínimo 2 caracteres).'];
  }

  return errors;
}

/** Validación local de la orden (fecha no futura, descripción mínima). */
function validateOrden(data) {
  const errors = {};

  if (!data.equipo_id) {
    errors.equipo_id = ['Seleccioná el equipo que ingresa al taller.'];
  }

  if (!data.fecha_ingreso || !/^\d{4}-\d{2}-\d{2}$/.test(data.fecha_ingreso)) {
    errors.fecha_ingreso = ['Indicá una fecha de ingreso válida.'];
  } else if (data.fecha_ingreso > todayISO()) {
    errors.fecha_ingreso = ['La fecha de ingreso no puede ser futura.'];
  }

  if (!data.descripcion_problema || data.descripcion_problema.trim().length < 10) {
    errors.descripcion_problema = ['Describí el problema con al menos 10 caracteres.'];
  }

  if ((data.diagnostico || '').length > 2000) {
    errors.diagnostico = ['El diagnóstico no puede superar los 2000 caracteres.'];
  }

  return errors;
}

/* ============================== Diálogos ============================== */

/** Abre un <dialog> nativo, con fallback para navegadores viejos. */
function openDialog(dialog) {
  if (!dialog) {
    return;
  }

  if (typeof dialog.showModal === 'function') {
    if (!dialog.open) {
      dialog.showModal();
    }
  } else {
    dialog.setAttribute('open', '');
  }
}

/** Cierra un <dialog> nativo, con fallback. */
function closeDialog(dialog) {
  if (!dialog) {
    return;
  }

  if (typeof dialog.close === 'function' && dialog.open) {
    dialog.close();
  } else {
    dialog.removeAttribute('open');
  }
}

/**
 * Abre el modal de cliente en modo alta (sin argumento) o edición.
 * Precarga los inputs con los datos del cliente recibido.
 */
function openClienteDialog(cliente = null) {
  const form = $('#cliente-form');
  form.reset();
  clearFormErrors(form);

  $('#cliente-id').value = cliente?.id ?? '';
  $('#cliente-nombre').value = cliente?.nombre ?? '';
  $('#cliente-email').value = cliente?.email ?? '';
  $('#cliente-telefono').value = cliente?.telefono ?? '';
  $('#cliente-dialog-title').textContent = cliente ? 'Editar cliente' : 'Nuevo cliente';
  $('#cliente-submit').textContent = cliente ? 'Guardar cambios' : 'Guardar cliente';
  delete $('#cliente-submit').dataset.originalHtml;

  openDialog($('#cliente-dialog'));
  window.setTimeout(() => $('#cliente-nombre').focus(), 60);
}

/**
 * Abre el modal de equipo.
 * Si todavía no hay clientes, avisa y redirige a Clientes.
 */
function openEquipoDialog(equipo = null) {
  if (state.catalogs.clientes.length === 0) {
    toast('Primero registrá al menos un cliente para poder cargar un equipo.', 'warning');
    goToRoute('clientes');
    return;
  }

  refreshSelects();

  const form = $('#equipo-form');
  form.reset();
  clearFormErrors(form);

  $('#equipo-id').value = equipo?.id ?? '';
  $('#equipo-cliente').value = equipo?.cliente_id ? String(equipo.cliente_id) : '';
  $('#equipo-tipo').value = equipo?.tipo ?? '';
  $('#equipo-marca').value = equipo?.marca ?? '';
  $('#equipo-modelo').value = equipo?.modelo ?? '';
  $('#equipo-serie').value = equipo?.numero_serie ?? '';
  $('#equipo-dialog-title').textContent = equipo ? 'Editar equipo' : 'Nuevo equipo';
  $('#equipo-submit').textContent = equipo ? 'Guardar cambios' : 'Guardar equipo';
  delete $('#equipo-submit').dataset.originalHtml;

  openDialog($('#equipo-dialog'));
  window.setTimeout(() => $('#equipo-cliente').focus(), 60);
}

/**
 * Abre el modal de nueva orden.
 * @param {number|null} equipoId si viene, preselecciona ese equipo.
 * Si el equipo ya tiene una orden abierta, no permite crear otra.
 */
function openOrdenDialog(equipoId = null) {
  if (state.catalogs.equipos.length === 0) {
    toast('Primero registrá al menos un equipo para poder crear una orden.', 'warning');
    goToRoute('equipos');
    return;
  }

  refreshSelects();

  const form = $('#orden-form');
  form.reset();
  clearFormErrors(form);

  $('#orden-fecha').value = todayISO();
  $('#orden-estado').value = 'pendiente';
  fillOrdenEquipoSelect(equipoId ? String(equipoId) : '');

  const equipo = equipoId
    ? state.catalogs.equipos.find((item) => item.id === Number(equipoId))
    : null;

  if (equipo?.orden_abierta) {
    toast('Ese equipo ya tiene una orden abierta. Finalizala antes de crear otra.', 'warning');
    return;
  }

  $$('textarea', form).forEach(updateCharCount);
  openDialog($('#orden-dialog'));
  window.setTimeout(() => $('#orden-equipo').focus(), 60);
}

/**
 * Abre el modal de gestión de una orden existente.
 * Pide el detalle a la API (no usa la fila de la tabla) para tener siempre
 * el estado actualizado. Si ya está finalizada, bloquea el select de estado.
 */
async function openGestionOrden(ordenId) {
  try {
    const orden = await api.get(`/ordenes/${ordenId}`);
    state.gestionOrden = orden;

    $('#gestion-id').value = orden.id;
    $('#gestion-codigo').textContent = `Orden ${orden.codigo}`;
    $('#gestion-titulo').textContent = orden.equipo
      ? `${orden.equipo.tipo} ${orden.equipo.marca}`
      : 'Gestión de la orden';
    $('#gestion-equipo').textContent = orden.equipo
      ? `${orden.equipo.tipo} ${orden.equipo.marca} ${orden.equipo.modelo}`
      : '—';
    $('#gestion-cliente').textContent = orden.cliente
      ? `${orden.cliente.nombre} · ${orden.cliente.telefono}`
      : '—';
    $('#gestion-fecha').textContent = formatDate(orden.fecha_ingreso);
    $('#gestion-finalizacion').textContent = orden.fecha_finalizacion
      ? formatDateTime(orden.fecha_finalizacion)
      : '—';
    $('#gestion-problema').textContent = orden.descripcion_problema || '—';
    $('#gestion-estado').value = orden.estado;
    $('#gestion-diagnostico').value = orden.diagnostico || '';

    const finalizada = orden.estado === 'finalizada';
    const alerta = $('#gestion-alerta');
    const estadoSelect = $('#gestion-estado');

    estadoSelect.disabled = finalizada;
    alerta.classList.toggle('hidden', !finalizada);
    alerta.textContent = finalizada
      ? 'Esta orden está finalizada y no puede volver a un estado abierto. Solo es posible corregir el diagnóstico.'
      : '';

    $('#gestion-submit').textContent = finalizada ? 'Guardar diagnóstico' : 'Guardar cambios';
    delete $('#gestion-submit').dataset.originalHtml;

    const form = $('#gestion-form');
    clearFormErrors(form);
    updateCharCount($('#gestion-diagnostico'));
    openDialog($('#gestion-dialog'));
  } catch (error) {
    toast(error.message || 'No se pudo obtener la orden.', 'error');
  }
}

/* ============================== Selects ============================== */

/**
 * Llena el select de equipos del modal de orden.
 * Agrupa por cliente con <optgroup> y deshabilita los equipos que ya
 * tienen una orden abierta.
 */
function fillOrdenEquipoSelect(selected = '') {
  const select = $('#orden-equipo');
  const groups = new Map();

  state.catalogs.equipos.forEach((equipo) => {
    const key = equipo.cliente?.nombre || 'Sin cliente';

    if (!groups.has(key)) {
      groups.set(key, []);
    }

    groups.get(key).push(equipo);
  });

  let options = '<option value="">Seleccioná un equipo…</option>';

  groups.forEach((equipos, cliente) => {
    options += `<optgroup label="${escapeHtml(cliente)}">`;

    equipos.forEach((equipo) => {
      const abierta = Boolean(equipo.orden_abierta);
      const label = `${equipo.tipo} ${equipo.marca} ${equipo.modelo} · ${equipo.numero_serie}${abierta ? ' — orden abierta' : ''}`;
      options += `<option value="${equipo.id}"${abierta ? ' disabled' : ''}>${escapeHtml(label)}</option>`;
    });

    options += '</optgroup>';
  });

  select.innerHTML = options;

  if (selected && Array.from(select.options).some((option) => option.value === selected && !option.disabled)) {
    select.value = selected;
  }
}

/**
 * Refresca los <select> que dependen de los catálogos:
 * el de cliente (modal de equipo) y el de equipos (modal de orden).
 */
function refreshSelects() {
  const clientes = state.catalogs.clientes;
  const clienteOptions = clientes
    .map((cliente) => `<option value="${cliente.id}">${escapeHtml(cliente.nombre)}</option>`)
    .join('');

  const formCliente = $('#equipo-cliente');
  const formClienteValue = formCliente.value;
  formCliente.innerHTML = `<option value="">Seleccioná un cliente…</option>${clienteOptions}`;

  if (Array.from(formCliente.options).some((option) => option.value === formClienteValue)) {
    formCliente.value = formClienteValue;
  }

  fillOrdenEquipoSelect($('#orden-equipo').value);
}

/* ============================== Carga de datos ============================== */

/** Comprueba que la API responda (GET /health) y actualiza el indicador. */
async function checkConnection() {
  try {
    await api.get('/health');
    setConnection('online');
    return true;
  } catch {
    setConnection('offline');
    return false;
  }
}

/**
 * Carga los catálogos completos (clientes y equipos) para los <select>.
 * Se llama al iniciar y después de cada alta/edición.
 * @param {boolean} notify si true muestra un toast cuando falla.
 */
async function loadCatalogs(notify = true) {
  try {
    const [clientes, equipos] = await Promise.all([api.get('/clientes'), api.get('/equipos')]);
    state.catalogs = { clientes: clientes || [], equipos: equipos || [] };
    refreshSelects();
    setConnection('online');
    return true;
  } catch (error) {
    setConnection('offline');

    if (notify) {
      toast(error.message || 'No se pudieron cargar los datos auxiliares.', 'error');
    }

    return false;
  }
}

/** Carga las estadísticas y las últimas órdenes del panel. */
async function loadPanel() {
  const requestId = ++state.seq.panel;

  try {
    const data = await api.get('/estadisticas');

    if (requestId !== state.seq.panel) {
      return;
    }

    state.stats = data;
    renderPanel();
    hideGlobalError();
    setConnection('online');
  } catch (error) {
    if (requestId !== state.seq.panel) {
      return;
    }

    setConnection('offline');
    showGlobalError(error.message || 'No se pudo cargar el panel.');
  }
}

/**
 * Carga el listado de clientes aplicando el buscador.
 *
 * Patrón requestId: si el usuario escribe rápido se disparan varias
 * peticiones; solo se aplica la respuesta de la última (las anteriores
 * se descartan aunque lleguen después).
 */
async function loadClientes() {
  const requestId = ++state.seq.clientes;
  const search = $('#clientes-search').value.trim();

  setTableLoading('#clientes-body', 6, 'Cargando clientes…');

  try {
    const query = search ? `?search=${encodeURIComponent(search)}` : '';
    const data = await api.get(`/clientes${query}`);

    if (requestId !== state.seq.clientes) {
      return;
    }

    state.clientes = data || [];
    renderClientes();
    hideGlobalError();
    setConnection('online');
  } catch (error) {
    if (requestId !== state.seq.clientes) {
      return;
    }

    setTableError('#clientes-body', 6, error.message || 'Error al consultar clientes.');
    $('#clientes-count').textContent = '—';
    setConnection('offline');
  }
}

/**
 * Carga el listado de equipos.
 * Si el buscador tiene texto, lo envía como ?search=.
 */
async function loadEquipos() {
  const requestId = ++state.seq.equipos;
  const search = $('#equipos-search').value.trim();
  const params = new URLSearchParams();

  if (search) {
    params.set('search', search);
  }

  setTableLoading('#equipos-body', 5, 'Cargando equipos…');

  try {
    const query = params.toString() ? `?${params.toString()}` : '';
    const data = await api.get(`/equipos${query}`);

    if (requestId !== state.seq.equipos) {
      return;
    }

    state.equipos = data || [];
    renderEquipos();
    hideGlobalError();
    setConnection('online');
  } catch (error) {
    if (requestId !== state.seq.equipos) {
      return;
    }

    setTableError('#equipos-body', 5, error.message || 'Error al consultar equipos.');
    $('#equipos-count').textContent = '—';
    setConnection('offline');
  }
}

/**
 * Carga el listado de órdenes con sus tres filtros:
 *   search  -> texto libre (problema, diagnóstico, equipo, cliente)
 *   estado  -> pendiente / en_proceso / finalizada
 *   cliente -> nombre del cliente (LIKE parcial)
 */
async function loadOrdenes() {
  const requestId = ++state.seq.ordenes;
  const search = $('#ordenes-search').value.trim();
  const estado = $('#ordenes-estado-filter').value;
  const cliente = $('#ordenes-cliente-filter').value.trim();
  const params = new URLSearchParams();

  if (search) {
    params.set('search', search);
  }

  if (estado) {
    params.set('estado', estado);
  }

  if (cliente) {
    params.set('cliente', cliente);
  }

  setTableLoading('#ordenes-body', 6, 'Cargando órdenes…');

  try {
    const query = params.toString() ? `?${params.toString()}` : '';
    const data = await api.get(`/ordenes${query}`);

    if (requestId !== state.seq.ordenes) {
      return;
    }

    state.ordenes = data || [];
    renderOrdenes();
    hideGlobalError();
    setConnection('online');
  } catch (error) {
    if (requestId !== state.seq.ordenes) {
      return;
    }

    setTableError('#ordenes-body', 6, error.message || 'Error al consultar órdenes.');
    $('#ordenes-count').textContent = '—';
    setConnection('offline');
  }
}

/**
 * Carga la vista pedida. Es el "switch" entre pantallas.
 * Para agregar una vista nueva hay que sumar su ruta acá y en ROUTE_META.
 */
function loadRoute(route) {
  if (route === 'panel') {
    return loadPanel();
  }

  if (route === 'clientes') {
    return loadClientes();
  }

  if (route === 'equipos') {
    return loadEquipos();
  }

  if (route === 'ordenes') {
    return loadOrdenes();
  }

  return Promise.resolve();
}

/* ============================== Render ============================== */

/** Dibuja las tarjetas, la tabla de órdenes recientes y el gráfico. */
function renderPanel() {
  const stats = state.stats;

  if (!stats) {
    return;
  }

  $('#stat-clientes').textContent = formatNumber(stats.clientes);
  $('#stat-equipos').textContent = formatNumber(stats.equipos);
  $('#stat-abiertas').textContent = formatNumber(stats.ordenes_abiertas);
  $('#stat-finalizadas').textContent = formatNumber(stats.ordenes_finalizadas);
  $('#stat-equipos-ocupados').textContent = formatNumber(stats.equipos_con_orden_abierta);
  $('#donut-total').textContent = formatNumber(stats.ordenes_total);

  const recentBody = $('#recent-orders-body');

  if (!stats.recientes || stats.recientes.length === 0) {
    recentBody.innerHTML = emptyRow(5, 'Todavía no hay órdenes', 'Creá la primera orden desde el botón “Nueva orden”.');
  } else {
    recentBody.innerHTML = stats.recientes.map((orden) => {
      const equipo = orden.equipo;
      const cliente = orden.cliente;

      return `
        <tr>
          <td>
            <span class="cell-title order-code">${escapeHtml(orden.codigo)}</span>
            <span class="cell-sub">#${orden.id}</span>
          </td>
          <td>
            <span class="cell-title">${escapeHtml(equipo ? `${equipo.tipo} ${equipo.marca}` : '—')}</span>
            <span class="cell-sub">${escapeHtml(equipo?.modelo || '')}</span>
          </td>
          <td>${escapeHtml(cliente?.nombre || '—')}</td>
          <td>${estadoBadge(orden.estado)}</td>
          <td class="muted">${formatDate(orden.fecha_ingreso)}</td>
        </tr>
      `;
    }).join('');
  }

  renderDonut(stats);
}

/**
 * Gráfico de torta con conic-gradient (sin librerías).
 * Cada estado ocupa un segmento proporcional al total de órdenes.
 */
function renderDonut(stats) {
  const total = Number(stats.ordenes_total) || 0;
  const donut = $('#estado-donut');
  const legend = $('#estado-legend');
  let accumulated = 0;
  const segments = [];

  (stats.por_estado || []).forEach((item) => {
    const count = Number(item.total) || 0;

    if (count > 0 && total > 0) {
      const start = (accumulated / total) * 100;
      accumulated += count;
      const end = (accumulated / total) * 100;
      const color = ESTADOS[item.estado]?.color || '#94a3b8';
      segments.push(`${color} ${start}% ${end}%`);
    }
  });

  donut.style.background = segments.length > 0
    ? `conic-gradient(${segments.join(', ')})`
    : 'conic-gradient(#e2e8f0 0 100%)';
  donut.setAttribute('aria-label', `Distribución de ${total} órdenes por estado`);

  legend.innerHTML = (stats.por_estado || []).map((item) => {
    const color = ESTADOS[item.estado]?.color || '#94a3b8';

    return `
      <div class="legend-item">
        <span class="legend-dot" style="background:${color}"></span>
        <span class="legend-label">${escapeHtml(item.label)}</span>
        <span class="legend-value">${formatNumber(item.total)}</span>
      </div>
    `;
  }).join('');
}

/**
 * Dibuja la tabla de clientes.
 *
 * Para agregar una acción por fila (por ejemplo "Eliminar"):
 *   1. Sumar el <button ... data-action="eliminar-cliente" data-id="...">
 *      dentro de .row-actions.
 *   2. Escuchar ese data-action en bindEvents() (listener de #clientes-body).
 *   3. Crear la función que llama a la API y recarga los datos.
 */
function renderClientes() {
  const clientes = state.clientes;
  const body = $('#clientes-body');
  $('#clientes-count').textContent = `${clientes.length} ${clientes.length === 1 ? 'cliente' : 'clientes'}`;

  if (clientes.length === 0) {
    body.innerHTML = emptyRow(6, 'No se encontraron clientes', 'Probá con otra búsqueda o registrá un cliente nuevo.');
    return;
  }

  body.innerHTML = clientes.map((cliente) => {
    const abiertas = Number(cliente.ordenes_abiertas_count) || 0;

    return `
      <tr>
        <td>
          <div class="cell-main">
            <span class="avatar">${escapeHtml(initials(cliente.nombre))}</span>
            <div>
              <span class="cell-title">${escapeHtml(cliente.nombre)}</span>
              <span class="cell-sub">${escapeHtml(cliente.email)}</span>
            </div>
          </div>
        </td>
        <td>${escapeHtml(cliente.telefono)}</td>
        <td><span class="badge badge-neutral">${formatNumber(cliente.equipos_count)}</span></td>
        <td>${abiertas > 0 ? `<span class="badge badge-open">${formatNumber(abiertas)}</span>` : '<span class="muted">—</span>'}</td>
        <td class="muted">${formatDate(cliente.created_at)}</td>
        <td>
          <div class="row-actions">
            <button class="btn btn-ghost btn-sm" type="button" data-action="editar-cliente" data-id="${cliente.id}">
              Editar
            </button>
            <button class="btn btn-soft btn-sm" type="button" data-action="ver-equipos" data-id="${cliente.id}">
              Equipos
            </button>
          </div>
        </td>
      </tr>
    `;
  }).join('');
}

/**
 * Dibuja la tabla de equipos.
 * La última columna muestra "Gestionar" si hay orden abierta o
 * "Nueva orden" si el equipo está libre.
 */
function renderEquipos() {
  const equipos = state.equipos;
  const body = $('#equipos-body');
  $('#equipos-count').textContent = `${equipos.length} ${equipos.length === 1 ? 'equipo' : 'equipos'}`;

  if (equipos.length === 0) {
    body.innerHTML = emptyRow(5, 'No se encontraron equipos', 'Probá con otro filtro o registrá un equipo nuevo.');
    return;
  }

  body.innerHTML = equipos.map((equipo) => {
    const abierta = equipo.orden_abierta;
    const cliente = equipo.cliente;
    const ordenCell = abierta
      ? `<span class="badge ${ESTADOS[abierta.estado]?.badge || 'badge-neutral'}">${escapeHtml(abierta.codigo)} · ${escapeHtml(abierta.estado_label)}</span>`
      : '<span class="badge badge-neutral">Sin orden abierta</span>';

    const ordenAction = abierta
      ? `<button class="btn btn-ghost btn-sm" type="button" data-action="gestionar-orden" data-id="${abierta.id}">Gestionar</button>`
      : `<button class="btn btn-soft btn-sm" type="button" data-action="nueva-orden-equipo" data-id="${equipo.id}">Nueva orden</button>`;

    return `
      <tr>
        <td>
          <span class="cell-title">${escapeHtml(`${equipo.tipo} ${equipo.marca}`)}</span>
          <span class="cell-sub">${escapeHtml(equipo.modelo)}</span>
        </td>
        <td><span class="serial">${escapeHtml(equipo.numero_serie)}</span></td>
        <td>
          <span class="cell-title">${escapeHtml(cliente?.nombre || '—')}</span>
          <span class="cell-sub">${escapeHtml(cliente?.email || '')}</span>
        </td>
        <td>${ordenCell}</td>
        <td>
          <div class="row-actions">
            ${ordenAction}
            <button class="btn btn-ghost btn-sm" type="button" data-action="editar-equipo" data-id="${equipo.id}">
              Editar
            </button>
          </div>
        </td>
      </tr>
    `;
  }).join('');
}

/** Dibuja la tabla de órdenes con su badge de estado y diagnóstico resumido. */
function renderOrdenes() {
  const ordenes = state.ordenes;
  const body = $('#ordenes-body');
  $('#ordenes-count').textContent = `${ordenes.length} ${ordenes.length === 1 ? 'orden' : 'órdenes'}`;

  if (ordenes.length === 0) {
    body.innerHTML = emptyRow(6, 'No se encontraron órdenes', 'Ajustá los filtros o creá una orden de reparación.');
    return;
  }

  body.innerHTML = ordenes.map((orden) => {
    const equipo = orden.equipo;
    const cliente = orden.cliente;
    const diagnostico = orden.diagnostico
      ? `<span class="cell-clamp">${escapeHtml(truncate(orden.diagnostico, 120))}</span>`
      : '<span class="muted">Sin diagnóstico</span>';

    return `
      <tr>
        <td>
          <span class="cell-title order-code">${escapeHtml(orden.codigo)}</span>
          <span class="cell-sub">#${orden.id}</span>
        </td>
        <td>
          <span class="cell-title">${escapeHtml(equipo ? `${equipo.tipo} ${equipo.marca} ${equipo.modelo}` : '—')}</span>
          <span class="cell-sub">${escapeHtml(equipo?.numero_serie || '')}${cliente ? ` · ${escapeHtml(cliente.nombre)}` : ''}</span>
        </td>
        <td class="muted">${formatDate(orden.fecha_ingreso)}</td>
        <td>${estadoBadge(orden.estado)}</td>
        <td>${diagnostico}</td>
        <td>
          <div class="row-actions">
            <button class="btn btn-ghost btn-sm" type="button" data-action="gestionar-orden" data-id="${orden.id}">
              Gestionar
            </button>
          </div>
        </td>
      </tr>
    `;
  }).join('');
}

/* ============================== Navegación ============================== */

/**
 * Lee la ruta desde el hash (#/clientes) y la valida contra ROUTE_META.
 * Si no existe, devuelve 'panel'.
 */
function currentRoute() {
  const hash = window.location.hash.replace(/^#\/?/, '');

  return Object.prototype.hasOwnProperty.call(ROUTE_META, hash) ? hash : 'panel';
}

/**
 * Cambia la vista visible según el hash:
 * oculta todas las .view, muestra la activa, actualiza el título y los
 * enlaces del menú, y dispara la carga de datos.
 */
function navigate() {
  const route = currentRoute();
  state.route = route;

  $$('.view').forEach((view) => view.classList.add('hidden'));
  const activeView = $(`#view-${route}`);

  if (activeView) {
    activeView.classList.remove('hidden');
  }

  $$('.nav-link').forEach((link) => {
    link.classList.toggle('active', link.dataset.route === route);
  });

  const meta = ROUTE_META[route];
  $('#page-title').textContent = meta.title;
  $('#page-eyebrow').textContent = meta.eyebrow;
  $('#page-subtitle').textContent = meta.subtitle;
  document.title = `${meta.title} · TechFix`;

  closeSidebar();
  loadRoute(route);
}

/**
 * Navega a una ruta. Si ya estamos en ella, solo recarga los datos
 * (evita un hashchange innecesario).
 */
function goToRoute(route) {
  if (currentRoute() === route) {
    loadRoute(route);
    return;
  }

  window.location.hash = `#/${route}`;
}

/** Abre/cierra el menú lateral en pantallas chicas. */
function toggleSidebar() {
  $('#sidebar').classList.toggle('open');
  $('#sidebar-overlay').classList.toggle('visible', $('#sidebar').classList.contains('open'));
}

/** Cierra el menú lateral y su capa oscura. */
function closeSidebar() {
  $('#sidebar').classList.remove('open');
  $('#sidebar-overlay').classList.remove('visible');
}

/* ============================== Envíos ============================== */

/**
 * Alta/edición de cliente.
 * Flujo: leer inputs -> validar local -> POST o PUT -> cerrar modal ->
 * recargar catálogos y la vista actual.
 */
async function submitCliente(event) {
  event.preventDefault();

  const form = event.currentTarget;
  const button = $('#cliente-submit');
  const id = $('#cliente-id').value;
  const data = {
    nombre: $('#cliente-nombre').value.trim(),
    email: $('#cliente-email').value.trim().toLowerCase(),
    telefono: $('#cliente-telefono').value.trim(),
  };

  const errors = validateCliente(data);

  if (Object.keys(errors).length > 0) {
    showFormErrors(form, errors);
    return;
  }

  setButtonLoading(button, true);

  try {
    if (id) {
      await api.put(`/clientes/${id}`, data);
      toast('Los datos del cliente se actualizaron correctamente.', 'success');
    } else {
      await api.post('/clientes', data);
      toast('El cliente se registró correctamente.', 'success');
    }

    closeDialog($('#cliente-dialog'));
    await loadCatalogs(false);
    await loadRoute(state.route);
  } catch (error) {
    handleFormError(form, error);
  } finally {
    setButtonLoading(button, false);
  }
}

/**
 * Alta/edición de equipo.
 * El cliente se envía como número (cliente_id) y el resto como texto.
 */
async function submitEquipo(event) {
  event.preventDefault();

  const form = event.currentTarget;
  const button = $('#equipo-submit');
  const id = $('#equipo-id').value;
  const data = {
    cliente_id: Number($('#equipo-cliente').value) || null,
    tipo: $('#equipo-tipo').value.trim(),
    marca: $('#equipo-marca').value.trim(),
    modelo: $('#equipo-modelo').value.trim(),
    numero_serie: $('#equipo-serie').value.trim(),
  };

  const errors = validateEquipo(data);

  if (Object.keys(errors).length > 0) {
    showFormErrors(form, errors);
    return;
  }

  setButtonLoading(button, true);

  try {
    if (id) {
      await api.put(`/equipos/${id}`, data);
      toast('El equipo se actualizó correctamente.', 'success');
    } else {
      await api.post('/equipos', data);
      toast('El equipo se registró correctamente.', 'success');
    }

    closeDialog($('#equipo-dialog'));
    await loadCatalogs(false);
    await loadRoute(state.route);
  } catch (error) {
    handleFormError(form, error);
  } finally {
    setButtonLoading(button, false);
  }
}

/**
 * Alta de orden.
 * Al terminar redirige a Órdenes para que el usuario vea la orden creada.
 */
async function submitOrden(event) {
  event.preventDefault();

  const form = event.currentTarget;
  const button = $('#orden-submit');
  const data = {
    equipo_id: Number($('#orden-equipo').value) || null,
    fecha_ingreso: $('#orden-fecha').value,
    descripcion_problema: $('#orden-descripcion').value.trim(),
    diagnostico: $('#orden-diagnostico').value.trim(),
    estado: $('#orden-estado').value,
  };

  const errors = validateOrden(data);

  if (Object.keys(errors).length > 0) {
    showFormErrors(form, errors);
    return;
  }

  setButtonLoading(button, true, 'Creando…');

  try {
    const orden = await api.post('/ordenes', data);
    closeDialog($('#orden-dialog'));
    toast(`La orden ${orden?.codigo || ''} se creó correctamente.`.trim(), 'success');
    await loadCatalogs(false);
    goToRoute('ordenes');
  } catch (error) {
    handleFormError(form, error);
  } finally {
    setButtonLoading(button, false);
  }
}

/**
 * Guarda cambios de una orden existente (diagnóstico y estado).
 *
 * Si la orden ya estaba finalizada, el select está deshabilitado y solo
 * se envía el diagnóstico. En un 409 se vuelve a abrir el modal para
 * mostrar el estado real (pudo cambiarlo otra pestaña).
 */
async function submitGestion(event) {
  event.preventDefault();

  const form = event.currentTarget;
  const button = $('#gestion-submit');
  const orden = state.gestionOrden;

  if (!orden) {
    return;
  }

  const diagnostico = $('#gestion-diagnostico').value.trim();
  const estado = $('#gestion-estado').value;
  const finalizada = orden.estado === 'finalizada';
  const errors = {};

  if (diagnostico.length > 2000) {
    errors.diagnostico = ['El diagnóstico no puede superar los 2000 caracteres.'];
  }

  if (!finalizada && !ESTADOS[estado]) {
    errors.estado = ['Seleccioná un estado válido.'];
  }

  if (Object.keys(errors).length > 0) {
    showFormErrors(form, errors);
    return;
  }

  const payload = { diagnostico };

  if (!finalizada) {
    payload.estado = estado;
  }

  setButtonLoading(button, true);

  try {
    await api.patch(`/ordenes/${orden.id}`, payload);
    closeDialog($('#gestion-dialog'));
    toast('La orden se actualizó correctamente.', 'success');
    await loadCatalogs(false);
    await loadRoute(state.route);
  } catch (error) {
    handleFormError(form, error);

    if (error?.status === 409) {
      // La orden pudo haber cambiado de estado en otra pestaña.
      openGestionOrden(orden.id);
    }
  } finally {
    setButtonLoading(button, false);
  }
}

/* ============================== Eventos ============================== */

/**
 * Registra todos los eventos de la interfaz. Se ejecuta una sola vez en init().
 *
 * Se usa delegación de eventos en los <tbody>: un único listener por tabla
 * escucha los clicks de cualquier botón con data-action, incluso los que se
 * crean después de un render.
 */
function bindEvents() {
  $('#menu-toggle').addEventListener('click', toggleSidebar);
  $('#sidebar-overlay').addEventListener('click', closeSidebar);

  // Botones "Nuevo ..." de cada vista.
  $('#new-cliente-btn').addEventListener('click', () => openClienteDialog());
  $('#new-equipo-btn').addEventListener('click', () => openEquipoDialog());
  $('#new-orden-btn').addEventListener('click', () => openOrdenDialog());

  // Botón "Actualizar" del encabezado: recarga catálogos y la vista actual.
  $('#refresh-btn').addEventListener('click', async (event) => {
    const button = event.currentTarget;
    button.disabled = true;

    try {
      await loadCatalogs(false);
      await loadRoute(state.route);
      toast('Datos actualizados.', 'success');
    } finally {
      button.disabled = false;
    }
  });

  // Cierre de modales: botones con data-close-dialog y click en el fondo.
  $$('[data-close-dialog]').forEach((button) => {
    button.addEventListener('click', () => closeDialog(button.closest('dialog')));
  });

  $$('dialog.modal').forEach((dialog) => {
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) {
        closeDialog(dialog);
      }
    });
  });

  // Buscadores: esperan 280 ms desde la última tecla (debounce).
  const clientesSearch = $('#clientes-search');
  clientesSearch.addEventListener('input', debounce(() => loadClientes(), 280));

  const equiposSearch = $('#equipos-search');
  equiposSearch.addEventListener('input', debounce(() => loadEquipos(), 280));

  const ordenesSearch = $('#ordenes-search');
  ordenesSearch.addEventListener('input', debounce(() => loadOrdenes(), 280));

  $('#ordenes-estado-filter').addEventListener('change', () => loadOrdenes());
  $('#ordenes-cliente-filter').addEventListener('input', debounce(() => loadOrdenes(), 280));

  /*
   * Acciones de la tabla de clientes (delegación).
   * data-action viene del botón; data-id, del registro de la fila.
   * Para sumar "Eliminar": agregar el botón en renderClientes() y un
   * bloque if (action === 'eliminar-cliente') acá.
   */
  $('#clientes-body').addEventListener('click', (event) => {
    const button = event.target.closest('button[data-action]');

    if (!button) {
      return;
    }

    const id = Number(button.dataset.id);

    if (button.dataset.action === 'editar-cliente') {
      const cliente = state.clientes.find((item) => item.id === id)
        || state.catalogs.clientes.find((item) => item.id === id);

      if (cliente) {
        openClienteDialog(cliente);
      }
    }

    if (button.dataset.action === 'ver-equipos') {
      const cliente = state.clientes.find((item) => item.id === id)
        || state.catalogs.clientes.find((item) => item.id === id);

      $('#equipos-search').value = cliente ? cliente.nombre : '';
      goToRoute('equipos');
    }
  });

  // Acciones de la tabla de equipos.
  $('#equipos-body').addEventListener('click', (event) => {
    const button = event.target.closest('button[data-action]');

    if (!button) {
      return;
    }

    const id = Number(button.dataset.id);

    if (button.dataset.action === 'editar-equipo') {
      const equipo = state.equipos.find((item) => item.id === id)
        || state.catalogs.equipos.find((item) => item.id === id);

      if (equipo) {
        openEquipoDialog(equipo);
      }
    }

    if (button.dataset.action === 'nueva-orden-equipo') {
      openOrdenDialog(id);
    }

    if (button.dataset.action === 'gestionar-orden') {
      openGestionOrden(id);
    }
  });

  // Acciones de la tabla de órdenes.
  $('#ordenes-body').addEventListener('click', (event) => {
    const button = event.target.closest('button[data-action]');

    if (!button) {
      return;
    }

    if (button.dataset.action === 'gestionar-orden') {
      openGestionOrden(Number(button.dataset.id));
    }
  });

  // Envío de los cuatro formularios (alta/edición de cada entidad).
  $('#cliente-form').addEventListener('submit', submitCliente);
  $('#equipo-form').addEventListener('submit', submitEquipo);
  $('#orden-form').addEventListener('submit', submitOrden);
  $('#gestion-form').addEventListener('submit', submitGestion);

  // Contadores de caracteres de los textarea.
  $$('textarea[maxlength]').forEach((textarea) => {
    textarea.addEventListener('input', () => updateCharCount(textarea));
  });

  // Navegación por hash: #/panel, #/clientes, #/equipos, #/ordenes.
  window.addEventListener('hashchange', navigate);
}

/* ============================== Inicio ============================== */

/**
 * Arranque de la aplicación.
 * Orden: fecha -> eventos -> health check -> catálogos -> primera vista.
 */
async function init() {
  const today = new Intl.DateTimeFormat('es-AR', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
  }).format(new Date());

  $('#today-label').textContent = today.charAt(0).toUpperCase() + today.slice(1);
  bindEvents();
  await checkConnection();
  await loadCatalogs(false);
  navigate();
}

document.addEventListener('DOMContentLoaded', init);
