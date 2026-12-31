<script setup>
import { computed } from 'vue'
import { VueDraggable } from 'vue-draggable-plus'
import KanbanCard from './KanbanCard.vue'
import { TASK_STATUSES } from '../constants/tasks'

const props = defineProps({
  modelValue: { type: Array, required: true },
  status: { type: String, required: true },
  title: { type: String, required: true },
  hint: { type: String, default: '' },
  headingTag: { type: String, default: 'h3' },
  headingId: { type: String, required: true },
  disabled: { type: Boolean, default: false },
  updatingTaskId: { type: [Number, String, null], default: null },
  statusErrorTaskId: { type: [Number, String, null], default: null },
  statusError: { type: String, default: '' },
  /** (task) => boolean: si esta tarjeta se puede mover en el tablero */
  canMove: { type: Function, required: true },
  canManage: { type: Boolean, default: true },
  /** (task) => boolean: si el dueño puede aprobar o devolver esta tarjeta */
  canReview: { type: Function, default: () => false },
  statusOptions: { type: Array, default: () => TASK_STATUSES },
  busy: { type: Boolean, default: false },
})

const emit = defineEmits([
  'update:modelValue',
  'start',
  'end',
  'edit',
  'delete',
  'status-change',
  'approve',
  'return',
])

const list = computed({
  get: () => props.modelValue,
  set: (value) => emit('update:modelValue', value),
})

const tone = computed(() => props.status.replace(/_/g, '-'))
</script>

<template>
  <div class="kanban-lane" :class="`kanban-lane--${tone}`">
    <header class="kanban-lane__header">
      <component :is="headingTag" :id="headingId" class="kanban-lane__title">
        <span class="kanban-lane__dot" aria-hidden="true"></span>
        {{ title }}
      </component>
      <span class="kanban-lane__count">{{ modelValue.length }}</span>
    </header>

    <p v-if="hint" class="kanban-lane__hint">{{ hint }}</p>

    <div class="kanban-lane__dropzone">
      <VueDraggable
        v-model="list"
        class="kanban-lane__list"
        :group="{ name: 'tasks' }"
        handle=".drag-handle"
        :animation="180"
        :disabled="disabled"
        :force-fallback="true"
        :fallback-on-body="true"
        :scroll="true"
        :bubble-scroll="true"
        :scroll-sensitivity="90"
        :scroll-speed="16"
        :touch-start-threshold="4"
        ghost-class="kanban-card--ghost"
        chosen-class="kanban-card--chosen"
        drag-class="kanban-card--drag"
        @start="emit('start', $event)"
        @end="emit('end', $event)"
      >
        <KanbanCard
          v-for="task in modelValue"
          :key="task.id"
          :task="task"
          :updating="updatingTaskId === task.id"
          :error="statusErrorTaskId === task.id ? statusError : ''"
          :can-move="canMove(task)"
          :can-manage="canManage"
          :can-review="canReview(task)"
          :status-options="statusOptions"
          :busy="busy"
          @edit="emit('edit', task)"
          @delete="emit('delete', task)"
          @status-change="emit('status-change', task, $event)"
          @approve="emit('approve', task)"
          @return="emit('return', task)"
        />
      </VueDraggable>

      <p v-if="modelValue.length === 0" class="kanban-lane__empty" aria-hidden="true">
        Suelta una tarea aquí
      </p>
    </div>
  </div>
</template>

<style scoped>
.kanban-lane {
  --tone: var(--todo);
  --tone-soft: #edf1f6;

  display: flex;
  flex-direction: column;
  gap: 10px;
  min-width: 0;
  padding: 13px;
  border: 1px solid var(--line);
  border-top: 3px solid var(--tone);
  border-radius: 18px;
  background: rgba(247, 250, 253, 0.86);
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.9);
}

.kanban-lane--todo {
  --tone: var(--todo);
  --tone-soft: #edf1f6;
}

.kanban-lane--in-progress {
  --tone: var(--brand);
  --tone-soft: var(--brand-soft);
  background: rgba(240, 245, 253, 0.92);
}

.kanban-lane--in-review {
  --tone: #9a6200;
  --tone-soft: var(--warn-soft);
}

.kanban-lane--approved {
  --tone: var(--done);
  --tone-soft: var(--done-soft);
}

.kanban-lane__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 2px 3px 0;
}

.kanban-lane__title {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 0.97rem;
  font-weight: 650;
  letter-spacing: -0.015em;
  color: var(--ink);
}

.kanban-lane__dot {
  flex-shrink: 0;
  width: 9px;
  height: 9px;
  border-radius: 50%;
  background: var(--tone);
}

.kanban-lane__count {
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

.kanban-lane__hint {
  margin-top: -4px;
  padding: 0 3px;
  font-size: 0.74rem;
  line-height: 1.4;
  color: var(--muted);
}

.kanban-lane__dropzone {
  position: relative;
  flex: 1;
}

.kanban-lane__list {
  display: flex;
  flex-direction: column;
  gap: 10px;
  min-height: 112px;
  height: 100%;
}

.kanban-lane__empty {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 14px;
  border: 1px dashed #b9c9dc;
  border-radius: 12px;
  background: rgba(255, 255, 255, 0.35);
  color: var(--muted);
  font-size: 0.8rem;
  text-align: center;
  pointer-events: none;
}
</style>
