<script setup>
import { onMounted, reactive } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AuthLayout from '../components/AuthLayout.vue'
import FormField from '../components/FormField.vue'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const form = reactive({
  email: '',
  password: '',
})

onMounted(() => {
  auth.clearErrors()
})

// Solo aceptamos rutas internas como destino tras iniciar sesión.
function redirectTarget() {
  const target = route.query.redirect

  if (typeof target === 'string' && target.startsWith('/') && !target.startsWith('//')) {
    return target
  }

  return { name: 'projects' }
}

async function handleSubmit() {
  const ok = await auth.login({ email: form.email, password: form.password })

  if (ok) {
    await router.push(redirectTarget())
  }
}
</script>

<template>
  <AuthLayout
    title="Inicia sesión"
    subtitle="Entra para organizar tus proyectos, tus tareas y tu perfil."
    aside-title="Tu tablero te está esperando."
    aside-text="Vuelve a tus proyectos y sigue justo donde los dejaste."
  >
    <form class="auth-form" novalidate @submit.prevent="handleSubmit">
      <p v-if="auth.errorMessage" class="auth-alert" role="alert">
        {{ auth.errorMessage }}
      </p>

      <FormField
        id="login-email"
        v-model="form.email"
        label="Correo electrónico"
        type="email"
        autocomplete="email"
        :error="auth.fieldErrors.email?.[0] ?? ''"
        required
        autofocus
      />

      <FormField
        id="login-password"
        v-model="form.password"
        label="Contraseña"
        type="password"
        autocomplete="current-password"
        :error="auth.fieldErrors.password?.[0] ?? ''"
        required
      />

      <button type="submit" class="button button--primary auth-form__submit" :disabled="auth.submitting">
        {{ auth.submitting ? 'Entrando…' : 'Iniciar sesión' }}
      </button>
    </form>

    <template #footer>
      <p>
        ¿Aún no tienes cuenta?
        <RouterLink :to="{ name: 'register' }" class="text-link">Crear una cuenta</RouterLink>
      </p>
    </template>
  </AuthLayout>
</template>

<style scoped>
.auth-form__submit {
  width: 100%;
  margin-top: 4px;
  padding-block: 12px;
}
</style>
