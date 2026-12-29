<script setup>
import { computed } from 'vue'

const props = defineProps({
  id: { type: String, required: true },
  label: { type: String, required: true },
  modelValue: { type: String, default: '' },
  /** input | textarea | select */
  as: { type: String, default: 'input' },
  type: { type: String, default: 'text' },
  placeholder: { type: String, default: '' },
  autocomplete: { type: String, default: 'off' },
  options: { type: Array, default: () => [] },
  rows: { type: Number, default: 4 },
  maxlength: { type: [Number, String], default: null },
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

const commonAttrs = computed(() => ({
  id: props.id,
  class: ['field__input', { 'field__input--invalid': Boolean(props.error) }],
  required: props.required,
  autofocus: props.autofocus,
  'aria-invalid': props.error ? 'true' : undefined,
  'aria-describedby': describedBy.value,
}))
</script>

<template>
  <div class="field">
    <label :for="id" class="field__label">{{ label }}</label>

    <textarea
      v-if="as === 'textarea'"
      v-bind="commonAttrs"
      :value="modelValue"
      :rows="rows"
      :maxlength="maxlength"
      :placeholder="placeholder"
      @input="emit('update:modelValue', $event.target.value)"
    ></textarea>

    <select
      v-else-if="as === 'select'"
      v-bind="commonAttrs"
      :value="modelValue"
      @change="emit('update:modelValue', $event.target.value)"
    >
      <option v-for="option in options" :key="option.value" :value="option.value">
        {{ option.label }}
      </option>
    </select>

    <input
      v-else
      v-bind="commonAttrs"
      :type="type"
      :value="modelValue"
      :autocomplete="autocomplete"
      :maxlength="maxlength"
      :placeholder="placeholder"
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

textarea.field__input {
  min-height: 96px;
  line-height: 1.5;
  resize: vertical;
}

select.field__input {
  padding-right: 34px;
  cursor: pointer;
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
