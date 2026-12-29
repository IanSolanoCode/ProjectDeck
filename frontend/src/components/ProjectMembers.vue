<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import ConfirmDialog from './ConfirmDialog.vue'
import { useCompanionsStore } from '../stores/companions'
import { useProjectsStore } from '../stores/projects'
import { useTasksStore } from '../stores/tasks'

const props = defineProps({
  project: { type: Object, required: true },
})

const companions = useCompanionsStore()
const projects = useProjectsStore()
const tasks = useTasksStore()

const selectedCompanionId = ref('')
const companionToRemove = ref(null)

const isOwner = computed(() => props.project.role === 'owner')
const owner = computed(() => props.project.owner ?? null)
const members = computed(() => props.project.members ?? [])
const teamCount = computed(() => (owner.value ? 1 : 0) + members.value.length)

const memberIds = computed(() => new Set(members.value.map((member) => member.id)))
const availableCompanions = computed(() =>
  companions.companions.filter((companion) => !memberIds.value.has(companion.id)),
)

watch(availableCompanions, (list) => {
  if (
    selectedCompanionId.value &&
    !list.some((companion) => String(companion.id) === String(selectedCompanionId.value))
  ) {
    selectedCompanionId.value = ''
  }
})

onMounted(() => {
  projects.clearMemberError()

  if (isOwner.value) {
    companions.fetchCompanions()
  }
})

watch(
  () => props.project.id,
  () => {
    selectedCompanionId.value = ''
    companionToRemove.value = null
    projects.clearMemberError()

    if (isOwner.value) {
      companions.fetchCompanions()
    }
  },
)

function initialsOf(name) {
  const parts = (name ?? '').trim().split(/\s+/).filter(Boolean)

  if (parts.length === 0) {
    return '?'
  }

  const letters = parts.length > 1 ? parts[0][0] + parts[1][0] : parts[0].slice(0, 2)

  return letters.toUpperCase()
}

async function addMember() {
  if (!selectedCompanionId.value) {
    return
  }

  const saved = await projects.addMember(props.project.id, Number(selectedCompanionId.value))

  if (saved) {
    selectedCompanionId.value = ''
  }
}

function askRemove(member) {
  projects.clearMemberError()
  companionToRemove.value = member
}

function cancelRemove() {
  if (projects.removingMemberId !== null) {
    return
  }

  companionToRemove.value = null
  projects.clearMemberError()
}

async function confirmRemove() {
  if (!companionToRemove.value) {
    return
  }

  const removedId = companionToRemove.value.id
  const ok = await projects.removeMember(props.project.id, removedId)

  if (ok) {
    companionToRemove.value = null
    // Sus tareas han quedado "Sin responsable": refrescamos el tablero.
    await tasks.refreshTasks(props.project.id)
  }
}
</script>

<template>
  <section class="members-panel" aria-labelledby="members-title">
    <header class="members-panel__header">
      <div>
        <h2 id="members-title" class="members-panel__title">Miembros</h2>
        <p class="members-panel__lead">
          {{
            isOwner
              ? 'Elige qué compañeros participan en este proyecto.'
              : 'Estas son las personas que participan en este proyecto.'
          }}
        </p>
      </div>
      <span class="members-panel__count">
        {{ teamCount }}
        <span class="sr-only">{{ teamCount === 1 ? 'persona' : 'personas' }}</span>
      </span>
    </header>

    <ul class="members-list">
      <li v-if="owner" class="member">
        <span class="member__avatar" aria-hidden="true">{{ initialsOf(owner.name) }}</span>
        <p class="member__name">{{ owner.name }}</p>
        <span class="member__role">Dueño</span>
      </li>

      <li v-for="member in members" :key="member.id" class="member">
        <span class="member__avatar member__avatar--member" aria-hidden="true">
          {{ initialsOf(member.name) }}
        </span>
        <p class="member__name">{{ member.name }}</p>
        <span class="member__role member__role--member">Miembro</span>
        <button
          v-if="isOwner"
          type="button"
          class="button button--ghost button--sm member__remove"
          :disabled="projects.removingMemberId === member.id"
          @click="askRemove(member)"
        >
          {{ projects.removingMemberId === member.id ? 'Quitando…' : 'Quitar' }}
        </button>
      </li>
    </ul>

    <p v-if="members.length === 0" class="members-panel__empty">
      {{
        isOwner
          ? 'Todavía no has agregado a ningún compañero a este proyecto.'
          : 'Por ahora solo participa el dueño.'
      }}
    </p>

    <template v-if="isOwner">
      <p v-if="companions.loading" class="members-panel__note" role="status">
        Cargando tus compañeros…
      </p>

      <div v-else-if="companions.loadError" class="members-panel__load-error" role="alert">
        <span>{{ companions.loadError }}</span>
        <button type="button" class="button button--ghost button--sm" @click="companions.fetchCompanions()">
          Reintentar
        </button>
      </div>

      <form
        v-else-if="availableCompanions.length > 0"
        class="members-add"
        novalidate
        @submit.prevent="addMember"
      >
        <div class="members-add__field">
          <label for="project-member-select" class="members-add__label">Agregar miembro</label>
          <select id="project-member-select" v-model="selectedCompanionId" class="members-add__select">
            <option value="" disabled>Elige un compañero</option>
            <option
              v-for="companion in availableCompanions"
              :key="companion.id"
              :value="companion.id"
            >
              {{ companion.name }}
            </option>
          </select>
        </div>
        <button
          type="submit"
          class="button button--primary members-add__submit"
          :disabled="!selectedCompanionId || projects.addingMember"
        >
          {{ projects.addingMember ? 'Agregando…' : 'Agregar' }}
        </button>
      </form>

      <p v-else class="members-panel__note members-panel__note--empty">
        No tienes compañeros disponibles para agregar.
        <RouterLink :to="{ name: 'perfil' }" class="text-link">
          Gestiona tus compañeros en tu perfil
        </RouterLink>
      </p>

      <p v-if="projects.memberError" class="auth-alert" role="alert">
        {{ projects.memberError }}
      </p>
    </template>

    <ConfirmDialog
      v-if="companionToRemove"
      title="Quitar miembro"
      :message="`¿Quitar a ${companionToRemove.name} de este proyecto? Perderá el acceso al proyecto y a sus tareas, y las tareas que tenga asignadas aquí quedarán «Sin responsable».`"
      confirm-label="Quitar miembro"
      busy-label="Quitando…"
      :busy="projects.removingMemberId === companionToRemove.id"
      :error="projects.memberError"
      @confirm="confirmRemove"
      @cancel="cancelRemove"
    />
  </section>
