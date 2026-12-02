'use strict';

/**
 * Cliente HTTP de la API.
 *
 * Centraliza la URL base, el envío/parseo de JSON y la conversión de
 * respuestas HTTP no exitosas en errores utilizables por la interfaz.
 */
const API_BASE = new URL('api/', document.baseURI).toString().replace(/\/$/, '');

class ApiError extends Error {
  constructor(message, status = 0, errors = null) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors || null;
  }
}

async function apiRequest(path, options = {}) {
  const { method = 'GET', body = null, signal = null } = options;
  const headers = { Accept: 'application/json' };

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
    if (error.name === 'AbortError') {
      throw error;
    }

    throw new ApiError('No se pudo conectar con el servidor. Verificá que la API esté en ejecución.', 0);
  }

  let payload = null;

  try {
    payload = await response.json();
  } catch {
    // La respuesta no era JSON; se conserva el código HTTP para informar.
  }

  if (!response.ok) {
    throw new ApiError(
      payload?.message || `La solicitud falló con el código HTTP ${response.status}.`,
      response.status,
      payload?.errors || null
    );
  }

  return payload?.data ?? null;
}

const api = {
  get: (path, options = {}) => apiRequest(path, { ...options, method: 'GET' }),
  post: (path, body, options = {}) => apiRequest(path, { ...options, method: 'POST', body }),
  put: (path, body, options = {}) => apiRequest(path, { ...options, method: 'PUT', body }),
  patch: (path, body, options = {}) => apiRequest(path, { ...options, method: 'PATCH', body }),
  delete: (path, options = {}) => apiRequest(path, { ...options, method: 'DELETE' }),
};

window.ApiError = ApiError;
window.api = api;
