<script setup>
import { computed, onMounted, reactive } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AuthLayout from '../components/AuthLayout.vue'
import FormField from '../components/FormField.vue'
import GoogleAuthButton from '../components/GoogleAuthButton.vue'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const form = reactive({
  email: '',
  password: '',
})

const googleErrorMessages = {
  email_exists: 'Ya existe una cuenta con este correo. Inicia sesión con tu contraseña.',
  account_conflict: 'Esta cuenta ya está vinculada con otro acceso de Google.',
  email_unverified: 'Google no ha podido verificar tu correo electrónico. Prueba con otra cuenta.',
  cancelled: 'Cancelaste el acceso con Google. Puedes intentarlo de nuevo o entrar con tu contraseña.',
  unavailable: 'El inicio de sesión con Google no está disponible en este momento.',
  failed: 'No pudimos completar el inicio de sesión con Google. Inténtalo de nuevo.',
}

// Solo aceptamos rutas internas como destino tras iniciar sesión.
const redirectPath = computed(() => {
  const target = route.query.redirect

  if (typeof target === 'string' && target.startsWith('/') && !target.startsWith('//')) {
    return target
  }

  return '/proyectos'
})

const googleError = computed(() => {
  const code = route.query.google_error

  if (typeof code !== 'string' || code === '') {
    return ''
  }

  return googleErrorMessages[code] ?? googleErrorMessages.failed
})

onMounted(() => {
  auth.clearErrors()
})

async function handleSubmit() {
  const ok = await auth.login({ email: form.email, password: form.password })

  if (ok) {
    await router.push(redirectPath.value)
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
    <p v-if="googleError" class="auth-alert" role="alert">
      {{ googleError }}
    </p>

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

    <div class="auth-divider" aria-hidden="true"><span>o</span></div>
    <GoogleAuthButton :redirect="redirectPath" />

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

.auth-divider {
  display: flex;
  align-items: center;
  gap: 12px;
  margin: 18px 0 14px;
  color: var(--muted);
  font-size: 0.8rem;
}

.auth-divider::before,
.auth-divider::after {
  content: '';
  flex: 1;
  height: 1px;
  background: #dbe5f0;
}
</style>
