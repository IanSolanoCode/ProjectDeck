<script setup>
import { computed, onMounted, reactive } from 'vue'
import FormField from './FormField.vue'
import ModalDialog from './ModalDialog.vue'
import { TASK_PRIORITIES, TASK_STATUSES } from '../constants/tasks'
import { useAuthStore } from '../stores/auth'
import { useTasksStore } from '../stores/tasks'

const props = defineProps({
  projectId: { type: [Number, String], required: true },
  task: { type: Object, default: null },
})

const emit = defineEmits(['close'])

const auth = useAuthStore()
const tasks = useTasksStore()
const isEditing = Boolean(props.task)

const form = reactive({
  title: props.task?.title ?? '',
  description: props.task?.description ?? '',
  priority: props.task?.priority ?? 'medium',
  due_date: props.task?.due_date ?? '',
  status: props.task?.status ?? 'todo',
})

onMounted(() => tasks.clearErrors())

// En esta fase el responsable siempre es el dueño; una tarea puede llegar "Sin responsable" desde la API.
const assigneeLabel = computed(() => {
  if (!props.task) {
    return `${auth.user?.name ?? 'Tú'} (tú)`
  }

  return props.task.assignee?.name ?? 'Sin responsable'
})

// Las tareas del dueño pasan directo a Aprobada; las que no tienen responsable conservan "En revisión".
const inReviewGoesToApproved = computed(() => {
  if (!props.task) {
    return true
  }

  return props.task.assignee?.id === auth.user?.id
})

const statusHint = computed(() =>
  inReviewGoesToApproved.value
    ? 'Las tareas del dueño pasan directo a Aprobada: si eliges «En revisión», se guardará como «Aprobada».'
    : 'Esta tarea no tiene responsable: si eliges «En revisión», se guardará tal cual.',
)

async function handleSubmit() {
  const payload = {
    title: form.title,
    description: form.description.trim() === '' ? null : form.description,
    priority: form.priority,
    due_date: form.due_date === '' ? null : form.due_date,
    status: form.status,
  }

  const saved = props.task
    ? await tasks.updateTask(props.projectId, props.task.id, payload)
    : await tasks.createTask(props.projectId, payload)

  if (saved) {
    emit('close')
  }
}
</script>

<template>
  <ModalDialog
    :title="isEditing ? 'Editar tarea' : 'Nueva tarea'"
    :description="
      isEditing
        ? 'Actualiza los detalles o el estado de la tarea.'
        : 'Describe qué hay que hacer y elige su prioridad y estado.'
    "
    @close="emit('close')"
  >
    <form id="task-form" class="form-stack" novalidate @submit.prevent="handleSubmit">
      <p v-if="tasks.errorMessage" class="auth-alert" role="alert">
        {{ tasks.errorMessage }}
      </p>

      <FormField
        id="task-title"
        v-model="form.title"
        label="Título"
        :maxlength="255"
        :error="tasks.fieldErrors.title?.[0] ?? ''"
        required
        autofocus
      />

      <FormField
        id="task-description"
        v-model="form.description"
        as="textarea"
        label="Descripción (opcional)"
        :rows="4"
        :error="tasks.fieldErrors.description?.[0] ?? ''"
      />

      <div class="form-grid">
        <FormField
          id="task-priority"
          v-model="form.priority"
          as="select"
          label="Prioridad"
          :options="TASK_PRIORITIES"
          :error="tasks.fieldErrors.priority?.[0] ?? ''"
        />

        <FormField
          id="task-due-date"
          v-model="form.due_date"
          type="date"
          label="Fecha límite (opcional)"
          :error="tasks.fieldErrors.due_date?.[0] ?? ''"
        />
      </div>

      <div class="static-field">
        <span class="static-field__label">Responsable</span>
        <p class="static-field__value" :class="{ 'static-field__value--empty': isEditing && !task.assignee }">
          {{ assigneeLabel }}
        </p>
        <p v-if="!isEditing" class="static-field__hint">
          Por ahora las tareas se asignan al dueño del proyecto.
        </p>
      </div>

      <FormField
        id="task-status"
        v-model="form.status"
        as="select"
        label="Estado"
        :options="TASK_STATUSES"
        :hint="statusHint"
        :error="tasks.fieldErrors.status?.[0] ?? ''"
      />
    </form>

    <template #footer>
      <button
        type="button"
        class="button button--ghost"
        :disabled="tasks.saving"
        @click="emit('close')"
      >
        Cancelar
      </button>
      <button
        type="submit"
        form="task-form"
        class="button button--primary"
        :disabled="tasks.saving"
      >
        {{ tasks.saving ? 'Guardando…' : isEditing ? 'Guardar cambios' : 'Crear tarea' }}
      </button>
    </template>
  </ModalDialog>
</template>

<style scoped>
.form-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

.static-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.static-field__label {
  font-size: 0.86rem;
  font-weight: 600;
  color: var(--ink-soft);
}

.static-field__value {
  padding: 10px 13px;
  border: 1px solid #d5e0ec;
  border-radius: 10px;
  background: #f4f7fb;
  color: var(--ink-soft);
  font-size: 0.92rem;
  font-weight: 550;
}

.static-field__value--empty {
  color: var(--muted);
  font-style: italic;
  font-weight: 500;
}

.static-field__hint {
  font-size: 0.8rem;
  line-height: 1.4;
  color: var(--muted);
}

@media (max-width: 520px) {
  .form-grid {
    grid-template-columns: 1fr;
  }
}
</style>
