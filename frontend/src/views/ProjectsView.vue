<script setup>
import { computed, onMounted, ref } from 'vue'
import ConfirmDialog from '../components/ConfirmDialog.vue'
import ProjectCard from '../components/ProjectCard.vue'
import ProjectFormModal from '../components/ProjectFormModal.vue'
import StatePanel from '../components/StatePanel.vue'
import { useProjectsStore } from '../stores/projects'
import { useTasksStore } from '../stores/tasks'

const projects = useProjectsStore()
const tasks = useTasksStore()

const showForm = ref(false)
const editingProject = ref(null)
const projectToDelete = ref(null)

const ownedProjects = computed(() =>
  projects.projects.filter((project) => project.role !== 'member'),
)

const sharedProjects = computed(() =>
  projects.projects.filter((project) => project.role === 'member'),
)

const showOwnedSection = computed(
  () => ownedProjects.value.length > 0 || sharedProjects.value.length === 0,
)

onMounted(() => {
  projects.fetchProjects()
})

function openCreate() {
  projects.clearErrors()
  editingProject.value = null
  showForm.value = true
}

function openEdit(project) {
  projects.clearErrors()
  editingProject.value = project
  showForm.value = true
}

function closeForm() {
  showForm.value = false
  editingProject.value = null
  projects.clearErrors()
}

function askDelete(project) {
  projects.clearErrors()
  projectToDelete.value = project
}

function cancelDelete() {
  if (projects.deleting) {
    return
  }

  projectToDelete.value = null
  projects.clearErrors()
}

async function confirmDelete() {
  const ok = await projects.deleteProject(projectToDelete.value.id)

  if (ok) {
    tasks.clear()
    projectToDelete.value = null
  }
}
</script>

<template>
  <div class="projects-view">
    <header class="projects-view__header">
      <div>
        <h1 class="projects-view__title">Tus proyectos</h1>
        <p class="projects-view__lead">
          Crea un proyecto, organízalo en tareas y lleva el control de lo que ya está aprobado.
          Aquí también aparecen los proyectos en los que participas como miembro.
        </p>
      </div>
      <button type="button" class="button button--primary" @click="openCreate">
        <svg viewBox="0 0 16 16" fill="none" aria-hidden="true">
          <path d="M8 3v10M3 8h10" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
        </svg>
        Nuevo proyecto
      </button>
    </header>

    <StatePanel
      v-if="projects.loading"
      tone="loading"
      title="Cargando tus proyectos…"
      text="Estamos reuniendo tus proyectos y sus tareas."
    />

    <StatePanel
      v-else-if="projects.errorMessage"
      tone="error"
      title="No pudimos cargar tus proyectos"
      :text="projects.errorMessage"
    >
      <button type="button" class="button button--primary" @click="projects.fetchProjects()">
        Reintentar
      </button>
    </StatePanel>

    <StatePanel
      v-else-if="projects.projects.length === 0"
      tone="empty"
      title="Aún no tienes proyectos"
      text="Empieza con uno pequeño: un nombre, una idea y las primeras tareas. Lo demás se irá sumando."
    >
      <button type="button" class="button button--primary" @click="openCreate">
        Crear mi primer proyecto
      </button>
    </StatePanel>

    <template v-else>
      <section
        v-if="showOwnedSection"
        class="projects-section"
        aria-label="Tus proyectos"
      >
        <header v-if="sharedProjects.length > 0" class="projects-section__header">
          <h2 class="projects-section__title">Tuyos</h2>
          <span class="projects-section__count">{{ ownedProjects.length }}</span>
        </header>

        <div v-if="ownedProjects.length > 0" class="projects-grid">
          <ProjectCard
            v-for="project in ownedProjects"
            :key="project.id"
            :project="project"
            @edit="openEdit(project)"
            @delete="askDelete(project)"
          />
        </div>

        <p v-else class="projects-section__empty">
          Aún no tienes proyectos propios. Crea uno con «Nuevo proyecto».
        </p>
      </section>

      <section
        v-if="sharedProjects.length > 0"
        class="projects-section"
        aria-label="Proyectos compartidos contigo"
      >
        <header class="projects-section__header">
          <h2 class="projects-section__title">Compartidos contigo</h2>
          <span class="projects-section__count">{{ sharedProjects.length }}</span>
        </header>

        <div class="projects-grid">
          <ProjectCard
            v-for="project in sharedProjects"
            :key="project.id"
            :project="project"
          />
        </div>
      </section>
    </template>

    <ProjectFormModal v-if="showForm" :project="editingProject" @close="closeForm" />

    <ConfirmDialog
      v-if="projectToDelete"
      title="Eliminar proyecto"
      :message="`¿Seguro que quieres eliminar «${projectToDelete.name}»? También se borrarán todas sus tareas y no se puede deshacer.`"
      confirm-label="Eliminar proyecto"
      :busy="projects.deleting"
      :error="projects.errorMessage"
      @confirm="confirmDelete"
      @cancel="cancelDelete"
    />
  </div>
</template>

<style scoped>
.projects-view {
  display: flex;
  flex-direction: column;
  gap: clamp(22px, 3vw, 32px);
  width: min(100%, 1100px);
  margin: 0 auto;
}

.projects-view__header {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 16px 24px;
}

.projects-view__title {
  font-size: clamp(2.2rem, 4.6vw, 3.4rem);
  font-weight: 700;
  line-height: 1.04;
  letter-spacing: -0.04em;
  color: var(--ink);
}

.projects-view__lead {
  max-width: 56ch;
  margin-top: 10px;
  font-size: 1rem;
  line-height: 1.6;
  color: var(--ink-soft);
}

.projects-view__header .button svg {
  width: 15px;
  height: 15px;
}

.projects-section {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.projects-section__header {
  display: flex;
  align-items: center;
  gap: 8px;
}

.projects-section__title {
  font-size: 1.15rem;
  font-weight: 700;
  letter-spacing: -0.02em;
  color: var(--ink);
}

.projects-section__count {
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

.projects-section__empty {
  padding: 16px 18px;
  border: 1px dashed #b9c9dc;
  border-radius: 14px;
  background: rgba(248, 250, 253, 0.84);
  color: var(--muted);
  font-size: 0.9rem;
  line-height: 1.55;
}

.projects-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
  gap: clamp(14px, 1.8vw, 20px);
  align-items: stretch;
}
</style>
