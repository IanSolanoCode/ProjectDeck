<script setup>
import { computed } from 'vue'

const props = defineProps({
  id: { type: String, required: true },
  label: { type: String, required: true },
  modelValue: { type: String, default: '' },
  type: { type: String, default: 'text' },
  autocomplete: { type: String, default: 'off' },
  error: { type: String, default: '' },
  hint: { type: String, default: '' },
  required: { type: Boolean, default: false },
  autofocus: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue'])

const describedBy = computed(() => {
  if (props.error) {
    return `${props.id}-error`
  }

  if (props.hint) {
    return `${props.id}-hint`
  }

  return undefined
})
</script>

<template>
  <div class="field">
    <label :for="id" class="field__label">{{ label }}</label>
    <input
      :id="id"
      class="field__input"
      :class="{ 'field__input--invalid': error }"
      :type="type"
      :value="modelValue"
      :autocomplete="autocomplete"
      :required="required"
      :autofocus="autofocus"
      :aria-invalid="error ? 'true' : undefined"
      :aria-describedby="describedBy"
      @input="emit('update:modelValue', $event.target.value)"
    />
    <p v-if="error" :id="`${id}-error`" class="field__error">{{ error }}</p>
    <p v-else-if="hint" :id="`${id}-hint`" class="field__hint">{{ hint }}</p>
  </div>
</template>

<style scoped>
.field {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.field__label {
  font-size: 0.86rem;
  font-weight: 600;
  color: var(--ink-soft);
}

.field__input {
  width: 100%;
  padding: 11px 13px;
  border: 1px solid #b9c9dc;
  border-radius: 10px;
  background: #fbfdff;
  color: var(--ink);
  font: inherit;
  font-size: 0.95rem;
  line-height: 1.35;
  transition:
    border-color 0.15s ease,
    box-shadow 0.15s ease,
    background-color 0.15s ease;
}

.field__input:hover {
  border-color: #96abc5;
}

.field__input:focus {
  outline: none;
  border-color: var(--brand);
  background: #ffffff;
  box-shadow: 0 0 0 3px rgba(40, 81, 200, 0.22);
}

.field__input--invalid {
  border-color: #cf6b6b;
  background: #fffafa;
}

.field__input--invalid:focus {
  border-color: var(--danger);
  box-shadow: 0 0 0 3px rgba(163, 47, 47, 0.18);
}

.field__error {
  font-size: 0.82rem;
  line-height: 1.4;
  color: var(--danger);
}

.field__hint {
  font-size: 0.8rem;
  line-height: 1.4;
  color: var(--muted);
}
</style>
