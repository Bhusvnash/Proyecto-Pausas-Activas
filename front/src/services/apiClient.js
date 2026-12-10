import { clearSession, readSession } from './sessionStorage.js';

const API_BASE = import.meta.env.VITE_API_BASE_URL || '';

/**
 * Interruptor único para los datos JSON temporales en `src/temp-mock-data/`.
 * Cuando la API PHP del equipo esté conectada, definir `VITE_USE_MOCKS=false`
 * (o cambiar a `false` aquí y borrar `src/temp-mock-data/`).
 */
export const USE_TEMP_MOCKS = import.meta.env.VITE_USE_MOCKS !== 'false';

let unauthorizedHandler = null;

export function setUnauthorizedHandler(fn) {
  unauthorizedHandler = fn;
}

export class ApiError extends Error {
  constructor(status, message, fieldErrors = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.fieldErrors = fieldErrors;
  }
}

async function dispatchRequest(method, path, body = undefined, extraOptions = {}) {
  const session = readSession();
  const headers = { ...(extraOptions.headers || {}) };

  if (session?.token) {
    headers.Authorization = `Bearer ${session.token}`;
  }

  const isFormData = typeof FormData !== 'undefined' && body instanceof FormData;
  if (body !== undefined && !isFormData) {
    headers['Content-Type'] = 'application/json';
  }

  let status;
  let payload;

  if (USE_TEMP_MOCKS) {
    const { handleMockRequest } = await import('../temp-mock-data/mockAdapter.js');
    const mockRes = await handleMockRequest({ method, path, body, headers });
    status = mockRes.status;
    payload = mockRes.payload;
  } else {
    const response = await fetch(`${API_BASE}${path}`, {
      method,
      headers,
      body:
        body === undefined
          ? undefined
          : isFormData
            ? body
            : JSON.stringify(body),
    });

    status = response.status;
    if (extraOptions.responseType === 'blob' && response.ok) {
      return response.blob();
    }
    payload = await response.json().catch(() => ({
      ok: false,
      message: 'Respuesta inválida del servidor.',
    }));
  }

  if (status === 401) {
    clearSession();
    if (unauthorizedHandler && !extraOptions.skipAuthRedirect) {
      unauthorizedHandler();
    }
    throw new ApiError(401, payload?.message || 'Sesión expirada. Inicie sesión nuevamente.');
  }

  if (status === 403) {
    throw new ApiError(
      403,
      payload?.message || 'No tiene permisos o el servicio se encuentra suspendido.',
    );
  }

  if (status === 422) {
    throw new ApiError(
      422,
      payload?.message || 'Revise los campos con observaciones.',
      payload?.errors || {},
    );
  }

  if (status < 200 || status >= 300 || payload?.ok === false) {
    throw new ApiError(status, payload?.message || 'No se pudo completar la solicitud.');
  }

  return payload;
}

export const apiClient = {
  get(path, options) {
    return dispatchRequest('GET', path, undefined, options);
  },
  post(path, body, options) {
    return dispatchRequest('POST', path, body, options);
  },
  put(path, body, options) {
    return dispatchRequest('PUT', path, body, options);
  },
  patch(path, body, options) {
    return dispatchRequest('PATCH', path, body, options);
  },
  delete(path, options) {
    return dispatchRequest('DELETE', path, undefined, options);
  },
  upload(path, formData) {
    return dispatchRequest('POST', path, formData);
  },
  async downloadExecutable() {
    const result = await dispatchRequest('GET', '/api/descargas/ejecutable', undefined, {
      responseType: 'blob',
    });

    if (result instanceof Blob) {
      triggerBrowserDownload(result, 'PausasActivas.exe');
      return;
    }

    // En modo JSON temporal entregamos un archivo guía claro de simulación
    const demoBlob = new Blob(
      [
        'Simulación de descarga de PausasActivas.exe (modo datos temporales).\r\n' +
          'Al conectar la API PHP (GET /api/descargas/ejecutable), este botón descargará el binario real desde release/PausasActivas.exe.\r\n',
      ],
      { type: 'application/octet-stream' },
    );
    triggerBrowserDownload(demoBlob, 'PausasActivas-demo.txt');
  },
};

function triggerBrowserDownload(blob, filename) {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1500);
}
