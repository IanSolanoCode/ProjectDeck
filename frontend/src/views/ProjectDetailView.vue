<script setup>
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import ConfirmDialog from '../components/ConfirmDialog.vue'
import KanbanBoard from '../components/KanbanBoard.vue'
import ProjectFormModal from '../components/ProjectFormModal.vue'
import ProjectMembers from '../components/ProjectMembers.vue'
import StatePanel from '../components/StatePanel.vue'
import TaskFormModal from '../components/TaskFormModal.vue'
import { useProjectsStore } from '../stores/projects'
import { useTasksStore } from '../stores/tasks'

const route = useRoute()
const router = useRouter()
const projects = useProjectsStore()
const tasks = useTasksStore()

const projectId = computed(() => route.params.id)

const showProjectForm = ref(false)
const showTaskForm = ref(false)
const editingTask = ref(null)
const taskToDelete = ref(null)
const projectToDelete = ref(false)

const approvedCount = computed(
  () => tasks.tasks.filter((task) => task.status === 'approved').length,
)

const isOwner = computed(() => projects.currentProject?.role === 'owner')

watch(
  projectId,
  (id) => {
    if (!id) {
      return
    }

    loadProject(id)
    loadTasks(id)
  },
  { immediate: true },
)

function loadProject(id = projectId.value) {
  projects.fetchProject(id)
}

function loadTasks(id = projectId.value) {
  tasks.fetchTasks(id)
}

function openProjectEdit() {
  projects.clearErrors()
  showProjectForm.value = true
}

function askDeleteProject() {
  projects.clearErrors()
  projectToDelete.value = true
}

function cancelDeleteProject() {
  if (projects.deleting) {
    return
  }

  projectToDelete.value = false
  projects.clearErrors()
}

async function confirmDeleteProject() {
  const ok = await projects.deleteProject(projectId.value)

  if (ok) {
    projectToDelete.value = false
    tasks.clear()
    await router.push({ name: 'projects' })
  }
}

function openTaskCreate() {
  tasks.clearErrors()
  tasks.clearStatusError()
  tasks.clearBoardError()
  editingTask.value = null
  showTaskForm.value = true
}

function openTaskEdit(task) {
  tasks.clearErrors()
  tasks.clearStatusError()
  tasks.clearBoardError()
  editingTask.value = task
  showTaskForm.value = true
}

function closeTaskForm() {
  showTaskForm.value = false
  editingTask.value = null
  tasks.clearErrors()
}

function askDeleteTask(task) {
  tasks.clearErrors()
  tasks.clearBoardError()
  taskToDelete.value = task
}

function cancelDeleteTask() {
  if (tasks.deleting) {
    return
  }

  taskToDelete.value = null
  tasks.clearErrors()
}

async function confirmDeleteTask() {
  const ok = await tasks.deleteTask(projectId.value, taskToDelete.value.id)

  if (ok) {
    taskToDelete.value = null
  }
}

</script>

