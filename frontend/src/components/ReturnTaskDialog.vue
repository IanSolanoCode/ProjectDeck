<script setup>
import { computed, ref, watch } from 'vue'
import ModalDialog from './ModalDialog.vue'

const props = defineProps({
  taskTitle: { type: String, required: true },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['confirm', 'cancel'])

const comment = ref('')
const localError = ref('')

const fieldError = computed(() => localError.value)

const describedBy = computed(() =>
  fieldError.value ? 'return-comment-error' : 'return-comment-hint',
)

watch(comment, () => {
  if (localError.value) {
    localError.value = ''
  }
})

function cancel() {
  if (!props.busy) {
    emit('cancel')
  }
}

function submit() {
  if (props.busy) {
    return
  }

  const body = comment.value.trim()

  if (body === '') {
    localError.value = 'Escribe un comentario para explicar qué hay que corregir.'
    return
  }

  if (body.length > 1000) {
    localError.value = 'El comentario no puede tener más de 1000 caracteres.'
    return
  }

  localError.value = ''
  emit('confirm', body)
}
</script>

<template>
  <ModalDialog
    title="Devolver tarea a En proceso"
    :description="`Vas a devolver «${taskTitle}» a En proceso. Explica qué debe corregir la persona responsable.`"
    size="sm"
    @close="cancel"
  >
    <form id="return-task-form" class="return-form" novalidate @submit.prevent="submit">
      <p v-if="error" class="auth-alert" role="alert">{{ error }}</p>

      <div class="return-field">
        <label for="return-comment" class="return-field__label">Comentario de devolución</label>
        <textarea
          id="return-comment"
          v-model="comment"
          class="return-field__input"
          :class="{ 'return-field__input--invalid': Boolean(fieldError) }"
          rows="4"
          maxlength="1000"
          required
          data-autofocus
          :disabled="busy"
          :aria-invalid="fieldError ? 'true' : undefined"
          :aria-describedby="describedBy"
          placeholder="Explica qué falta o qué hay que corregir."
        ></textarea>
        <p v-if="fieldError" id="return-comment-error" class="return-field__error">
          {{ fieldError }}
        </p>
        <p v-else id="return-comment-hint" class="return-field__hint">
          Obligatorio. Lo verá la persona responsable de la tarea. Máximo 1000 caracteres.
        </p>
      </div>
    </form>

    <template #footer>
      <button
        type="button"
        class="button button--ghost"
        :disabled="busy"
        @click="cancel"
      >
        Cancelar
      </button>
      <button
        type="submit"
        form="return-task-form"
        class="button button--danger"
        :disabled="busy"
      >
        {{ busy ? 'Devolviendo…' : 'Devolver a En proceso' }}
      </button>
    </template>
  </ModalDialog>
</template>

<style scoped>
.return-form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.return-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.return-field__label {
  font-size: 0.86rem;
  font-weight: 600;
  color: var(--ink-soft);
}

.return-field__input {
  width: 100%;
  min-height: 104px;
  padding: 11px 13px;
  border: 1px solid #b9c9dc;
  border-radius: 10px;
  background: #fbfdff;
  color: var(--ink);
  font: inherit;
  font-size: 0.95rem;
  line-height: 1.5;
  resize: vertical;
  transition:
    border-color 0.15s ease,
    box-shadow 0.15s ease,
    background-color 0.15s ease;
}

.return-field__input:hover:not(:disabled) {
  border-color: #96abc5;
}

.return-field__input:focus {
  outline: none;
  border-color: var(--brand);
  background: #ffffff;
  box-shadow: 0 0 0 3px rgba(40, 81, 200, 0.22);
}

.return-field__input--invalid {
  border-color: #cf6b6b;
  background: #fffafa;
}

.return-field__input--invalid:focus {
  border-color: var(--danger);
  box-shadow: 0 0 0 3px rgba(163, 47, 47, 0.18);
}

.return-field__input:disabled {
  opacity: 0.7;
  cursor: progress;
}

.return-field__error {
  font-size: 0.82rem;
  line-height: 1.4;
  color: var(--danger);
}

.return-field__hint {
  font-size: 0.8rem;
  line-height: 1.4;
  color: var(--muted);
}
</style>
