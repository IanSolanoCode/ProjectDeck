import api, { BACKEND_URL, ensureCsrfCookie } from './api'

/**
 * URL para iniciar sesión con Google. Es una navegación de página completa
 * al backend (no una petición axios): el backend redirige a Google y vuelve a la SPA.
 */
export function googleAuthUrl(redirect = '/proyectos') {
  const target =
    typeof redirect === 'string' &&
    redirect.startsWith('/') &&
    !redirect.startsWith('//') &&
    !redirect.includes('\\')
      ? redirect
      : '/proyectos'

  return `${BACKEND_URL}/auth/google?redirect=${encodeURIComponent(target)}`
}

/**
 * Crea una cuenta e inicia la sesión. Devuelve el usuario (con su friend_code).
 */
export async function register(payload) {
  await ensureCsrfCookie()
  const { data } = await api.post('/register', payload)

  return data.data
}

/**
 * Inicia sesión con correo y contraseña. Devuelve el usuario.
 */
export async function login(credentials) {
  await ensureCsrfCookie()
  const { data } = await api.post('/login', credentials)

  return data.data
}

/**
 * Cierra la sesión actual en el backend.
 */
export async function logout() {
  await ensureCsrfCookie()
  await api.post('/logout')
}

/**
 * Regenera el código de compañero del usuario actual. El anterior deja de funcionar.
 */
export async function regenerateFriendCode() {
  await ensureCsrfCookie()
  const { data } = await api.post('/friend-code/regenerate')

  return data.data
}

/**
 * Devuelve el usuario de la sesión actual o lanza 401 si no hay sesión.
 */
export async function fetchCurrentUser() {
  const { data } = await api.get('/user')

  return data.data
}
