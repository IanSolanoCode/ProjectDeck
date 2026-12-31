import { ref } from 'vue'
import { defineStore } from 'pinia'
import { normalizeApiError } from '../services/api'
import {
  createTask as createTaskRequest,
  deleteTask as deleteTaskRequest,
  fetchTasks as fetchTasksRequest,
  moveTask as moveTaskRequest,
  updateTask as updateTaskRequest,
} from '../services/tasks'

export const useTasksStore = defineStore('tasks', () => {
  const tasks = ref([])
  const loading = ref(false)
  const saving = ref(false)
  const deleting = ref(false)
  const updatingStatusId = ref(null)
  const movingTaskId = ref(null)
  const errorMessage = ref('')
  const fieldErrors = ref({})
  const boardError = ref('')
  const statusError = ref('')
  const statusErrorTaskId = ref(null)

  function clearErrors() {
    errorMessage.value = ''
    fieldErrors.value = {}
  }

  function clearBoardError() {
    boardError.value = ''
  }

  function clearStatusError() {
    statusError.value = ''
    statusErrorTaskId.value = null
  }

  function applyApiError(error) {
    const { status, message, fieldErrors: fields } = normalizeApiError(error)

    fieldErrors.value = fields

    const hasFieldErrors = Object.keys(fields).length > 0
    errorMessage.value = status === 422 && hasFieldErrors ? '' : message
  }

  function replaceTask(updated) {
    const index = tasks.value.findIndex((task) => task.id === updated.id)

    if (index !== -1) {
      tasks.value.splice(index, 1, updated)
    }
  }

  async function fetchTasks(projectId) {
    clearErrors()
    clearStatusError()
    clearBoardError()
    loading.value = true
    tasks.value = []

    try {
      tasks.value = await fetchTasksRequest(projectId)

      return true
    } catch (error) {
      applyApiError(error)

      return false
    } finally {
      loading.value = false
    }
  }

  /**
   * Vuelve a pedir las tareas al servidor sin mostrar la pantalla de carga.
   * Se usa tras un error de /move para enseñar lo que realmente quedó guardado.
   */
  async function refreshTasks(projectId) {
    try {
      tasks.value = await fetchTasksRequest(projectId)

      return true
    } catch {
      return false
    }
  }

  async function createTask(projectId, payload) {
    clearErrors()
    clearBoardError()
    saving.value = true

    try {
      const task = await createTaskRequest(projectId, payload)

      tasks.value.push(task)

      return task
    } catch (error) {
      applyApiError(error)

      return null
    } finally {
      saving.value = false
    }
  }

  async function updateTask(projectId, taskId, payload) {
    clearErrors()
    clearBoardError()
    saving.value = true

    try {
      const task = await updateTaskRequest(projectId, taskId, payload)
      replaceTask(task)

      // Si cambió el estado, el backend pudo renumerar el carril origen.
      await refreshTasks(projectId)

      return task
    } catch (error) {
      applyApiError(error)

      return null
    } finally {
      saving.value = false
    }
  }

  /**
   * Arrastrar y soltar: el backend devuelve el tablero completo ya normalizado
   * (incluido el estado real si la regla lo cambió, p. ej. En revisión → Aprobada).
   */
  async function moveTask(projectId, taskId, payload) {
    clearBoardError()
    movingTaskId.value = taskId

    try {
      tasks.value = await moveTaskRequest(projectId, taskId, payload)

      return true
    } catch (error) {
      const { message } = normalizeApiError(error)
      boardError.value = message

      return false
    } finally {
      movingTaskId.value = null
    }
  }

  /**
   * Cambio de estado desde el selector de la tarjeta.
   * Usa /move sin posición: el backend añade la tarea al final del carril destino,
   * aplica las reglas de rol/estado y renumera el carril origen.
   */
  async function updateTaskStatus(projectId, taskId, status) {
    clearStatusError()
    clearBoardError()
    updatingStatusId.value = taskId

    try {
      // El tablero completo ya normalizado sustituye al estado local.
      tasks.value = await moveTaskRequest(projectId, taskId, { status })

      return true
    } catch (error) {
      const { message, fieldErrors: fields } = normalizeApiError(error)
      statusErrorTaskId.value = taskId
      statusError.value = fields.status?.[0] ?? fields.comment?.[0] ?? message

      return false
    } finally {
      updatingStatusId.value = null
    }
  }

  async function deleteTask(projectId, taskId) {
    clearErrors()
    clearBoardError()
    deleting.value = true

    try {
      await deleteTaskRequest(projectId, taskId)
      tasks.value = tasks.value.filter((task) => task.id !== taskId)

      if (statusErrorTaskId.value === taskId) {
        clearStatusError()
      }

      // El backend renumera el carril; sincronizamos posiciones reales.
      await refreshTasks(projectId)

      return true
    } catch (error) {
      applyApiError(error)

      return false
    } finally {
      deleting.value = false
    }
  }

  function clear() {
    tasks.value = []
    loading.value = false
    saving.value = false
    deleting.value = false
    updatingStatusId.value = null
    movingTaskId.value = null
    clearErrors()
    clearBoardError()
    clearStatusError()
  }

  return {
    tasks,
    loading,
    saving,
    deleting,
    updatingStatusId,
    movingTaskId,
    errorMessage,
    fieldErrors,
    boardError,
    statusError,
    statusErrorTaskId,
    clearErrors,
    clearBoardError,
    clearStatusError,
    fetchTasks,
    refreshTasks,
    createTask,
    updateTask,
    moveTask,
    updateTaskStatus,
    deleteTask,
    clear,
  }
})
