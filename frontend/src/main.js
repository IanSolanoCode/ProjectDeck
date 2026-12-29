import { createApp } from 'vue'
import { createPinia } from 'pinia'
import '@fontsource-variable/bricolage-grotesque'
import '@fontsource-variable/jetbrains-mono'
import './style.css'
import App from './App.vue'
import router from './router'
import { setUnauthorizedHandler } from './services/api'
import { useAuthStore } from './stores/auth'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)
app.use(router)

// Si la sesión caduca mientras se usa la app, limpiamos el usuario y volvemos al login.
setUnauthorizedHandler(() => {
  const auth = useAuthStore(pinia)

  if (!auth.isAuthenticated) {
    return
  }

  auth.invalidateSession()

  const current = router.currentRoute.value
  if (current.meta.requiresAuth) {
    router.push({ name: 'login', query: { redirect: current.fullPath } })
  }
})

app.mount('#app')
