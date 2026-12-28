import api from './api'

/**
 * Comprueba que la API esté en pie y si puede hablar con MySQL.
 * Devuelve la promesa de axios; el error HTTP 503 también trae JSON útil.
 */
export function getHealth() {
  return api.get('/health')
}
