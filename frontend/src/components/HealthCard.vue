<script setup>
import { computed, onMounted } from 'vue'
import { API_BASE_URL } from '../services/api'
import { useHealthStore } from '../stores/health'

const health = useHealthStore()

const endpoint = `${API_BASE_URL}/health`
const timeFormatter = new Intl.DateTimeFormat('es', {
  hour: '2-digit',
  minute: '2-digit',
  second: '2-digit',
})

onMounted(() => {
  health.check()
})

const stateMeta = computed(() => {
  switch (health.state) {
    case 'ok':
      return { tone: 'ok', label: 'Todo conectado', api: 'Responde', database: 'Conectada' }
    case 'degraded':
      return { tone: 'warn', label: 'Falta conectar MySQL', api: 'Responde', database: 'Sin conexión' }
    case 'offline':
      return { tone: 'danger', label: 'API sin respuesta', api: 'Sin respuesta', database: 'Sin comprobar' }
    case 'error':
      return { tone: 'danger', label: 'Respuesta inesperada', api: 'Con error', database: 'Sin comprobar' }
    default:
      return { tone: 'idle', label: 'Comprobando', api: 'Comprobando', database: 'Comprobando' }
  }
})

const apiTone = computed(() => {
  if (health.state === 'ok' || health.state === 'degraded') return 'is-ok'
  if (health.state === 'offline' || health.state === 'error') return 'is-bad'
  return 'is-idle'
})

const databaseTone = computed(() => {
  if (health.state === 'ok') return 'is-ok'
  if (health.state === 'degraded') return 'is-bad'
  return 'is-idle'
})

const formattedCheckedAt = computed(() =>
  health.checkedAt ? timeFormatter.format(health.checkedAt) : '',
)

const rawResponse = computed(() => {
  if (health.payload) {
    return JSON.stringify(health.payload, null, 2)
  }
  if (health.state === 'checking') {
    return `// Esperando respuesta de ${endpoint}`
  }
  return `// ${health.requestError ?? 'Sin respuesta de la API.'}`
})

function recheck() {
  health.check()
}
</script>

<template>
  <section class="health-card" aria-labelledby="health-title" :aria-busy="health.loading">
    <header class="health-card__header">
      <div class="health-card__heading">
        <h3 id="health-title" class="health-card__title">Estado de la conexión</h3>
        <span
          class="status-badge"
          :class="`status-badge--${stateMeta.tone}`"
          role="status"
          aria-live="polite"
        >
          <span class="status-badge__dot" aria-hidden="true"></span>
          {{ stateMeta.label }}
        </span>
      </div>
      <p class="health-card__endpoint">
        <span class="health-card__method">GET</span>
        <code>{{ endpoint }}</code>
      </p>
    </header>

    <dl class="health-card__rows">
      <div class="health-card__row">
        <dt>API</dt>
        <dd>
          <span class="health-card__value" :class="apiTone">{{ stateMeta.api }}</span>
          <span v-if="health.httpStatus" class="health-card__code">HTTP {{ health.httpStatus }}</span>
        </dd>
      </div>

      <div class="health-card__row">
        <dt>Base de datos</dt>
        <dd>
          <span class="health-card__value" :class="databaseTone">{{ stateMeta.database }}</span>
          <span v-if="health.payload?.database?.message" class="health-card__note">
            {{ health.payload.database.message }}
          </span>
        </dd>
      </div>

      <div v-if="health.checkedAt" class="health-card__row">
        <dt>Última comprobación</dt>
        <dd>
          <span class="health-card__time">{{ formattedCheckedAt }}</span>
        </dd>
      </div>
    </dl>

    <p v-if="health.state === 'degraded'" class="health-card__hint">
      Revisa <code>DB_PASSWORD</code> en <code>backend/api/.env</code>, crea la base
      <code>projectdeck</code> y ejecuta <code>php artisan migrate</code>.
    </p>
    <p v-else-if="health.state === 'offline'" class="health-card__hint">
      No hubo respuesta en <code>{{ API_BASE_URL }}</code>. Arranca el backend con
      <code>php artisan serve</code> y vuelve a comprobar.
    </p>
    <p v-else-if="health.state === 'error'" class="health-card__hint">
      La API respondió, pero no con el JSON esperado. Revisa
      <code>storage/logs/laravel.log</code> en el backend.
    </p>

    <div class="health-card__response">
      <span class="health-card__response-label">Respuesta JSON</span>
      <pre class="health-card__json" tabindex="0"><code>{{ rawResponse }}</code></pre>
    </div>

    <button type="button" class="health-card__button" :disabled="health.loading" @click="recheck">
      <svg
        :class="{ 'is-spinning': health.loading }"
        viewBox="0 0 16 16"
        fill="none"
        aria-hidden="true"
      >
        <path
          d="M13.5 8a5.5 5.5 0 1 1-1.6-3.9M13.5 2.5v2.7h-2.7"
          stroke="currentColor"
          stroke-width="1.6"
          stroke-linecap="round"
          stroke-linejoin="round"
        />
      </svg>
      {{ health.loading ? 'Comprobando…' : 'Comprobar de nuevo' }}
    </button>
  </section>
