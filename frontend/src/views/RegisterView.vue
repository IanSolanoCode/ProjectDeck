<script setup>
import { onMounted, reactive } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import AuthLayout from '../components/AuthLayout.vue'
import FormField from '../components/FormField.vue'
import GoogleAuthButton from '../components/GoogleAuthButton.vue'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()

const form = reactive({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
})

onMounted(() => {
  auth.clearErrors()
})

async function handleSubmit() {
  const ok = await auth.register({
    name: form.name,
    email: form.email,
    password: form.password,
    password_confirmation: form.password_confirmation,
  })

  if (ok) {
    await router.push({ name: 'projects' })
  }
}
</script>

<template>
  <AuthLayout
    title="Crea tu cuenta"
    subtitle="Empieza a organizar tus proyectos y recibe tu código de compañero."
    aside-title="Un tablero para lo que estás construyendo."
    aside-text="Crea tu cuenta, guarda tu espacio de trabajo y comparte tu código cuando quieras."
  >
    <form class="auth-form" novalidate @submit.prevent="handleSubmit">
      <p v-if="auth.errorMessage" class="auth-alert" role="alert">
        {{ auth.errorMessage }}
      </p>

      <FormField
        id="register-name"
        v-model="form.name"
        label="Nombre"
        autocomplete="name"
        :error="auth.fieldErrors.name?.[0] ?? ''"
        required
        autofocus
      />

      <FormField
        id="register-email"
        v-model="form.email"
        label="Correo electrónico"
        type="email"
        autocomplete="email"
        :error="auth.fieldErrors.email?.[0] ?? ''"
        required
      />

      <FormField
        id="register-password"
        v-model="form.password"
        label="Contraseña"
        type="password"
        autocomplete="new-password"
        hint="Mínimo 8 caracteres."
        :error="auth.fieldErrors.password?.[0] ?? ''"
        required
      />

      <FormField
        id="register-password-confirmation"
        v-model="form.password_confirmation"
        label="Repite la contraseña"
        type="password"
        autocomplete="new-password"
        :error="auth.fieldErrors.password_confirmation?.[0] ?? ''"
        required
      />

      <button type="submit" class="button button--primary auth-form__submit" :disabled="auth.submitting">
        {{ auth.submitting ? 'Creando cuenta…' : 'Crear cuenta' }}
      </button>
    </form>

    <div class="auth-divider" aria-hidden="true"><span>o</span></div>
    <GoogleAuthButton />

    <template #footer>
      <p>
        ¿Ya tienes una cuenta?
        <RouterLink :to="{ name: 'login' }" class="text-link">Inicia sesión</RouterLink>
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
