import api, { ensureCsrfCookie } from './api'

export async function fetchTasks(projectId) {
  const { data } = await api.get(`/projects/${projectId}/tasks`)

  return data.data
}

export async function createTask(projectId, payload) {
  await ensureCsrfCookie()
  const { data } = await api.post(`/projects/${projectId}/tasks`, payload)

  return data.data
}

export async function updateTask(projectId, taskId, payload) {
  await ensureCsrfCookie()
  const { data } = await api.patch(`/projects/${projectId}/tasks/${taskId}`, payload)

  return data.data
}

/**
 * Mueve una tarea en el tablero (carril e índice) y devuelve el tablero completo normalizado.
 */
export async function moveTask(projectId, taskId, payload) {
  await ensureCsrfCookie()
  const { data } = await api.patch(`/projects/${projectId}/tasks/${taskId}/move`, payload)

  return data.data
}

export async function deleteTask(projectId, taskId) {
  await ensureCsrfCookie()
  await api.delete(`/projects/${projectId}/tasks/${taskId}`)
}