</template>

<style scoped>
.members-panel {
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 0;
  padding: 16px 18px;
  border: 1px solid var(--line);
  border-radius: 18px;
  background: rgba(248, 250, 253, 0.86);
}

.members-panel__header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}

.members-panel__title {
  font-size: 1.05rem;
  font-weight: 700;
  letter-spacing: -0.02em;
  color: var(--ink);
}

.members-panel__lead {
  margin-top: 3px;
  font-size: 0.86rem;
  line-height: 1.5;
  color: var(--muted);
}

.members-panel__count {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  min-width: 26px;
  height: 26px;
  padding: 0 8px;
  border-radius: 999px;
  background: rgba(19, 35, 60, 0.08);
  color: var(--ink-soft);
  font-family: var(--font-mono);
  font-size: 0.72rem;
  font-weight: 600;
}

.members-list {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.member {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  max-width: 100%;
  padding: 6px 8px 6px 6px;
  border: 1px solid #dbe5f0;
  border-radius: 999px;
  background: #ffffff;
}

.member__avatar {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: var(--ink);
  color: #f6f9fd;
  font-family: var(--font-mono);
  font-size: 0.65rem;
  font-weight: 700;
}

.member__avatar--member {
  background: var(--brand-soft);
  color: var(--brand-strong);
}

.member__name {
  min-width: 0;
  margin: 0;
  font-size: 0.86rem;
  font-weight: 600;
  color: var(--ink);
  overflow-wrap: anywhere;
}

.member__role {
  flex-shrink: 0;
  padding: 2px 7px;
  border-radius: 999px;
  background: #e8eef6;
  color: var(--ink-soft);
  font-size: 0.68rem;
  font-weight: 600;
}

.member__role--member {
  background: var(--brand-soft);
  color: var(--brand-strong);
}

.member__remove {
  flex-shrink: 0;
  padding: 4px 9px;
  border-color: #efc4c4;
  border-radius: 999px;
  color: var(--danger);
  font-size: 0.74rem;
}

.member__remove:hover:not(:disabled) {
  border-color: #e4b0b0;
  background: var(--danger-soft);
}

.members-panel__empty,
.members-panel__note {
  margin: 0;
  font-size: 0.84rem;
  line-height: 1.5;
  color: var(--muted);
}

.members-panel__note--empty {
  padding-top: 2px;
}

.members-panel__load-error {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  font-size: 0.84rem;
  color: var(--danger);
}

.members-add {
  display: flex;
  align-items: flex-end;
  flex-wrap: wrap;
  gap: 8px;
  padding-top: 4px;
}

.members-add__field {
  display: flex;
  flex: 1 1 220px;
  flex-direction: column;
  gap: 5px;
  min-width: 0;
}

.members-add__label {
  font-size: 0.78rem;
  font-weight: 600;
  color: var(--ink-soft);
}

.members-add__select {
  width: 100%;
  padding: 9px 11px;
  border: 1px solid #b9c9dc;
  border-radius: 10px;
  background: #fbfdff;
  color: var(--ink);
  font: inherit;
  font-size: 0.9rem;
  cursor: pointer;
}

.members-add__select:focus-visible {
  outline: none;
  border-color: var(--brand);
  box-shadow: 0 0 0 3px rgba(40, 81, 200, 0.22);
}

.members-add__submit {
  flex-shrink: 0;
}

@media (max-width: 520px) {
  .members-add__field {
    flex-basis: 100%;
  }

  .members-add__submit {
    width: 100%;
  }
}
</style>
