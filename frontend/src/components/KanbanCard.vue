<script setup>
import { computed } from 'vue'
import { formatDueDate, priorityLabel, statusLabel, TASK_STATUSES } from '../constants/tasks'

const props = defineProps({
  task: { type: Object, required: true },
  updating: { type: Boolean, default: false },
  error: { type: String, default: '' },
  canMove: { type: Boolean, default: true },
  canManage: { type: Boolean, default: true },
  canReview: { type: Boolean, default: false },
  statusOptions: { type: Array, default: () => TASK_STATUSES },
  busy: { type: Boolean, default: false },
})

const emit = defineEmits(['edit', 'delete', 'status-change', 'approve', 'return'])

const toneClass = computed(() => `tone-${props.task.status.replace(/_/g, '-')}`)

// El servidor devuelve los comentarios del más antiguo al más reciente; mostramos el último.
const latestComment = computed(() => {
  const comments = props.task.comments ?? []

  return comments.length > 0 ? comments[comments.length - 1] : null
})

function onStatusChange(event) {
  const nextStatus = event.target.value

  // El selector vuelve al estado actual hasta que el servidor confirme el cambio.
  event.target.value = props.task.status
  emit('status-change', nextStatus)
}
</script>

<template>
  <article class="kanban-card" :class="toneClass" :data-task-id="task.id">
    <header class="kanban-card__top">
      <span
        v-if="canMove"
        class="drag-handle"
        title="Arrastra para mover o reordenar"
        aria-hidden="true"
      >
        <svg viewBox="0 0 16 16" fill="currentColor">
          <circle cx="5.5" cy="3.5" r="1.3" />
          <circle cx="10.5" cy="3.5" r="1.3" />
          <circle cx="5.5" cy="8" r="1.3" />
          <circle cx="10.5" cy="8" r="1.3" />
          <circle cx="5.5" cy="12.5" r="1.3" />
          <circle cx="10.5" cy="12.5" r="1.3" />
        </svg>
      </span>

      <p class="kanban-card__title">{{ task.title }}</p>

      <span class="priority-badge" :class="`priority-badge--${task.priority}`">
        Prioridad {{ priorityLabel(task.priority).toLowerCase() }}
      </span>
    </header>

    <p v-if="task.description" class="kanban-card__description">{{ task.description }}</p>

    <dl class="kanban-card__meta">
      <div class="kanban-card__meta-item">
        <dt>Fecha límite</dt>
        <dd>{{ formatDueDate(task.due_date) }}</dd>
      </div>
      <div class="kanban-card__meta-item">
        <dt>Responsable</dt>
        <dd :class="{ 'kanban-card__unassigned': !task.assignee }">
          {{ task.assignee?.name ?? 'Sin responsable' }}
        </dd>
      </div>
    </dl>

    <template v-if="canMove">
      <label class="kanban-card__status-label" :for="`task-status-${task.id}`">Estado</label>
      <select
        :id="`task-status-${task.id}`"
        class="kanban-card__status-select"
        :value="task.status"
        :disabled="updating"
        :aria-label="`Estado de ${task.title}`"
        @change="onStatusChange"
      >
        <option v-for="status in statusOptions" :key="status.value" :value="status.value">
          {{ status.label }}
        </option>
      </select>

      <span v-if="updating" class="kanban-card__updating" role="status">Actualizando…</span>
    </template>

    <span v-else class="kanban-card__status-static">{{ statusLabel(task.status) }}</span>

    <p v-if="error" class="kanban-card__error" role="alert">{{ error }}</p>

    <div v-if="canReview" class="kanban-card__review">
      <button
        type="button"
        class="button button--primary button--sm"
        :disabled="busy || updating"
        @click="emit('approve')"
      >
        Aprobar
      </button>
      <button
        type="button"
        class="button button--ghost button--sm"
        :disabled="busy || updating"
        @click="emit('return')"
      >
        Devolver…
      </button>
    </div>

    <div v-if="latestComment" class="kanban-card__comment">
      <p class="kanban-card__comment-label">Comentario de devolución</p>
      <p class="kanban-card__comment-body">{{ latestComment.body }}</p>
      <p v-if="latestComment.author" class="kanban-card__comment-author">
        {{ latestComment.author.name }}
      </p>
    </div>

    <div v-if="canManage" class="kanban-card__actions">
      <button type="button" class="button button--ghost button--sm" @click="emit('edit')">
        Editar
      </button>
      <button
        type="button"
        class="button button--ghost button--sm kanban-card__delete"
        @click="emit('delete')"
      >
        Eliminar
      </button>
    </div>
  </article>
</template>

<style scoped>
.kanban-card {
  --tone: var(--todo);
  --tone-soft: #edf1f6;

  display: flex;
  flex-direction: column;
  gap: 8px;
  min-width: 0;
  padding: 11px 12px 12px;
  border: 1px solid #d5e0ec;
  border-left: 3px solid var(--tone);
  border-radius: 13px;
  background: var(--card);
  box-shadow: 0 8px 18px -16px rgba(19, 35, 60, 0.4);
}

.tone-todo {
  --tone: var(--todo);
  --tone-soft: #edf1f6;
}

