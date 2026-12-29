<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import ConfirmDialog from '../components/ConfirmDialog.vue'
import FormField from '../components/FormField.vue'
import StatePanel from '../components/StatePanel.vue'
import { useAuthStore } from '../stores/auth'
import { useCompanionsStore } from '../stores/companions'

const auth = useAuthStore()
const companions = useCompanionsStore()
const router = useRouter()

const copyStatus = ref('idle') // idle | copied | failed
let copyTimer = null

const code = ref('')
const showRegenerateDialog = ref(false)
const regenerateNotice = ref(false)
let regenerateTimer = null
const companionToRemove = ref(null)

const user = computed(() => auth.user ?? { name: '', email: '', friend_code: '' })

const firstName = computed(() => user.value.name.trim().split(/\s+/)[0] || 'de nuevo')

const initials = computed(() => initialsOf(user.value.name))

const copyAnnouncement = computed(() => {
  if (copyStatus.value === 'copied') {
    return 'Código copiado al portapapeles.'
  }

  if (copyStatus.value === 'failed') {
    return 'No se pudo copiar el código.'
  }

  return ''
})

onMounted(() => {
  auth.clearErrors()
  companions.clearFeedback()
  companions.fetchCompanions()
})

onBeforeUnmount(() => {
  clearTimeout(copyTimer)
  clearTimeout(regenerateTimer)
})

function initialsOf(name) {
  const parts = (name ?? '').trim().split(/\s+/).filter(Boolean)

  if (parts.length === 0) {
    return '?'
  }

  const letters = parts.length > 1 ? parts[0][0] + parts[1][0] : parts[0].slice(0, 2)

  return letters.toUpperCase()
}

async function copyFriendCode() {
  clearTimeout(copyTimer)

  try {
    await navigator.clipboard.writeText(user.value.friend_code)
    copyStatus.value = 'copied'
  } catch {
    copyStatus.value = 'failed'
  }

  copyTimer = setTimeout(() => {
    copyStatus.value = 'idle'
  }, 2400)
}

function openRegenerateDialog() {
  auth.clearErrors()
  showRegenerateDialog.value = true
}

function cancelRegenerateDialog() {
  if (auth.regeneratingCode) {
    return
  }

  showRegenerateDialog.value = false
  auth.clearErrors()
}

async function confirmRegenerate() {
  const ok = await auth.regenerateFriendCode()

  if (ok) {
    showRegenerateDialog.value = false
    regenerateNotice.value = true
    clearTimeout(regenerateTimer)
    regenerateTimer = setTimeout(() => {
      regenerateNotice.value = false
    }, 3500)
  }
}

async function handleAddCompanion() {
  const added = await companions.addCompanion(code.value)

  if (added) {
    code.value = ''
  }
}

function askRemoveCompanion(companion) {
  companions.clearErrors()
  companionToRemove.value = companion
}

function cancelRemoveCompanion() {
  if (companions.removingId !== null) {
    return
  }

  companionToRemove.value = null
  companions.clearErrors()
}

async function confirmRemoveCompanion() {
  if (!companionToRemove.value) {
    return
  }

  const ok = await companions.removeCompanion(companionToRemove.value.id)

  if (ok) {
    companionToRemove.value = null
  }
}

async function handleLogout() {
  const ok = await auth.logout()

  if (ok) {
    await router.push({ name: 'home' })
  }
}
</script>

