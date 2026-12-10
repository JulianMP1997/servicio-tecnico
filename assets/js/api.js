'use strict';

/**
 * Cliente HTTP de la API.
 *
 * Centraliza la URL base, el envío/parseo de JSON y la conversión de
 * respuestas HTTP no exitosas en errores utilizables por la interfaz.
 *
 * Regla de uso: las pantallas llaman a api.get/post/put/patch/delete y
 * reciben directamente el contenido de `data`. Si algo falla, se lanza
 * un ApiError con message, status y errors (errores por campo).
 */

// URL absoluta de /api, calculada a partir de la ubicación del documento.
const API_BASE = new URL('api/', document.baseURI).toString().replace(/\/$/, '');

/**
 * Error de API.
 *   status = 0  -> no se pudo conectar (servidor caído, red, CORS).
 *   status 4xx/5xx -> la API respondió con error.
 *   errors  -> { campo: [mensajes] } cuando es un 422 o un 409.
 */
class ApiError extends Error {
  constructor(message, status = 0, errors = null) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors || null;
  }
}

/**
 * Ejecuta una petición y normaliza la respuesta.
 *
 * @param {string} path ruta relativa, por ejemplo "/clientes/5"
 * @param {object} options { method, body, signal }
 * @returns {Promise<any>} el valor de `data` del envelope
 * @throws {ApiError}
 */
async function apiRequest(path, options = {}) {
  const { method = 'GET', body = null, signal = null } = options;
  const headers = { Accept: 'application/json' };

  // Solo se envía Content-Type si hay cuerpo.
  if (body !== null && body !== undefined) {
    headers['Content-Type'] = 'application/json';
  }

  let response;

  try {
    response = await fetch(`${API_BASE}${path}`, {
      method,
      headers,
      body: body === null || body === undefined ? undefined : JSON.stringify(body),
      signal,
    });
  } catch (error) {
    // Un aborto es intencional (por ejemplo, al cambiar de vista): se propaga.
    if (error.name === 'AbortError') {
      throw error;
    }

    // Cualquier otro fallo de red se traduce a un mensaje entendible.
    throw new ApiError('No se pudo conectar con el servidor. Verificá que la API esté en ejecución.', 0);
  }

  let payload = null;

  try {
    payload = await response.json();
  } catch {
    // La respuesta no era JSON (por ejemplo, un error de PHP en HTML).
    // Se conserva el código HTTP para informar.
  }

  if (!response.ok) {
    throw new ApiError(
      payload?.message || `La solicitud falló con el código HTTP ${response.status}.`,
      response.status,
      payload?.errors || null
    );
  }

  // Envelope exitoso: { success, message, data }. La UI solo usa data.
  return payload?.data ?? null;
}

/**
 * Atajos por método HTTP.
 * El frontend nunca arma fetch a mano: siempre pasa por acá.
 */
const api = {
  get: (path, options = {}) => apiRequest(path, { ...options, method: 'GET' }),
  post: (path, body, options = {}) => apiRequest(path, { ...options, method: 'POST', body }),
  put: (path, body, options = {}) => apiRequest(path, { ...options, method: 'PUT', body }),
  patch: (path, body, options = {}) => apiRequest(path, { ...options, method: 'PATCH', body }),
  delete: (path, options = {}) => apiRequest(path, { ...options, method: 'DELETE' }),
};

// Se exponen en window para poder probarlos desde la consola del navegador.
window.ApiError = ApiError;
window.api = api;