.tone-in-progress {
  --tone: var(--brand);
  --tone-soft: var(--brand-soft);
}

.tone-in-review {
  --tone: #9a6200;
  --tone-soft: var(--warn-soft);
}

.tone-approved {
  --tone: var(--done);
  --tone-soft: var(--done-soft);
}

.kanban-card__top {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 4px 8px;
}

.drag-handle {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  min-width: 30px;
  min-height: 30px;
  margin: -5px 0 -5px -6px;
  border-radius: 8px;
  color: #8496ad;
  cursor: grab;
  touch-action: none;
  user-select: none;
  -webkit-user-select: none;
  transition:
    background-color 0.15s ease,
    color 0.15s ease;
}

.drag-handle:hover {
  background: #eef3f9;
  color: var(--ink-soft);
}

.drag-handle svg {
  width: 16px;
  height: 16px;
}

.kanban-card__title {
  flex: 1 1 120px;
  min-width: 0;
  font-size: 0.92rem;
  font-weight: 650;
  line-height: 1.32;
  letter-spacing: -0.01em;
  color: var(--ink);
  overflow-wrap: anywhere;
}

.priority-badge {
  display: inline-flex;
  align-items: center;
  padding: 2px 8px;
  border-radius: 999px;
  font-size: 0.68rem;
  font-weight: 600;
  white-space: nowrap;
}

.priority-badge--low {
  background: #e8eef6;
  color: var(--ink-soft);
}

.priority-badge--medium {
  background: var(--brand-soft);
  color: var(--brand-strong);
}

.priority-badge--high {
  background: var(--danger-soft);
  color: var(--danger);
}

.kanban-card__description {
  display: -webkit-box;
  overflow: hidden;
  font-size: 0.82rem;
  line-height: 1.5;
  color: var(--muted);
  overflow-wrap: anywhere;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 3;
  line-clamp: 3;
}

.kanban-card__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 18px;
}

.kanban-card__meta-item {
  display: flex;
  flex-direction: column;
  gap: 1px;
  min-width: 0;
}

.kanban-card__meta-item dt {
  font-size: 0.68rem;
  color: var(--muted);
}

.kanban-card__meta-item dd {
  font-size: 0.8rem;
  font-weight: 550;
  color: var(--ink-soft);
  overflow-wrap: anywhere;
}

.kanban-card__unassigned {
  color: var(--muted);
  font-style: italic;
  font-weight: 500;
}

.kanban-card__status-label {
  font-size: 0.68rem;
  font-weight: 600;
  color: var(--muted);
}

.kanban-card__status-select {
  width: 100%;
  margin-top: -5px;
  padding: 6px 8px;
  border: 1px solid var(--tone);
  border-radius: 8px;
  background: var(--tone-soft);
  color: var(--tone);
  font: inherit;
  font-size: 0.8rem;
  font-weight: 650;
  cursor: pointer;
}

.kanban-card__status-select:disabled {
  opacity: 0.65;
  cursor: progress;
}

.kanban-card__status-select:focus-visible {
  outline: 2px solid var(--brand);
  outline-offset: 2px;
}

.kanban-card__status-static {
  display: inline-flex;
  align-self: flex-start;
  align-items: center;
  padding: 5px 10px;
  border: 1px solid var(--tone);
  border-radius: 999px;
  background: var(--tone-soft);
  color: var(--tone);
  font-size: 0.76rem;
  font-weight: 650;
}

.kanban-card__updating {
  font-size: 0.72rem;
  color: var(--muted);
}

.kanban-card__error {
  font-size: 0.76rem;
  line-height: 1.4;
  color: var(--danger);
}

.kanban-card__review {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.kanban-card__review .button {
  padding: 5px 10px;
  border-radius: 7px;
  font-size: 0.76rem;
}

.kanban-card__comment {
  display: flex;
  flex-direction: column;
  gap: 3px;
  padding: 8px 10px;
  border-left: 3px solid #9a6200;
  border-radius: 0 8px 8px 0;
  background: var(--warn-soft);
}

.kanban-card__comment-label {
  font-size: 0.66rem;
  font-weight: 700;
  letter-spacing: 0.01em;
  text-transform: uppercase;
  color: #7a4e00;
}

.kanban-card__comment-body {
  font-size: 0.8rem;
  line-height: 1.45;
  color: var(--ink);
  white-space: pre-line;
  overflow-wrap: anywhere;
}

.kanban-card__comment-author {
  font-size: 0.7rem;
  color: var(--muted);
  overflow-wrap: anywhere;
}

.kanban-card__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 2px;
}

.kanban-card__actions .button {
  padding: 5px 9px;
  border-radius: 7px;
  font-size: 0.76rem;
}

.kanban-card__delete {
  border-color: #efc4c4;
  color: var(--danger);
}

.kanban-card__delete:hover {
  border-color: #e4b0b0;
  background: var(--danger-soft);
}

@media (pointer: coarse) {
  .drag-handle {
    min-width: 40px;
    min-height: 42px;
    margin: -9px -2px -9px -10px;
  }

  .drag-handle svg {
    width: 19px;
    height: 19px;
  }
}
</style>