<template>
  <div class="profile">
    <header class="profile__intro">
      <h1 class="profile__title">Hola, {{ firstName }}.</h1>
      <p class="profile__lead">
        Esta es tu cuenta de ProjectDeck. Aquí tienes tus datos y tu código para compartir.
      </p>
    </header>

    <div class="profile__grid">
      <section class="account-card" aria-labelledby="account-title">
        <div class="account-card__identity">
          <span class="account-card__avatar" aria-hidden="true">{{ initials }}</span>
          <div class="account-card__who">
            <h2 id="account-title" class="account-card__name">{{ user.name }}</h2>
            <p class="account-card__email">{{ user.email }}</p>
          </div>
        </div>

        <dl class="account-card__data">
          <div class="account-card__row">
            <dt>Nombre</dt>
            <dd>{{ user.name }}</dd>
          </div>
          <div class="account-card__row">
            <dt>Correo electrónico</dt>
            <dd>{{ user.email }}</dd>
          </div>
        </dl>

        <p v-if="auth.errorMessage" class="auth-alert" role="alert">
          {{ auth.errorMessage }}
        </p>

        <button
          type="button"
          class="button button--ghost account-card__logout"
          :disabled="auth.submitting"
          @click="handleLogout"
        >
          {{ auth.submitting ? 'Cerrando sesión…' : 'Cerrar sesión' }}
        </button>
      </section>

      <section class="friend-card" aria-labelledby="friend-code-title">
        <div>
          <h2 id="friend-code-title" class="friend-card__title">Tu código de compañero</h2>
          <p class="friend-card__text">
            Es único y personal. Compártelo solo con personas de confianza: con él pueden
            agregarte como compañero.
          </p>
        </div>

        <p class="friend-card__code">{{ user.friend_code }}</p>

        <div class="friend-card__actions">
          <button type="button" class="friend-card__copy" @click="copyFriendCode">
            <svg v-if="copyStatus === 'copied'" viewBox="0 0 16 16" fill="none" aria-hidden="true">
              <path
                d="M3.2 8.4l3.1 3.1 6.5-7"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
              />
            </svg>
            <svg v-else viewBox="0 0 16 16" fill="none" aria-hidden="true">
              <rect x="5.5" y="5.5" width="8" height="8" rx="1.8" stroke="currentColor" stroke-width="1.5" />
              <path
                d="M10.5 3.8V3.3A1.3 1.3 0 0 0 9.2 2H3.8A1.8 1.8 0 0 0 2 3.8v5.4a1.3 1.3 0 0 0 1.3 1.3h.5"
                stroke="currentColor"
                stroke-width="1.5"
                stroke-linecap="round"
              />
            </svg>
            {{ copyStatus === 'copied' ? 'Copiado' : 'Copiar código' }}
          </button>

          <button
            type="button"
            class="friend-card__regenerate"
            :disabled="auth.regeneratingCode"
            @click="openRegenerateDialog"
          >
            Regenerar código
          </button>

          <span v-if="copyStatus === 'failed'" class="friend-card__status">
            No se pudo copiar. Selecciona el código y cópialo a mano.
          </span>
        </div>

        <p v-if="regenerateNotice" class="friend-card__notice" role="status">
          Código regenerado. El anterior ya no funciona.
        </p>

        <span class="sr-only" role="status" aria-live="polite">{{ copyAnnouncement }}</span>
      </section>
    </div>

    <section class="companions-card" aria-labelledby="companions-title">
      <header class="companions-card__header">
        <h2 id="companions-title" class="companions-card__title">Tus compañeros</h2>
        <p class="companions-card__lead">
          Agrega a alguien con su código de compañero. La relación es mutua y no necesita
          aprobación: los dos os veréis en vuestras listas y podréis invitaros a proyectos.
        </p>
      </header>

      <form class="companions-form" novalidate @submit.prevent="handleAddCompanion">
        <FormField
          id="companion-code"
          v-model="code"
          label="Código de compañero"
          placeholder="PD-XXXX-XXXX"
          autocomplete="off"
          :maxlength="24"
          :error="companions.fieldErrors.code?.[0] ?? ''"
        />
        <button
          type="submit"
          class="button button--primary companions-form__submit"
          :disabled="companions.saving"
        >
          {{ companions.saving ? 'Agregando…' : 'Agregar compañero' }}
        </button>
      </form>

      <p v-if="companions.errorMessage" class="auth-alert" role="alert">
        {{ companions.errorMessage }}
      </p>
      <p v-if="companions.successMessage" class="companions-success" role="status">
        {{ companions.successMessage }}
      </p>

      <div class="companions-card__list">
        <StatePanel
          v-if="companions.loading"
          tone="loading"
          title="Cargando tus compañeros…"
          text="Un momento mientras recuperamos tu lista."
        />

        <StatePanel
          v-else-if="companions.loadError"
          tone="error"
          title="No pudimos cargar tus compañeros"
          :text="companions.loadError"
        >
          <button type="button" class="button button--primary" @click="companions.fetchCompanions()">
            Reintentar
          </button>
        </StatePanel>

        <p v-else-if="companions.companions.length === 0" class="companions-empty">
          Aún no tienes compañeros. Comparte tu código y agrega a alguien con el suyo para
          empezar.
        </p>

        <ul v-else class="companions-list">
          <li v-for="companion in companions.companions" :key="companion.id" class="companion">
            <span class="companion__avatar" aria-hidden="true">{{ initialsOf(companion.name) }}</span>
            <p class="companion__name">{{ companion.name }}</p>
            <button
              type="button"
              class="button button--ghost button--sm companion__remove"
              :disabled="companions.removingId === companion.id"
              @click="askRemoveCompanion(companion)"
            >
              {{ companions.removingId === companion.id ? 'Quitando…' : 'Quitar' }}
            </button>
          </li>
        </ul>
      </div>
    </section>

    <ConfirmDialog
      v-if="showRegenerateDialog"
      title="Regenerar código de compañero"
      message="Si regeneras tu código, el anterior dejará de funcionar de inmediato. Tus compañeros actuales, tus proyectos y tus tareas no cambian."
      confirm-label="Regenerar código"
      busy-label="Regenerando…"
      :busy="auth.regeneratingCode"
      :error="auth.errorMessage"
      @confirm="confirmRegenerate"
      @cancel="cancelRegenerateDialog"
    />

    <ConfirmDialog
      v-if="companionToRemove"
      title="Quitar compañero"
      :message="`¿Quitar a ${companionToRemove.name} de tus compañeros? La relación es mutua: ${companionToRemove.name} saldrá de tus proyectos y tú de los suyos. Las tareas que tuviera asignadas en esos proyectos quedarán «Sin responsable».`"
      confirm-label="Quitar compañero"
      busy-label="Quitando…"
      :busy="companions.removingId === companionToRemove.id"
      :error="companions.errorMessage"
      @confirm="confirmRemoveCompanion"
      @cancel="cancelRemoveCompanion"
    />
  </div>
