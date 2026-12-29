<script setup>
defineProps({
  /** loading | empty | error */
  tone: { type: String, default: 'empty' },
  title: { type: String, required: true },
  text: { type: String, default: '' },
})
</script>

<template>
  <div
    class="state-panel"
    :class="`state-panel--${tone}`"
    :role="tone === 'error' ? 'alert' : 'status'"
  >
    <span class="state-panel__icon" aria-hidden="true">
      <svg v-if="tone === 'loading'" class="state-panel__spinner" viewBox="0 0 24 24" fill="none">
        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5" opacity="0.2" />
        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
      </svg>

      <svg v-else-if="tone === 'error'" viewBox="0 0 24 24" fill="none">
        <path
          d="M12 4.5 3.5 19h17L12 4.5Z"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linejoin="round"
        />
        <path d="M12 10v4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
        <circle cx="12" cy="16.5" r="1" fill="currentColor" />
      </svg>

      <svg v-else viewBox="0 0 24 24" fill="none">
        <rect x="4" y="5" width="4.5" height="14" rx="1.5" stroke="currentColor" stroke-width="1.7" />
        <rect x="9.8" y="5" width="4.5" height="9.5" rx="1.5" stroke="currentColor" stroke-width="1.7" />
        <rect x="15.6" y="5" width="4.5" height="6" rx="1.5" stroke="currentColor" stroke-width="1.7" />
      </svg>
    </span>

    <div class="state-panel__body">
      <h2 class="state-panel__title">{{ title }}</h2>
      <p v-if="text" class="state-panel__text">{{ text }}</p>
      <div v-if="$slots.default" class="state-panel__actions">
        <slot />
      </div>
    </div>
  </div>
</template>

<style scoped>
.state-panel {
  display: flex;
  align-items: flex-start;
  gap: 16px;
  padding: 22px 24px;
  border: 1px solid var(--line);
  border-radius: 18px;
  background: rgba(248, 250, 253, 0.84);
}

.state-panel--empty {
  border-style: dashed;
  border-color: #b3c4d9;
}

.state-panel--error {
  border-color: #efc9c9;
  background: #fff8f8;
}

.state-panel__icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 42px;
  height: 42px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: #ffffff;
  color: var(--todo);
}

.state-panel--loading .state-panel__icon {
  color: var(--brand);
}

.state-panel--error .state-panel__icon {
  border-color: #efc9c9;
  color: var(--danger);
}

.state-panel__icon svg {
  width: 22px;
  height: 22px;
}

.state-panel__spinner {
  animation: state-panel-spin 0.8s linear infinite;
}

.state-panel__body {
  min-width: 0;
}

.state-panel__title {
  font-size: 1.05rem;
  font-weight: 650;
  letter-spacing: -0.015em;
  color: var(--ink);
}

.state-panel__text {
  max-width: 62ch;
  margin-top: 4px;
  font-size: 0.92rem;
  line-height: 1.55;
  color: var(--muted);
}

.state-panel__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 14px;
}

@keyframes state-panel-spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
