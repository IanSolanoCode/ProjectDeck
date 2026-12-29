import api, { ensureCsrfCookie } from './api'

export async function fetchProjects() {
  const { data } = await api.get('/projects')

  return data.data
}

export async function fetchProject(id) {
  const { data } = await api.get(`/projects/${id}`)

  return data.data
}

export async function createProject(payload) {
  await ensureCsrfCookie()
  const { data } = await api.post('/projects', payload)

  return data.data
}

export async function updateProject(id, payload) {
  await ensureCsrfCookie()
  const { data } = await api.patch(`/projects/${id}`, payload)

  return data.data
}

export async function deleteProject(id) {
  await ensureCsrfCookie()
  await api.delete(`/projects/${id}`)
}

export async function addProjectMember(projectId, userId) {
  await ensureCsrfCookie()
  const { data } = await api.post(`/projects/${projectId}/members`, { user_id: userId })

  return data.data
}

export async function removeProjectMember(projectId, userId) {
  await ensureCsrfCookie()
  await api.delete(`/projects/${projectId}/members/${userId}`)
}