<template>
  <div class="project-detail">
    <RouterLink :to="{ name: 'projects' }" class="back-link">
      <svg viewBox="0 0 16 16" fill="none" aria-hidden="true">
        <path
          d="M9.5 3.5 5 8l4.5 4.5"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linecap="round"
          stroke-linejoin="round"
        />
      </svg>
      Mis proyectos
    </RouterLink>

    <StatePanel
      v-if="projects.loadingProject"
      tone="loading"
      title="Cargando el proyecto…"
      text="Un momento mientras recuperamos sus datos."
    />

    <StatePanel
      v-else-if="!projects.currentProject"
      tone="error"
      title="No pudimos abrir este proyecto"
      :text="projects.errorMessage || 'El proyecto no existe o ya no está disponible.'"
    >
      <button type="button" class="button button--primary" @click="loadProject()">
        Reintentar
      </button>
      <RouterLink :to="{ name: 'projects' }" class="button button--ghost">
        Volver a mis proyectos
      </RouterLink>
    </StatePanel>

    <template v-else>
      <header class="project-header">
        <div class="project-header__text">
          <h1 class="project-header__title">{{ projects.currentProject.name }}</h1>
          <p
            v-if="projects.currentProject.description"
            class="project-header__description"
          >
            {{ projects.currentProject.description }}
          </p>
          <p v-else class="project-header__description project-header__description--empty">
            Este proyecto no tiene descripción.
          </p>
          <p v-if="!isOwner && projects.currentProject.owner" class="project-header__shared">
            Compartido contigo por {{ projects.currentProject.owner.name }}
          </p>
        </div>

        <div v-if="isOwner" class="project-header__actions">
          <button type="button" class="button button--ghost" @click="openProjectEdit">
            Editar proyecto
          </button>
          <button
            type="button"
            class="button button--ghost project-header__delete"
            @click="askDeleteProject"
          >
            Eliminar proyecto
          </button>
        </div>
      </header>

      <ProjectMembers :project="projects.currentProject" />

      <section class="tasks-section" aria-labelledby="tasks-title">
        <header class="tasks-section__header">
          <div class="tasks-section__heading">
            <h2 id="tasks-title" class="tasks-section__title">Tareas</h2>
            <span v-if="!tasks.loading && !tasks.errorMessage" class="tasks-section__count">
              {{ tasks.tasks.length }}
            </span>
            <span v-if="approvedCount > 0" class="tasks-section__approved">
              {{ approvedCount }} {{ approvedCount === 1 ? 'aprobada' : 'aprobadas' }}
            </span>
          </div>

          <button
            v-if="isOwner"
            type="button"
            class="button button--primary"
            @click="openTaskCreate"
          >
            <svg viewBox="0 0 16 16" fill="none" aria-hidden="true">
              <path
                d="M8 3v10M3 8h10"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
              />
            </svg>
            Nueva tarea
          </button>
        </header>

        <StatePanel
          v-if="tasks.loading"
          tone="loading"
          title="Cargando las tareas…"
          text="Estamos organizando lo que hay en este proyecto."
        />

        <StatePanel
          v-else-if="tasks.errorMessage && tasks.tasks.length === 0"
          tone="error"
          title="No pudimos cargar las tareas"
          :text="tasks.errorMessage"
        >
          <button type="button" class="button button--primary" @click="loadTasks()">
            Reintentar
          </button>
        </StatePanel>

        <template v-else>
          <div v-if="tasks.tasks.length === 0" class="tasks-empty">
            <div>
              <p class="tasks-empty__title">Este proyecto todavía no tiene tareas</p>
              <p class="tasks-empty__text">
                {{
                  isOwner
                    ? 'Crea la primera tarea y arrástrala entre carriles cuando quieras.'
                    : 'Cuando el dueño cree tareas, aparecerán aquí.'
                }}
              </p>
            </div>
            <button
              v-if="isOwner"
              type="button"
              class="button button--primary"
              @click="openTaskCreate"
            >
              Crear la primera tarea
            </button>
          </div>

          <KanbanBoard
            :project-id="projects.currentProject.id"
            :project="projects.currentProject"
            @edit="openTaskEdit"
            @delete="askDeleteTask"
          />
        </template>
      </section>

      <ProjectFormModal
        v-if="showProjectForm"
        :project="projects.currentProject"
        @close="showProjectForm = false"
      />

      <TaskFormModal
        v-if="showTaskForm"
        :project-id="projects.currentProject.id"
        :project="projects.currentProject"
        :task="editingTask"
        @close="closeTaskForm"
      />

      <ConfirmDialog
        v-if="projectToDelete"
        title="Eliminar proyecto"
        :message="`¿Seguro que quieres eliminar «${projects.currentProject.name}»? También se borrarán todas sus tareas y no se puede deshacer.`"
        confirm-label="Eliminar proyecto"
        :busy="projects.deleting"
        :error="projects.errorMessage"
        @confirm="confirmDeleteProject"
        @cancel="cancelDeleteProject"
      />

      <ConfirmDialog
        v-if="taskToDelete"
        title="Eliminar tarea"
        :message="`¿Seguro que quieres eliminar «${taskToDelete.title}»? No se puede deshacer.`"
        confirm-label="Eliminar tarea"
        :busy="tasks.deleting"
        :error="tasks.errorMessage"
        @confirm="confirmDeleteTask"
        @cancel="cancelDeleteTask"
      />
    </template>
  </div>
</template>

<style scoped>
.project-detail {
  display: flex;
  flex-direction: column;
  gap: clamp(18px, 2.6vw, 28px);
  width: min(100%, 1200px);
  margin: 0 auto;
}

.back-link {
  display: inline-flex;
  align-items: center;
  align-self: flex-start;
  gap: 6px;
  padding: 5px 8px 5px 4px;
  border-radius: 8px;
  color: var(--ink-soft);
  font-size: 0.88rem;
  font-weight: 600;
  text-decoration: none;
}

.back-link:hover {
  color: var(--ink);
}

.back-link svg {
  width: 15px;
  height: 15px;
}

.project-header {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 16px 24px;
}

.project-header__text {
  min-width: 0;
  flex: 1 1 320px;
}

.project-header__title {
  font-size: clamp(2rem, 4vw, 3rem);
  font-weight: 700;
  line-height: 1.06;
  letter-spacing: -0.04em;
  color: var(--ink);
  overflow-wrap: anywhere;
}

.project-header__description {
  max-width: 64ch;
  margin-top: 10px;
  font-size: 1rem;
  line-height: 1.6;
  color: var(--ink-soft);
  white-space: pre-line;
  overflow-wrap: anywhere;
}

.project-header__description--empty {
  color: var(--muted);
  font-style: italic;
}

.project-header__shared {
  margin-top: 8px;
  font-size: 0.88rem;
  font-weight: 600;
  color: var(--brand-strong);
}

.project-header__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.project-header__delete {
  border-color: #efc4c4;
  color: var(--danger);
}

.project-header__delete:hover {
  border-color: #e4b0b0;
  background: var(--danger-soft);
}

.tasks-section {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.tasks-section__header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.tasks-section__heading {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 10px;
}

.tasks-section__title {
  font-size: 1.3rem;
  font-weight: 700;
  letter-spacing: -0.025em;
  color: var(--ink);
}

.tasks-section__count {
  display: inline-flex;
  align-items: center;
  justify-content: center;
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

.tasks-section__approved {
  display: inline-flex;
  align-items: center;
  padding: 4px 10px;
  border-radius: 999px;
  background: var(--done-soft);
  color: var(--done);
  font-size: 0.76rem;
  font-weight: 650;
}

.tasks-section__header .button svg {
  width: 15px;
  height: 15px;
}

.tasks-empty {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px 20px;
  padding: 16px 18px;
  border: 1px dashed #b3c4d9;
  border-radius: 16px;
  background: rgba(248, 250, 253, 0.84);
}

.tasks-empty__title {
  font-size: 0.98rem;
  font-weight: 650;
  color: var(--ink);
}

.tasks-empty__text {
  margin-top: 3px;
  font-size: 0.86rem;
  line-height: 1.5;
  color: var(--muted);
}
</style>