</template>

<style scoped>
.profile {
  display: flex;
  flex-direction: column;
  gap: clamp(24px, 3.4vw, 38px);
  width: min(100%, 1060px);
  margin: 0 auto;
}

.profile__title {
  font-size: clamp(2.2rem, 4.6vw, 3.5rem);
  font-weight: 700;
  line-height: 1.04;
  letter-spacing: -0.04em;
  color: var(--ink);
}

.profile__lead {
  max-width: 52ch;
  margin-top: 12px;
  font-size: 1.02rem;
  line-height: 1.6;
  color: var(--ink-soft);
}

.profile__grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1.1fr);
  gap: clamp(16px, 2vw, 22px);
  align-items: stretch;
}

.account-card {
  display: flex;
  flex-direction: column;
  gap: 20px;
  min-width: 0;
  padding: clamp(20px, 2.4vw, 28px);
  border: 1px solid var(--line);
  border-radius: 20px;
  background: var(--card);
  box-shadow: 0 18px 36px -30px rgba(19, 35, 60, 0.4);
}

.account-card__identity {
  display: flex;
  align-items: center;
  gap: 14px;
}

.account-card__avatar {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 52px;
  height: 52px;
  border-radius: 16px;
  background: var(--brand-soft);
  color: var(--brand-strong);
  font-family: var(--font-mono);
  font-size: 0.95rem;
  font-weight: 700;
  letter-spacing: 0.02em;
}

.account-card__who {
  min-width: 0;
}

.account-card__name {
  font-size: 1.2rem;
  font-weight: 700;
  letter-spacing: -0.02em;
  color: var(--ink);
  overflow-wrap: anywhere;
}

.account-card__email {
  margin-top: 2px;
  font-size: 0.9rem;
  color: var(--muted);
  overflow-wrap: anywhere;
}

.account-card__data {
  display: flex;
  flex-direction: column;
  border-top: 1px solid #e1e9f2;
}

.account-card__row {
  display: flex;
  flex-direction: column;
  gap: 3px;
  padding: 12px 0;
  border-bottom: 1px solid #e1e9f2;
}

.account-card__row dt {
  font-size: 0.78rem;
  color: var(--muted);
}

.account-card__row dd {
  font-size: 0.95rem;
  font-weight: 550;
  color: var(--ink);
  overflow-wrap: anywhere;
}

.account-card__logout {
  align-self: flex-start;
  margin-top: auto;
}

.friend-card {
  display: flex;
  flex-direction: column;
  gap: 22px;
  min-width: 0;
  padding: clamp(22px, 2.6vw, 30px);
  border-radius: 20px;
  color: #e7eef8;
  background:
    radial-gradient(circle at 100% 0%, rgba(126, 162, 255, 0.32), transparent 55%),
    var(--ink);
  box-shadow: 0 24px 48px -32px rgba(19, 35, 60, 0.7);
}

.friend-card__title {
  font-size: 1.05rem;
  font-weight: 650;
  letter-spacing: -0.015em;
  color: #f8fafd;
}

.friend-card__text {
  max-width: 44ch;
  margin-top: 8px;
  font-size: 0.9rem;
  line-height: 1.55;
  color: #b9c7dc;
}

.friend-card__code {
  padding: 18px 16px;
  border: 1px dashed rgba(231, 238, 248, 0.28);
  border-radius: 14px;
  background: rgba(8, 18, 34, 0.35);
  color: #f8fafd;
  font-family: var(--font-mono);
  font-size: clamp(1.5rem, 3.6vw, 2.05rem);
  font-weight: 600;
  letter-spacing: 0.06em;
  text-align: center;
  overflow-wrap: anywhere;
  user-select: all;
}

