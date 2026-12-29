<script setup>
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

const props = defineProps({
  project: { type: Object, required: true },
})

const emit = defineEmits(['edit', 'delete'])

const dateFormatter = new Intl.DateTimeFormat('es', {
  day: 'numeric',
  month: 'short',
  year: 'numeric',
})

const isOwner = computed(() => props.project.role !== 'member')

const updatedAt = computed(() =>
  props.project.updated_at ? dateFormatter.format(new Date(props.project.updated_at)) : '',
)

const membersCount = computed(() => props.project.members_count ?? 0)

const progress = computed(() => {
  const total = props.project.tasks_count ?? 0

  if (total === 0) {
    return 0
  }

  return Math.round(((props.project.approved_tasks_count ?? 0) / total) * 100)
})
</script>

<template>
  <article class="project-card">
    <div class="project-card__top">
      <span class="project-card__glyph" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none">
          <rect x="4" y="5" width="4.5" height="14" rx="1.5" fill="currentColor" />
          <rect x="9.8" y="5" width="4.5" height="9.5" rx="1.5" fill="currentColor" opacity="0.62" />
          <rect x="15.6" y="5" width="4.5" height="6" rx="1.5" fill="currentColor" opacity="0.34" />
        </svg>
      </span>
      <div class="project-card__heading">
        <div class="project-card__title-row">
          <h2 class="project-card__name">{{ project.name }}</h2>
          <span v-if="!isOwner" class="project-card__badge">Como miembro</span>
        </div>
        <p v-if="!isOwner && project.owner" class="project-card__owner">
          Proyecto de {{ project.owner.name }}
        </p>
        <p v-if="updatedAt" class="project-card__date">
          <span>Actualizado el {{ updatedAt }}</span>
          <span v-if="isOwner && membersCount > 0">
            {{ membersCount }} {{ membersCount === 1 ? 'miembro' : 'miembros' }}
          </span>
        </p>
      </div>
    </div>

    <p v-if="project.description" class="project-card__description">{{ project.description }}</p>
    <p v-else class="project-card__description project-card__description--empty">
      Sin descripción.
    </p>

    <div class="project-card__progress">
      <div class="project-card__counts">
        <span>{{ project.tasks_count }} {{ project.tasks_count === 1 ? 'tarea' : 'tareas' }}</span>
        <span>
          {{ project.approved_tasks_count }}
          {{ project.approved_tasks_count === 1 ? 'aprobada' : 'aprobadas' }}
        </span>
      </div>
      <div class="project-card__bar" aria-hidden="true">
        <span :style="{ width: `${progress}%` }"></span>
      </div>
    </div>

    <div class="project-card__actions">
      <RouterLink
        :to="{ name: 'project', params: { id: project.id } }"
        class="button button--primary project-card__open"
      >
        Abrir proyecto
      </RouterLink>
      <div v-if="isOwner" class="project-card__secondary">
        <button type="button" class="button button--ghost button--sm" @click="emit('edit')">
          Editar
        </button>
        <button
          type="button"
          class="button button--ghost button--sm project-card__delete"
          @click="emit('delete')"
        >
          Eliminar
        </button>
      </div>
    </div>
  </article>
</template>

<style scoped>
.project-card {
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
  padding: 20px 22px;
  border: 1px solid var(--line);
  border-radius: 18px;
  background: var(--card);
  box-shadow: 0 16px 32px -28px rgba(19, 35, 60, 0.45);
  transition:
    border-color 0.15s ease,
    box-shadow 0.15s ease;
}

.project-card:hover {
  border-color: #aebfd6;
  box-shadow: 0 20px 36px -26px rgba(19, 35, 60, 0.4);
}

.project-card__top {
  display: flex;
  align-items: flex-start;
  gap: 12px;
}

.project-card__glyph {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 42px;
  height: 42px;
  border-radius: 12px;
  background: var(--brand-soft);
  color: var(--brand-strong);
}

.project-card__glyph svg {
  width: 22px;
  height: 22px;
}

.project-card__heading {
  min-width: 0;
}

.project-card__title-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 8px;
}

.project-card__name {
  font-size: 1.18rem;
  font-weight: 700;
  line-height: 1.25;
  letter-spacing: -0.02em;
  color: var(--ink);
  overflow-wrap: anywhere;
}

.project-card__badge {
  display: inline-flex;
  align-items: center;
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--brand-soft);
  color: var(--brand-strong);
  font-size: 0.7rem;
  font-weight: 650;
  white-space: nowrap;
}

.project-card__owner {
  margin-top: 3px;
  font-size: 0.84rem;
  font-weight: 550;
  color: var(--ink-soft);
  overflow-wrap: anywhere;
}

.project-card__date {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 10px;
  margin-top: 3px;
  font-size: 0.78rem;
  color: var(--muted);
}

.project-card__description {
  font-size: 0.9rem;
  line-height: 1.55;
  color: var(--ink-soft);
  white-space: pre-line;
  overflow-wrap: anywhere;
}

.project-card__description--empty {
  color: var(--muted);
  font-style: italic;
}

.project-card__progress {
  display: flex;
  flex-direction: column;
  gap: 7px;
  margin-top: auto;
}

.project-card__counts {
  display: flex;
  justify-content: space-between;
  gap: 10px;
  font-size: 0.8rem;
  color: var(--muted);
}

.project-card__bar {
  height: 6px;
  overflow: hidden;
  border-radius: 999px;
  background: #e3ebf4;
}

.project-card__bar span {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: var(--done);
  transition: width 0.25s ease;
}

.project-card__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding-top: 14px;
  border-top: 1px solid #e1e9f2;
}

.project-card__open {
  flex: 1 1 auto;
}

.project-card__secondary {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.project-card__delete {
  border-color: #efc4c4;
  color: var(--danger);
}

.project-card__delete:hover {
  border-color: #e4b0b0;
  background: var(--danger-soft);
}
</style>