</template>

<style scoped>
.health-card {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
  padding: 18px;
  border: 1px solid #bfd0e6;
  border-radius: 14px;
  background: var(--card);
  box-shadow:
    0 18px 36px -24px rgba(19, 35, 60, 0.45),
    0 2px 0 rgba(19, 35, 60, 0.04);
}

.health-card__header {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.health-card__heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px 12px;
  flex-wrap: wrap;
}

.health-card__title {
  font-size: 1.22rem;
  font-weight: 700;
  letter-spacing: -0.025em;
  color: var(--ink);
}

.health-card__endpoint {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  font-size: 0.78rem;
  color: var(--muted);
}

.health-card__endpoint code {
  font-size: 0.74rem;
  color: var(--ink-soft);
  overflow-wrap: anywhere;
}

.health-card__method {
  padding: 2px 6px;
  border-radius: 5px;
  background: var(--brand-soft);
  color: var(--brand-strong);
  font-family: var(--font-mono);
  font-size: 0.68rem;
  font-weight: 700;
}

.status-badge {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 6px 11px 6px 9px;
  border-radius: 999px;
  font-size: 0.78rem;
  font-weight: 600;
  line-height: 1.2;
  white-space: nowrap;
}

.status-badge__dot {
  flex-shrink: 0;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: currentColor;
}

.status-badge--ok {
  color: var(--done);
  background: var(--done-soft);
}

.status-badge--warn {
  color: var(--warn);
  background: var(--warn-soft);
}

.status-badge--danger {
  color: var(--danger);
  background: var(--danger-soft);
}

.status-badge--idle {
  color: var(--muted);
  background: #e8eef6;
}

.status-badge--idle .status-badge__dot {
  animation: pulse 1.1s ease-in-out infinite;
}

.health-card__rows {
  display: flex;
  flex-direction: column;
  border-top: 1px solid #e1e9f2;
}

.health-card__row {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 14px;
  padding: 11px 0;
  border-bottom: 1px solid #e1e9f2;
}

.health-card__row dt {
  flex-shrink: 0;
  font-size: 0.86rem;
  color: var(--muted);
}

.health-card__row dd {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 2px;
  min-width: 0;
  text-align: right;
}

.health-card__value {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 0.86rem;
  font-weight: 650;
}

.health-card__value::before {
  content: '';
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: currentColor;
}

.health-card__value.is-ok {
  color: var(--done);
}

.health-card__value.is-bad {
  color: var(--danger);
}

.health-card__value.is-idle {
  color: var(--muted);
}

.health-card__code,
.health-card__time {
  font-family: var(--font-mono);
  font-size: 0.7rem;
  color: var(--muted);
}

.health-card__note {
  font-size: 0.76rem;
  line-height: 1.4;
  color: var(--muted);
}

.health-card__hint {
  padding: 11px 12px;
  border: 1px solid #f0d9a8;
  border-radius: 10px;
  background: #fff6e3;
  color: #6b4500;
  font-size: 0.82rem;
  line-height: 1.55;
}

.health-card__hint code {
  padding: 1px 5px;
  border-radius: 4px;
  background: rgba(19, 35, 60, 0.08);
  font-size: 0.74rem;
  overflow-wrap: anywhere;
}

.health-card__response {
  display: flex;
  flex-direction: column;
  gap: 7px;
  min-width: 0;
}

.health-card__response-label {
  font-size: 0.78rem;
  font-weight: 600;
  color: var(--ink-soft);
}

.health-card__json {
  max-width: 100%;
  max-height: 232px;
  margin: 0;
  padding: 13px 14px;
  overflow: auto;
  border-radius: 10px;
  background: var(--code-bg);
  color: var(--code-ink);
  font-family: var(--font-mono);
  font-size: 0.72rem;
  line-height: 1.6;
  tab-size: 2;
  white-space: pre;
}

.health-card__json:focus-visible {
  outline: 2px solid #7ea2ff;
  outline-offset: 2px;
}

.health-card__button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  align-self: flex-start;
  padding: 10px 16px;
  border: 1px solid var(--ink);
  border-radius: 10px;
  background: var(--ink);
  color: #f6f9fd;
  font-size: 0.86rem;
  font-weight: 600;
  cursor: pointer;
  transition:
    background-color 0.15s ease,
    transform 0.15s ease;
}

.health-card__button:hover:not(:disabled) {
  background: #1d3354;
}

.health-card__button:active:not(:disabled) {
  transform: translateY(1px);
}

.health-card__button:disabled {
  opacity: 0.68;
  cursor: progress;
}

.health-card__button:focus-visible {
  outline: 2px solid var(--brand);
  outline-offset: 3px;
}

.health-card__button svg {
  width: 15px;
  height: 15px;
}

.is-spinning {
  animation: spin 0.8s linear infinite;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

@keyframes pulse {
  0%,
  100% {
    opacity: 0.35;
  }
  50% {
    opacity: 1;
  }
}
</style>
