import api, { ensureCsrfCookie } from './api'

export async function fetchCompanions() {
  const { data } = await api.get('/companions')

  return data.data
}

export async function addCompanion(code) {
  await ensureCsrfCookie()
  const { data } = await api.post('/companions', { code })

  return data.data
}

export async function removeCompanion(id) {
  await ensureCsrfCookie()
  await api.delete(`/companions/${id}`)
}
