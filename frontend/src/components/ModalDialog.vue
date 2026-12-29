<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, useId } from 'vue'

defineProps({
  title: { type: String, required: true },
  description: { type: String, default: '' },
  /** dialog | alertdialog */
  role: { type: String, default: 'dialog' },
  /** md | sm */
  size: { type: String, default: 'md' },
})

const emit = defineEmits(['close'])

const titleId = useId()
const descriptionId = useId()
const dialogRef = ref(null)
let previouslyFocused = null

function onKeydown(event) {
  if (event.key === 'Escape') {
    event.preventDefault()
    emit('close')
  }
}

onMounted(async () => {
  previouslyFocused = document.activeElement
  document.addEventListener('keydown', onKeydown)
  document.body.classList.add('modal-open')

  await nextTick()

  const target =
    dialogRef.value?.querySelector('[data-autofocus]') ??
    dialogRef.value?.querySelector(
      'input:not([type="hidden"]):not([disabled]), textarea:not([disabled]), select:not([disabled]), button:not([disabled])',
    )

  target?.focus()
})

onBeforeUnmount(() => {
  document.removeEventListener('keydown', onKeydown)
  document.body.classList.remove('modal-open')

  if (previouslyFocused instanceof HTMLElement) {
    previouslyFocused.focus()
  }
})
</script>

<template>
  <Teleport to="body">
    <div class="modal-backdrop" @mousedown.self="emit('close')">
      <div
        ref="dialogRef"
        class="modal"
        :class="`modal--${size}`"
        :role="role"
        aria-modal="true"
        :aria-labelledby="titleId"
        :aria-describedby="description ? descriptionId : undefined"
      >
        <header class="modal__header">
          <div>
            <h2 :id="titleId" class="modal__title">{{ title }}</h2>
            <p v-if="description" :id="descriptionId" class="modal__description">{{ description }}</p>
          </div>
          <button type="button" class="modal__close" aria-label="Cerrar" @click="emit('close')">
            <svg viewBox="0 0 16 16" fill="none" aria-hidden="true">
              <path
                d="M4 4l8 8M12 4l-8 8"
                stroke="currentColor"
                stroke-width="1.7"
                stroke-linecap="round"
              />
            </svg>
          </button>
        </header>

        <div class="modal__body">
          <slot />
        </div>

        <footer v-if="$slots.footer" class="modal__footer">
          <slot name="footer" />
        </footer>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 50;
  display: flex;
  justify-content: center;
  padding: clamp(16px, 4vh, 48px) 16px;
  overflow-y: auto;
  background: rgba(9, 19, 34, 0.58);
  backdrop-filter: blur(3px);
}

.modal {
  width: min(100%, 560px);
  height: fit-content;
  margin: auto 0;
  border: 1px solid var(--line);
  border-radius: 20px;
  background: var(--card);
  box-shadow: 0 32px 80px -32px rgba(5, 14, 28, 0.6);
}

.modal--sm {
  width: min(100%, 470px);
}

.modal__header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16px;
  padding: 22px 24px 0;
}

.modal__title {
  font-size: 1.35rem;
  font-weight: 700;
  letter-spacing: -0.03em;
  color: var(--ink);
}

.modal__description {
  max-width: 46ch;
  margin-top: 6px;
  font-size: 0.9rem;
  line-height: 1.5;
  color: var(--muted);
}

.modal__close {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 34px;
  height: 34px;
  border: 1px solid transparent;
  border-radius: 10px;
  background: transparent;
  color: var(--muted);
  cursor: pointer;
  transition:
    background-color 0.15s ease,
    color 0.15s ease;
}

.modal__close:hover {
  background: #eef3f9;
  color: var(--ink);
}

.modal__close:focus-visible {
  outline: 2px solid var(--brand);
  outline-offset: 2px;
}

.modal__close svg {
  width: 16px;
  height: 16px;
}

.modal__body {
  padding: 18px 24px 22px;
}

.modal__footer {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 10px;
  padding: 0 24px 22px;
}

@media (max-width: 520px) {
  .modal__header {
    padding: 18px 18px 0;
  }

  .modal__body {
    padding: 16px 18px 20px;
  }

  .modal__footer {
    padding: 0 18px 18px;
  }

  .modal__footer .button {
    flex: 1 1 auto;
  }
}
</style>
