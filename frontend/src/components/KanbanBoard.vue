<script setup>
import { computed, reactive, ref, watch } from 'vue'
import KanbanLane from './KanbanLane.vue'
import ReturnTaskDialog from './ReturnTaskDialog.vue'
import { MEMBER_TASK_STATUSES, TASK_STATUSES } from '../constants/tasks'
import { useAuthStore } from '../stores/auth'
import { useTasksStore } from '../stores/tasks'

const props = defineProps({
  projectId: { type: [Number, String], required: true },
  /** Proyecto cargado con role, owner y members (ver ProjectResource). */
  project: { type: Object, required: true },
})

const emit = defineEmits(['edit', 'delete'])

const auth = useAuthStore()
const tasks = useTasksStore()

const isOwner = computed(() => props.project.role === 'owner')
const ownerId = computed(() => props.project.owner?.id ?? null)
const currentUserId = computed(() => auth.user?.id ?? null)

const statusOptions = computed(() => (isOwner.value ? TASK_STATUSES : MEMBER_TASK_STATUSES))

// Datos del diálogo de devolución: { task, status, position, snapshot, attempted }.
const returnDialog = ref(null)

function isMemberTask(task) {
  return Boolean(task?.assignee) && task.assignee.id !== ownerId.value
}

/**
 * El dueño mueve cualquier tarea. Un miembro solo mueve las suyas y nunca una aprobada.
 */
function canMoveTask(task) {
  if (isOwner.value) {
    return true
  }

  return task.assignee?.id === currentUserId.value && task.status !== 'approved'
}

/**
 * El dueño puede aprobar o devolver una tarea de un miembro que está en revisión.
 */
function canReviewTask(task) {
  return (
    isOwner.value &&
    task.status === 'in_review' &&
    Boolean(task.assignee) &&
    task.assignee.id !== ownerId.value
  )
}

/**
 * Devolver a En proceso una tarea de un miembro desde En revisión exige comentario.
 */
function needsReturnComment(task, targetStatus) {
  return (
    isOwner.value &&
    isMemberTask(task) &&
    task.status === 'in_review' &&
    targetStatus === 'in_progress'
  )
}

const STATUSES = ['todo', 'in_progress', 'in_review', 'approved']

// Copia local y ordenable por carril. El store sigue siendo la fuente de verdad.
const columns = reactive({
  todo: [],
  in_progress: [],
  in_review: [],
  approved: [],
})

const isDragging = ref(false)
let dragStartState = null

const actionsBusy = computed(
  () =>
    Boolean(tasks.movingTaskId) ||
    Boolean(tasks.updatingStatusId) ||
    tasks.saving ||
    tasks.deleting ||
    tasks.loading,
)

const dragDisabled = computed(
  () =>
    Boolean(tasks.movingTaskId) ||
    Boolean(returnDialog.value) ||
    tasks.saving ||
    tasks.deleting ||
    tasks.loading,
)

const doneCount = computed(() => columns.in_review.length + columns.approved.length)

const reviewHint = computed(() =>
  isOwner.value
    ? 'Las tareas propias pasan directo a Aprobada.'
    : 'Cuando termines, mueve tu tarea aquí para que el dueño la revise.',
)

function syncColumnsFromStore() {
  STATUSES.forEach((status) => {
    columns[status] = tasks.tasks
      .filter((task) => task.status === status)
      .slice()
      .sort((a, b) => a.position - b.position || a.id - b.id)
  })
}

watch(() => tasks.tasks, syncColumnsFromStore, { immediate: true, deep: true })

function findLocation(taskId) {
  for (const status of STATUSES) {
    const index = columns[status].findIndex((task) => task.id === taskId)

    if (index !== -1) {
      return { status, index }
    }
  }

  return null
}

function restoreSnapshot(snapshot) {
  STATUSES.forEach((status) => {
    columns[status] = [...snapshot[status]]
  })
}

