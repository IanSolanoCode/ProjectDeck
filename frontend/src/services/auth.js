import api, { ensureCsrfCookie } from './api'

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
