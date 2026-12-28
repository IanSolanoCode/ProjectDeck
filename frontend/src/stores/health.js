import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { getHealth } from '../services/health'

export const useHealthStore = defineStore('health', () => {
  const loading = ref(false)
  const checkedAt = ref(null)
  const payload = ref(null)
  const httpStatus = ref(null)
  const requestError = ref(null)
  const offline = ref(false)

  const databaseConnected = computed(() => payload.value?.database?.connected === true)

  /**
   * checking   → aún no hay primera respuesta
   * ok         → API y MySQL conectados
   * degraded   → la API responde, pero MySQL no
   * offline    → no hubo respuesta de la API
   * error      → respuesta HTTP sin el JSON esperado
   */
  const state = computed(() => {
    if (!checkedAt.value) return 'checking'
    if (payload.value) return databaseConnected.value ? 'ok' : 'degraded'
    if (offline.value) return 'offline'
    return 'error'
  })

  async function check() {
    loading.value = true
    requestError.value = null
    offline.value = false

    try {
      const response = await getHealth()
      payload.value = response.data
      httpStatus.value = response.status
    } catch (error) {
      httpStatus.value = error.response?.status ?? null

      if (error.response) {
        const body = error.response.data
        payload.value = body && typeof body === 'object' ? body : null
        requestError.value = `La API respondió con HTTP ${error.response.status}.`
      } else {
        payload.value = null
        offline.value = true
        requestError.value = error.message
      }
    } finally {
      checkedAt.value = new Date()
      loading.value = false
    }
  }

  return {
    loading,
    checkedAt,
    payload,
    httpStatus,
    requestError,
    databaseConnected,
    state,
    check,
  }
})
