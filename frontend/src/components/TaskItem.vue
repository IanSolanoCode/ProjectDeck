<script setup>
import { computed } from 'vue'
import { formatDueDate, priorityLabel, TASK_STATUSES } from '../constants/tasks'

const props = defineProps({
  task: { type: Object, required: true },
  updating: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['edit', 'delete', 'status-change'])

const toneClass = computed(() => `tone-${props.task.status.replace(/_/g, '-')}`)

function onStatusChange(event) {
  const nextStatus = event.target.value

  // El selector vuelve al estado actual hasta que el servidor confirme el cambio.
  // Si el backend resuelve otro estado (por ejemplo, "En revisión" → "Aprobada"),
  // la prop task.status se actualiza y el selector muestra el estado real.
  event.target.value = props.task.status
  emit('status-change', nextStatus)
}
</script>

<template>
  <article class="task-item" :class="toneClass">
    <div class="task-item__main">
      <div class="task-item__heading">
        <h3 class="task-item__title">{{ task.title }}</h3>
        <span class="priority-badge" :class="`priority-badge--${task.priority}`">
          Prioridad {{ priorityLabel(task.priority).toLowerCase() }}
        </span>
      </div>

      <p v-if="task.description" class="task-item__description">{{ task.description }}</p>

      <dl class="task-item__meta">
        <div class="task-item__meta-item">
          <dt>Fecha límite</dt>
          <dd>{{ formatDueDate(task.due_date) }}</dd>
        </div>
        <div class="task-item__meta-item">
          <dt>Responsable</dt>
          <dd :class="{ 'task-item__unassigned': !task.assignee }">
            {{ task.assignee?.name ?? 'Sin responsable' }}
          </dd>
        </div>
      </dl>
    </div>

    <div class="task-item__side">
      <label class="task-item__status-label" :for="`task-status-${task.id}`">Estado</label>
      <select
        :id="`task-status-${task.id}`"
        class="task-item__status-select"
        :value="task.status"
        :disabled="updating"
        :aria-label="`Estado de ${task.title}`"
        @change="onStatusChange"
      >
        <option v-for="status in TASK_STATUSES" :key="status.value" :value="status.value">
          {{ status.label }}
        </option>
      </select>

      <span v-if="updating" class="task-item__updating" role="status">Actualizando…</span>
      <p v-if="error" class="task-item__error" role="alert">{{ error }}</p>

      <div class="task-item__actions">
        <button type="button" class="button button--ghost button--sm" @click="emit('edit')">
          Editar
        </button>
        <button
          type="button"
          class="button button--ghost button--sm task-item__delete"
          @click="emit('delete')"
        >
          Eliminar
        </button>
      </div>
    </div>
  </article>
</template>

<style scoped>
.task-item {
  --tone: var(--todo);
  --tone-soft: #edf1f6;

  display: grid;
  grid-template-columns: minmax(0, 1fr) 190px;
  gap: 16px 24px;
  padding: 18px 20px;
  border: 1px solid var(--line);
  border-left: 4px solid var(--tone);
  border-radius: 16px;
  background: var(--card);
  box-shadow: 0 12px 26px -24px rgba(19, 35, 60, 0.45);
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

.task-item__main {
  display: flex;
  flex-direction: column;
  gap: 10px;
  min-width: 0;
}

.task-item__heading {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 10px;
}

.task-item__title {
  font-size: 1.02rem;
  font-weight: 650;
  line-height: 1.3;
  letter-spacing: -0.015em;
  color: var(--ink);
  overflow-wrap: anywhere;
}

.priority-badge {
  display: inline-flex;
  align-items: center;
  padding: 3px 9px;
  border-radius: 999px;
  font-size: 0.72rem;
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

.task-item__description {
  font-size: 0.9rem;
  line-height: 1.55;
  color: var(--muted);
  white-space: pre-line;
  overflow-wrap: anywhere;
}

.task-item__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 28px;
}

.task-item__meta-item {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.task-item__meta-item dt {
  font-size: 0.72rem;
  color: var(--muted);
}

.task-item__meta-item dd {
  font-size: 0.86rem;
  font-weight: 550;
  color: var(--ink-soft);
}

.task-item__unassigned {
  color: var(--muted);
  font-style: italic;
  font-weight: 500;
}

.task-item__side {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-width: 0;
}

.task-item__status-label {
  font-size: 0.72rem;
  font-weight: 600;
  color: var(--muted);
}

.task-item__status-select {
  width: 100%;
  padding: 8px 10px;
  border: 1px solid var(--tone);
  border-radius: 9px;
  background: var(--tone-soft);
  color: var(--tone);
  font: inherit;
  font-size: 0.86rem;
  font-weight: 650;
  cursor: pointer;
}

.task-item__status-select:disabled {
  opacity: 0.65;
  cursor: progress;
}

.task-item__status-select:focus-visible {
  outline: 2px solid var(--brand);
  outline-offset: 2px;
}

.task-item__updating {
  font-size: 0.76rem;
  color: var(--muted);
}

.task-item__error {
  font-size: 0.78rem;
  line-height: 1.4;
  color: var(--danger);
}

.task-item__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: auto;
  padding-top: 4px;
}

.task-item__delete {
  border-color: #efc4c4;
  color: var(--danger);
}

.task-item__delete:hover {
  border-color: #e4b0b0;
  background: var(--danger-soft);
}

@media (max-width: 720px) {
  .task-item {
    grid-template-columns: 1fr;
    gap: 14px;
    padding: 16px;
  }

  .task-item__actions {
    margin-top: 0;
  }
}
</style>