function onDragStart(event) {
  const taskId = Number(event.item?.dataset?.taskId)

  if (!taskId) {
    return
  }

  const task = tasks.tasks.find((item) => item.id === taskId)

  if (!task || !canMoveTask(task)) {
    return
  }

  const origin = findLocation(taskId)
  const snapshot = {}

  STATUSES.forEach((status) => {
    snapshot[status] = [...columns[status]]
  })

  dragStartState = { taskId, origin, snapshot }
  isDragging.value = true
  tasks.clearBoardError()
}

async function onDragEnd() {
  isDragging.value = false

  const state = dragStartState
  dragStartState = null

  if (!state) {
    syncColumnsFromStore()

    return
  }

  const target = findLocation(state.taskId)

  if (!target) {
    restoreSnapshot(state.snapshot)

    return
  }

  const unchanged =
    state.origin &&
    state.origin.status === target.status &&
    state.origin.index === target.index

  if (unchanged) {
    return
  }

  const task = tasks.tasks.find((item) => item.id === state.taskId)

  // Devolver una tarea de un miembro desde En revisión pide comentario antes de guardar.
  if (task && needsReturnComment(task, target.status)) {
    tasks.clearBoardError()
    tasks.clearStatusError()
    returnDialog.value = {
      task,
      status: target.status,
      position: target.index,
      snapshot: state.snapshot,
      attempted: false,
    }

    return
  }

  // La UI ya muestra el movimiento optimista. El backend decide el estado real.
  const ok = await tasks.moveTask(props.projectId, state.taskId, {
    status: target.status,
    position: target.index,
  })

  if (ok) {
    // El store ya tiene el tablero normalizado; el watcher resincroniza las columnas.
    return
  }

  // 1) Si falla, la tarjeta vuelve primero a su sitio original.
  restoreSnapshot(state.snapshot)

  // 2) Después reconsultamos el servidor: un error (timeout, red...) no garantiza
  //    que no se haya guardado; el tablero debe enseñar lo que realmente quedó.
  //    Si la recarga funciona, el watcher sustituye la foto por el estado real.
  await tasks.refreshTasks(props.projectId)
}

function onStatusChange(task, status) {
  if (!canMoveTask(task)) {
    return
  }

  if (needsReturnComment(task, status)) {
    tasks.clearBoardError()
    tasks.clearStatusError()
    returnDialog.value = {
      task,
      status,
      position: null,
      snapshot: null,
      attempted: false,
    }

    return
  }

  tasks.updateTaskStatus(props.projectId, task.id, status)
}

async function approveTask(task) {
  if (!canReviewTask(task)) {
    return
  }

  tasks.clearBoardError()
  tasks.clearStatusError()
  await tasks.moveTask(props.projectId, task.id, { status: 'approved' })
}

function openReturnDialog(task) {
  if (!canReviewTask(task)) {
    return
  }

  tasks.clearBoardError()
  tasks.clearStatusError()
  returnDialog.value = {
    task,
    status: 'in_progress',
    position: null,
    snapshot: null,
    attempted: false,
  }
}

async function confirmReturn(comment) {
  const dialog = returnDialog.value

  if (!dialog) {
    return
  }

  dialog.attempted = true
  tasks.clearBoardError()

  const payload = { status: dialog.status, comment }

  if (dialog.position !== null && dialog.position !== undefined) {
    payload.position = dialog.position
  }

  const ok = await tasks.moveTask(props.projectId, dialog.task.id, payload)

  if (ok) {
    returnDialog.value = null

    return
  }

  // Si falla: la tarjeta vuelve a su sitio y después se recarga el estado real guardado.
  if (dialog.snapshot) {
    restoreSnapshot(dialog.snapshot)
  }

  await tasks.refreshTasks(props.projectId)
  // El diálogo sigue abierto con el error visible para reintentar o cancelar.
}

