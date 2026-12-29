import { ref } from 'vue'
import { defineStore } from 'pinia'
import { normalizeApiError } from '../services/api'
import {
  addCompanion as addCompanionRequest,
  fetchCompanions as fetchCompanionsRequest,
  removeCompanion as removeCompanionRequest,
} from '../services/companions'

export const useCompanionsStore = defineStore('companions', () => {
  const companions = ref([])
  const loading = ref(false)
  const loadError = ref('')
  const saving = ref(false)
  const removingId = ref(null)
  const errorMessage = ref('')
  const fieldErrors = ref({})
  const successMessage = ref('')

  function clearErrors() {
    errorMessage.value = ''
    fieldErrors.value = {}
  }

  function clearFeedback() {
    clearErrors()
    successMessage.value = ''
  }

  function applyApiError(error) {
    const { status, message, fieldErrors: fields } = normalizeApiError(error)

    fieldErrors.value = fields

    const hasFieldErrors = Object.keys(fields).length > 0
    errorMessage.value = status === 422 && hasFieldErrors ? '' : message
  }

  async function fetchCompanions() {
    loading.value = true
    loadError.value = ''
    companions.value = []

    try {
      companions.value = await fetchCompanionsRequest()

      return true
    } catch (error) {
      loadError.value = normalizeApiError(error).message

      return false
    } finally {
      loading.value = false
    }
  }

  async function addCompanion(code) {
    clearFeedback()
    saving.value = true

    try {
      const companion = await addCompanionRequest(code)

      companions.value = [...companions.value, companion].sort((a, b) =>
        a.name.localeCompare(b.name, 'es'),
      )
      successMessage.value = `${companion.name} ya es tu compañero.`

      return companion
    } catch (error) {
      applyApiError(error)

      return null
    } finally {
      saving.value = false
    }
  }

  async function removeCompanion(id) {
    clearFeedback()
    removingId.value = id

    try {
      await removeCompanionRequest(id)
      companions.value = companions.value.filter((companion) => companion.id !== id)

      return true
    } catch (error) {
      applyApiError(error)

      return false
    } finally {
      removingId.value = null
    }
  }

  function clear() {
    companions.value = []
    loading.value = false
    loadError.value = ''
    saving.value = false
    removingId.value = null
    clearFeedback()
  }

  return {
    companions,
    loading,
    loadError,
    saving,
    removingId,
    errorMessage,
    fieldErrors,
    successMessage,
    clearErrors,
    clearFeedback,
    fetchCompanions,
    addCompanion,
    removeCompanion,
    clear,
  }
})
