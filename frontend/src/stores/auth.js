import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { normalizeApiError } from '../services/api'
import {
  fetchCurrentUser,
  login as loginRequest,
  logout as logoutRequest,
  regenerateFriendCode as regenerateFriendCodeRequest,
  register as registerRequest,
} from '../services/auth'

export const useAuthStore = defineStore('auth', () => {
  const user = ref(null)
  const initialized = ref(false)
  const loading = ref(false)
  const submitting = ref(false)
  const regeneratingCode = ref(false)
  const errorMessage = ref('')
  const fieldErrors = ref({})

  const isAuthenticated = computed(() => user.value !== null)

  function clearErrors() {
    errorMessage.value = ''
    fieldErrors.value = {}
  }

  function applyApiError(error) {
    const { status, message, fieldErrors: fields } = normalizeApiError(error)

    fieldErrors.value = fields

    // En errores de validación (422) el mensaje va junto a cada campo.
    const hasFieldErrors = Object.keys(fields).length > 0
    errorMessage.value = status === 422 && hasFieldErrors ? '' : message
  }

  /**
   * Recupera la sesión al cargar la app: pregunta al backend quién es el usuario.
   * Un 401 significa "invitado", no un error que deba verse en pantalla.
   */
  async function bootstrap() {
    if (initialized.value) {
      return
    }

    loading.value = true

    try {
      user.value = await fetchCurrentUser()
    } catch (error) {
      user.value = null

      if (error.response?.status !== 401) {
        applyApiError(error)
      }
    } finally {
      initialized.value = true
      loading.value = false
    }
  }

  async function register(payload) {
    clearErrors()
    submitting.value = true

    try {
      user.value = await registerRequest(payload)
      initialized.value = true

      return true
    } catch (error) {
      applyApiError(error)

      return false
    } finally {
      submitting.value = false
    }
  }

  async function login(credentials) {
    clearErrors()
    submitting.value = true

    try {
      user.value = await loginRequest(credentials)
      initialized.value = true

      return true
    } catch (error) {
      applyApiError(error)

      return false
    } finally {
      submitting.value = false
    }
  }

  /**
   * Regenera el código de compañero propio. El código anterior deja de funcionar.
   */
  async function regenerateFriendCode() {
    clearErrors()
    regeneratingCode.value = true

    try {
      user.value = await regenerateFriendCodeRequest()

      return true
    } catch (error) {
      applyApiError(error)

      return false
    } finally {
      regeneratingCode.value = false
    }
  }

  /**
   * Limpia la sesión en el cliente cuando el backend responde 401.
   */
  function invalidateSession() {
    user.value = null
    initialized.value = true
    clearErrors()
  }

  async function logout() {
    clearErrors()
    submitting.value = true

    try {
      await logoutRequest()
    } catch (error) {
      // Si la sesión ya había caducado (401), el resultado práctico es el mismo: cerrar sesión.
      if (error.response?.status !== 401) {
        applyApiError(error)
        submitting.value = false

        return false
      }
    }

    user.value = null
    submitting.value = false

    return true
  }

  return {
    user,
    initialized,
    loading,
    submitting,
    regeneratingCode,
    errorMessage,
    fieldErrors,
    isAuthenticated,
    bootstrap,
    register,
    login,
    logout,
    regenerateFriendCode,
    invalidateSession,
    clearErrors,
  }
})