function cancelReturn() {
  if (tasks.movingTaskId) {
    return
  }

  const dialog = returnDialog.value
  returnDialog.value = null
  tasks.clearBoardError()

  if (dialog?.snapshot) {
    restoreSnapshot(dialog.snapshot)
  }

  // Si ya se intentó guardar, el store es la verdad tras la recarga.
  if (dialog?.attempted) {
    syncColumnsFromStore()
  }
}
</script>

<template>
  <div class="kanban" :class="{ 'kanban--dragging': isDragging }">
    <div class="kanban__toolbar">
      <p v-if="tasks.movingTaskId" class="kanban__saving" role="status">
        <span class="kanban__spinner" aria-hidden="true"></span>
        Guardando cambios…
      </p>
      <p v-else-if="isOwner" class="kanban__help">
        Arrastra desde el asa <span class="kanban__grip" aria-hidden="true">⠿</span> para mover
        o reordenar. También puedes cambiar el estado con el selector.
      </p>
      <p v-else class="kanban__help">
        Arrastra tus tareas desde el asa <span class="kanban__grip" aria-hidden="true">⠿</span>
        para moverlas o reordenarlas. También puedes cambiar su estado con el selector; solo el
        dueño puede aprobarlas.
      </p>
    </div>

    <p v-if="tasks.boardError" class="auth-alert kanban__error" role="alert">
      {{ tasks.boardError }}
    </p>

    <div class="kanban__board">
      <section class="kanban-group kanban-group--todo" aria-labelledby="lane-todo">
        <KanbanLane
          v-model="columns.todo"
          status="todo"
          title="Por hacer"
          heading-id="lane-todo"
          :disabled="dragDisabled"
          :updating-task-id="tasks.updatingStatusId"
          :status-error-task-id="tasks.statusErrorTaskId"
          :status-error="tasks.statusError"
          :can-move="canMoveTask"
          :can-manage="isOwner"
          :can-review="canReviewTask"
          :status-options="statusOptions"
          :busy="actionsBusy"
          @start="onDragStart"
          @end="onDragEnd"
          @edit="emit('edit', $event)"
          @delete="emit('delete', $event)"
          @status-change="onStatusChange"
          @approve="approveTask"
          @return="openReturnDialog"
        />
      </section>

      <section class="kanban-group kanban-group--progress" aria-labelledby="lane-progress">
        <KanbanLane
          v-model="columns.in_progress"
          status="in_progress"
          title="En proceso"
          heading-id="lane-progress"
          :disabled="dragDisabled"
          :updating-task-id="tasks.updatingStatusId"
          :status-error-task-id="tasks.statusErrorTaskId"
          :status-error="tasks.statusError"
          :can-move="canMoveTask"
          :can-manage="isOwner"
          :can-review="canReviewTask"
          :status-options="statusOptions"
          :busy="actionsBusy"
          @start="onDragStart"
          @end="onDragEnd"
          @edit="emit('edit', $event)"
          @delete="emit('delete', $event)"
          @status-change="onStatusChange"
          @approve="approveTask"
          @return="openReturnDialog"
        />
      </section>

      <section class="kanban-group kanban-group--done" aria-labelledby="group-done">
        <header class="kanban-group__header">
          <h3 id="group-done" class="kanban-group__title">
            <span class="kanban-group__dot" aria-hidden="true"></span>
            Terminadas
          </h3>
          <span class="kanban-group__count">{{ doneCount }}</span>
        </header>

        <div class="kanban-group__lanes">
          <KanbanLane
            v-model="columns.in_review"
            status="in_review"
            title="En revisión"
            heading-tag="h4"
            heading-id="lane-review"
            :hint="reviewHint"
            :disabled="dragDisabled"
            :updating-task-id="tasks.updatingStatusId"
            :status-error-task-id="tasks.statusErrorTaskId"
            :status-error="tasks.statusError"
            :can-move="canMoveTask"
            :can-manage="isOwner"
            :can-review="canReviewTask"
            :status-options="statusOptions"
            :busy="actionsBusy"
            @start="onDragStart"
            @end="onDragEnd"
            @edit="emit('edit', $event)"
            @delete="emit('delete', $event)"
            @status-change="onStatusChange"
            @approve="approveTask"
            @return="openReturnDialog"
          />

          <KanbanLane
            v-model="columns.approved"
            status="approved"
            title="Aprobada"
            heading-tag="h4"
            heading-id="lane-approved"
            :disabled="dragDisabled"
            :updating-task-id="tasks.updatingStatusId"
            :status-error-task-id="tasks.statusErrorTaskId"
            :status-error="tasks.statusError"
            :can-move="canMoveTask"
            :can-manage="isOwner"
            :can-review="canReviewTask"
            :status-options="statusOptions"
            :busy="actionsBusy"
            @start="onDragStart"
            @end="onDragEnd"
            @edit="emit('edit', $event)"
            @delete="emit('delete', $event)"
            @status-change="onStatusChange"
            @approve="approveTask"
            @return="openReturnDialog"
          />
        </div>
      </section>
    </div>

    <ReturnTaskDialog
      v-if="returnDialog"
      :task-title="returnDialog.task.title"
      :busy="Boolean(tasks.movingTaskId)"
      :error="tasks.boardError"
      @confirm="confirmReturn"
      @cancel="cancelReturn"
    />
  </div>
