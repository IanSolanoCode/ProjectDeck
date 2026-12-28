import axios from 'axios'

const fallbackUrl = 'http://localhost:8000/api'

export const API_BASE_URL = (import.meta.env.VITE_API_URL || fallbackUrl).replace(/\/+$/, '')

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

export default api
