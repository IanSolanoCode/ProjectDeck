<script setup>
import { computed, onMounted, reactive } from 'vue'
import FormField from './FormField.vue'
import ModalDialog from './ModalDialog.vue'
import { TASK_PRIORITIES, TASK_STATUSES } from '../constants/tasks'
import { useAuthStore } from '../stores/auth'
import { useTasksStore } from '../stores/tasks'

const props = defineProps({
  projectId: { type: [Number, String], required: true },
  /** Proyecto cargado con role, owner y members (ver ProjectResource). */
  project: { type: Object, required: true },
  task: { type: Object, default: null },
})

const emit = defineEmits(['close'])

const auth = useAuthStore()
const tasks = useTasksStore()
const isEditing = Boolean(props.task)

const initialAssigneeId = props.task
  ? props.task.assignee
    ? String(props.task.assignee.id)
    : ''
  : String(auth.user?.id ?? '')

const form = reactive({
  title: props.task?.title ?? '',
  description: props.task?.description ?? '',
  priority: props.task?.priority ?? 'medium',
  due_date: props.task?.due_date ?? '',
  status: props.task?.status ?? 'todo',
  assignee_id: initialAssigneeId,
  comment: '',
})

onMounted(() => tasks.clearErrors())

// Dueño y miembros actuales del proyecto: solo id y nombre, nunca el correo.
const assigneeOptions = computed(() => {
  const options = []

  // Una tarea existente puede llegar "Sin responsable" desde la API.
  if (isEditing && !props.task?.assignee) {
    options.push({ value: '', label: 'Sin responsable — elige uno' })
  }

  if (auth.user) {
    options.push({ value: String(auth.user.id), label: `${auth.user.name} (tú)` })
  }

  const members = (props.project?.members ?? [])
    .filter((member) => member.id !== auth.user?.id)
    .slice()
    .sort((a, b) => a.name.localeCompare(b.name, 'es'))

  members.forEach((member) => {
    options.push({ value: String(member.id), label: member.name })
  })

  return options
})

const selectedAssigneeId = computed(() => String(form.assignee_id ?? ''))

const selectedAssigneeIsOwner = computed(
  () =>
    selectedAssigneeId.value !== '' &&
    selectedAssigneeId.value === String(auth.user?.id ?? ''),
)

const selectedAssigneeIsMember = computed(
  () => selectedAssigneeId.value !== '' && !selectedAssigneeIsOwner.value,
)

// Las tareas del dueño pasan directo a Aprobada; las de un miembro quedan en revisión.
const statusHint = computed(() => {
  if (selectedAssigneeId.value === '') {
    return 'Esta tarea no tiene responsable: si eliges «En revisión», se guardará tal cual.'
  }

  if (selectedAssigneeIsMember.value) {
    return 'Las tareas de un miembro pasan a «En revisión» para que el dueño las apruebe o las devuelva.'
  }

  return 'Las tareas del dueño pasan directo a Aprobada: si eliges «En revisión», se guardará como «Aprobada».'
})

// Devolver a En proceso una tarea en revisión que sigue asignada a un miembro exige comentario.
const needsReturnComment = computed(
  () =>
    isEditing &&
    props.task?.status === 'in_review' &&
    form.status === 'in_progress' &&
    selectedAssigneeIsMember.value,
)

async function handleSubmit() {
  const assignee = selectedAssigneeId.value

  const payload = {
    title: form.title,
    description: form.description.trim() === '' ? null : form.description,
    priority: form.priority,
    due_date: form.due_date === '' ? null : form.due_date,
    status: form.status,
    assignee_id: assignee === '' ? null : Number(assignee),
  }

  if (needsReturnComment.value) {
    payload.comment = form.comment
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
        ? 'Actualiza los detalles, el responsable o el estado de la tarea.'
        : 'Describe qué hay que hacer, elige su responsable, prioridad y estado.'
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

      <FormField
        id="task-assignee"
        v-model="form.assignee_id"
        as="select"
        label="Responsable"
        :options="assigneeOptions"
        :error="tasks.fieldErrors.assignee_id?.[0] ?? ''"
      />

      <FormField
        id="task-status"
        v-model="form.status"
        as="select"
        label="Estado"
        :options="TASK_STATUSES"
        :hint="statusHint"
        :error="tasks.fieldErrors.status?.[0] ?? ''"
      />

      <FormField
        v-if="needsReturnComment"
        id="task-return-comment"
        v-model="form.comment"
        as="textarea"
        label="Comentario de devolución"
        :rows="3"
        :maxlength="1000"
        hint="Obligatorio para devolver la tarea a En proceso. Lo verá la persona responsable."
        :error="tasks.fieldErrors.comment?.[0] ?? ''"
        required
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

@media (max-width: 520px) {
  .form-grid {
    grid-template-columns: 1fr;
  }
}
</style>