</template>

<style scoped>
.kanban {
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 0;
}

.kanban__toolbar {
  display: flex;
  align-items: center;
  min-height: 22px;
}

.kanban__help {
  margin: 0;
  font-size: 0.8rem;
  line-height: 1.5;
  color: var(--muted);
}

.kanban__saving {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  font-size: 0.8rem;
  line-height: 1.5;
  color: var(--ink-soft);
  font-weight: 600;
}

.kanban__grip {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 20px;
  height: 20px;
  margin: 0 2px;
  vertical-align: -5px;
  border: 1px solid #d5e0ec;
  border-radius: 6px;
  background: #ffffff;
  color: var(--ink-soft);
  font-size: 0.8rem;
  line-height: 1;
}

.kanban__spinner {
  width: 13px;
  height: 13px;
  border: 2px solid #c5d3e4;
  border-top-color: var(--brand);
  border-radius: 50%;
  animation: kanban-spin 0.8s linear infinite;
}

.kanban__error {
  margin: 0;
}

.kanban__board {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1.65fr);
  gap: clamp(12px, 1.5vw, 18px);
  align-items: stretch;
  min-width: 0;
}

.kanban-group {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.kanban-group--done {
  gap: 10px;
}

.kanban-group__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 0 4px;
}

.kanban-group__title {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 1rem;
  font-weight: 700;
  letter-spacing: -0.015em;
  color: var(--ink);
}

.kanban-group__dot {
  flex-shrink: 0;
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: linear-gradient(90deg, #9a6200 50%, var(--done) 50%);
}

.kanban-group__count {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 24px;
  height: 24px;
  padding: 0 7px;
  border-radius: 999px;
  background: rgba(19, 35, 60, 0.07);
  color: var(--ink-soft);
  font-family: var(--font-mono);
  font-size: 0.7rem;
  font-weight: 600;
}

.kanban-group__lanes {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  flex: 1;
  align-items: stretch;
}

@keyframes kanban-spin {
  to {
    transform: rotate(360deg);
  }
}

@media (max-width: 1180px) {
  .kanban__board {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .kanban-group--done {
    grid-column: 1 / -1;
  }
}

@media (max-width: 760px) {
  .kanban__board {
    grid-template-columns: 1fr;
  }

  .kanban-group--done {
    grid-column: auto;
  }

  .kanban-group__lanes {
    grid-template-columns: 1fr;
  }
}
</style>
