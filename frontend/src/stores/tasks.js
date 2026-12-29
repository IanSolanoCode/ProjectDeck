import { ref } from 'vue'
import { defineStore } from 'pinia'
import { normalizeApiError } from '../services/api'
import {
  createTask as createTaskRequest,
  deleteTask as deleteTaskRequest,
  fetchTasks as fetchTasksRequest,
  updateTask as updateTaskRequest,
} from '../services/tasks'

export const useTasksStore = defineStore('tasks', () => {
  const tasks = ref([])
  const loading = ref(false)
  const saving = ref(false)
  const deleting = ref(false)
  const updatingStatusId = ref(null)
  const errorMessage = ref('')
  const fieldErrors = ref({})
  const statusError = ref('')
  const statusErrorTaskId = ref(null)

  function clearErrors() {
    errorMessage.value = ''
    fieldErrors.value = {}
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

  async function createTask(projectId, payload) {
    clearErrors()
    saving.value = true

    try {
      const task = await createTaskRequest(projectId, payload)

      // El backend devuelve las tareas ordenadas de la más antigua a la más nueva.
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
    saving.value = true

    try {
      const task = await updateTaskRequest(projectId, taskId, payload)
      replaceTask(task)

      return task
    } catch (error) {
      applyApiError(error)

      return null
    } finally {
      saving.value = false
    }
  }

  /**
   * Cambio rápido de estado desde el selector de la tarjeta.
   */
  async function updateTaskStatus(projectId, taskId, status) {
    clearStatusError()
    updatingStatusId.value = taskId

    try {
      const task = await updateTaskRequest(projectId, taskId, { status })
      replaceTask(task)

      return task
    } catch (error) {
      const { message } = normalizeApiError(error)
      statusErrorTaskId.value = taskId
      statusError.value = message

      return null
    } finally {
      updatingStatusId.value = null
    }
  }

  async function deleteTask(projectId, taskId) {
    clearErrors()
    deleting.value = true

    try {
      await deleteTaskRequest(projectId, taskId)
      tasks.value = tasks.value.filter((task) => task.id !== taskId)

      if (statusErrorTaskId.value === taskId) {
        clearStatusError()
      }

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
    clearErrors()
    clearStatusError()
  }

  return {
    tasks,
    loading,
    saving,
    deleting,
    updatingStatusId,
    errorMessage,
    fieldErrors,
    statusError,
    statusErrorTaskId,
    clearErrors,
    clearStatusError,
    fetchTasks,
    createTask,
    updateTask,
    updateTaskStatus,
    deleteTask,
    clear,
  }
})
