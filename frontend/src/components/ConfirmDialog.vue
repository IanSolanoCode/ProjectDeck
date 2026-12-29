<script setup>
import ModalDialog from './ModalDialog.vue'

const props = defineProps({
  title: { type: String, required: true },
  message: { type: String, required: true },
  confirmLabel: { type: String, default: 'Eliminar' },
  busyLabel: { type: String, default: 'Eliminando…' },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['confirm', 'cancel'])

function cancel() {
  if (!props.busy) {
    emit('cancel')
  }
}
</script>

<template>
  <ModalDialog :title="title" role="alertdialog" size="sm" @close="cancel">
    <div class="confirm">
      <p class="confirm__message">{{ message }}</p>
      <p v-if="error" class="auth-alert" role="alert">{{ error }}</p>
    </div>

    <template #footer>
      <button
        type="button"
        class="button button--ghost"
        data-autofocus
        :disabled="busy"
        @click="cancel"
      >
        Cancelar
      </button>
      <button type="button" class="button button--danger" :disabled="busy" @click="emit('confirm')">
        {{ busy ? busyLabel : confirmLabel }}
      </button>
    </template>
  </ModalDialog>
</template>

<style scoped>
.confirm {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.confirm__message {
  font-size: 0.95rem;
  line-height: 1.6;
  color: var(--ink-soft);
}
</style>