.friend-card__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  margin-top: auto;
}

.friend-card__copy {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 10px 16px;
  border: 1px solid #f6f9fd;
  border-radius: 10px;
  background: #f6f9fd;
  color: var(--ink);
  font-size: 0.88rem;
  font-weight: 650;
  cursor: pointer;
  transition:
    background-color 0.15s ease,
    transform 0.15s ease;
}

.friend-card__copy:hover {
  background: #ffffff;
}

.friend-card__copy:active {
  transform: translateY(1px);
}

.friend-card__copy:focus-visible,
.friend-card__regenerate:focus-visible {
  outline: 2px solid #7ea2ff;
  outline-offset: 3px;
}

.friend-card__copy svg {
  width: 15px;
  height: 15px;
}

.friend-card__regenerate {
  display: inline-flex;
  align-items: center;
  padding: 10px 15px;
  border: 1px solid rgba(231, 238, 248, 0.38);
  border-radius: 10px;
  background: transparent;
  color: #e7eef8;
  font-size: 0.88rem;
  font-weight: 600;
  cursor: pointer;
  transition:
    background-color 0.15s ease,
    border-color 0.15s ease;
}

.friend-card__regenerate:hover:not(:disabled) {
  border-color: rgba(231, 238, 248, 0.65);
  background: rgba(231, 238, 248, 0.12);
}

.friend-card__regenerate:disabled {
  opacity: 0.65;
  cursor: progress;
}

.friend-card__status {
  font-size: 0.82rem;
  line-height: 1.4;
  color: #f3c266;
}

.friend-card__notice {
  margin: -6px 0 0;
  font-size: 0.82rem;
  line-height: 1.45;
  color: #8fe3c0;
}

.companions-card {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
  padding: clamp(20px, 2.6vw, 28px);
  border: 1px solid var(--line);
  border-radius: 20px;
  background: var(--card);
  box-shadow: 0 18px 36px -30px rgba(19, 35, 60, 0.4);
}

.companions-card__title {
  font-size: 1.2rem;
  font-weight: 700;
  letter-spacing: -0.02em;
  color: var(--ink);
}

.companions-card__lead {
  max-width: 72ch;
  margin-top: 6px;
  font-size: 0.92rem;
  line-height: 1.55;
  color: var(--muted);
}

.companions-form {
  display: flex;
  align-items: flex-start;
  gap: 10px;
}

.companions-form :deep(.field) {
  flex: 1;
  min-width: 0;
}

.companions-form :deep(#companion-code) {
  font-family: var(--font-mono);
  font-size: 0.9rem;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.companions-form__submit {
  flex-shrink: 0;
  margin-top: 27px;
  padding-block: 10px;
}

.companions-success {
  padding: 10px 13px;
  border: 1px solid #bfe6d5;
  border-radius: 10px;
  background: var(--done-soft);
  color: #0b5c40;
  font-size: 0.86rem;
  line-height: 1.45;
}

.companions-card__list {
  min-width: 0;
}

.companions-empty {
  margin: 0;
  padding: 18px;
  border: 1px dashed #b9c9dc;
  border-radius: 14px;
  background: rgba(248, 250, 253, 0.84);
  color: var(--muted);
  font-size: 0.9rem;
  line-height: 1.55;
  text-align: center;
}

.companions-list {
  margin: 0;
  padding: 0;
  overflow: hidden;
  border: 1px solid #e1e9f2;
  border-radius: 14px;
  list-style: none;
}

.companion {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 11px 14px;
  background: #ffffff;
}

.companion + .companion {
  border-top: 1px solid #e1e9f2;
}

.companion__avatar {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 36px;
  height: 36px;
  border-radius: 12px;
  background: var(--brand-soft);
  color: var(--brand-strong);
  font-family: var(--font-mono);
  font-size: 0.76rem;
  font-weight: 700;
  letter-spacing: 0.02em;
}

.companion__name {
  flex: 1;
  min-width: 0;
  margin: 0;
  font-size: 0.94rem;
  font-weight: 600;
  color: var(--ink);
  overflow-wrap: anywhere;
}

.companion__remove {
  flex-shrink: 0;
  border-color: #efc4c4;
  color: var(--danger);
}

.companion__remove:hover:not(:disabled) {
  border-color: #e4b0b0;
  background: var(--danger-soft);
}

@media (max-width: 820px) {
  .profile__grid {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 560px) {
  .companions-form {
    flex-direction: column;
    align-items: stretch;
  }

  .companions-form__submit {
    width: 100%;
    margin-top: 0;
  }
}
</style>
