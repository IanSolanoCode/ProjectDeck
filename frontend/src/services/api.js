import axios from 'axios'

const fallbackUrl = 'http://localhost:8000/api'

export const API_BASE_URL = (import.meta.env.VITE_API_URL || fallbackUrl).replace(/\/+$/, '')

// Raíz del backend (sin el prefijo /api): ahí vive /sanctum/csrf-cookie.
export const BACKEND_URL = API_BASE_URL.replace(/\/api$/, '')

/**
 * Cliente HTTP de ProjectDeck.
 *
 * - withCredentials: envía y acepta cookies de sesión (Sanctum SPA).
 * - withXSRFToken: adjunta X-XSRF-TOKEN leyendo la cookie XSRF-TOKEN.
 */
const api = axios.create({
  baseURL: API_BASE_URL,
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: 'XSRF-TOKEN',
  xsrfHeaderName: 'X-XSRF-TOKEN',
  headers: {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
})

let unauthorizedHandler = null

/**
 * Registra qué hacer cuando una petición protegida responde 401 (sesión caducada).
 * Se configura en main.js para no acoplar este servicio al router ni a Pinia.
 */
export function setUnauthorizedHandler(handler) {
  unauthorizedHandler = handler
}

api.interceptors.response.use(
  (response) => response,
  (error) => {
    const status = error.response?.status
    const url = error.config?.url ?? ''

    // /user es la comprobación inicial de sesión y /logout ya se maneja en el store.
    const isSessionCheck = url.endsWith('/user')
    const isLogout = url.endsWith('/logout')

    if (status === 401 && unauthorizedHandler && !isSessionCheck && !isLogout) {
      unauthorizedHandler(error)
    }

    return Promise.reject(error)
  },
)

/**
 * Pide a Sanctum la cookie XSRF-TOKEN. Hay que llamarla antes de cualquier
 * POST, PUT, PATCH o DELETE: axios reenviará su valor como X-XSRF-TOKEN.
 */
export function ensureCsrfCookie() {
  return axios.get(`${BACKEND_URL}/sanctum/csrf-cookie`, {
    withCredentials: true,
    headers: { Accept: 'application/json' },
  })
}

/**
 * Convierte un error de axios en { status, message, fieldErrors } para la UI.
 */
export function normalizeApiError(error) {
  if (!error.response) {
    return {
      status: null,
      message: 'No se pudo conectar con el servidor. Comprueba tu conexión e inténtalo de nuevo.',
      fieldErrors: {},
    }
  }

  const { status, data } = error.response
  const fieldErrors =
    data?.errors && typeof data.errors === 'object' && !Array.isArray(data.errors) ? data.errors : {}

  let message = typeof data?.message === 'string' ? data.message : ''

  if (status === 419) {
    message = 'Tu sesión de seguridad expiró. Recarga la página e inténtalo de nuevo.'
  } else if (status >= 500) {
    message = 'El servidor tuvo un problema. Inténtalo de nuevo en unos minutos.'
  } else if (!message) {
    message =
      status === 429
        ? 'Demasiados intentos. Espera un momento antes de volver a intentarlo.'
        : 'No se pudo completar la solicitud.'
  }

  return { status, message, fieldErrors }
}

export default api
