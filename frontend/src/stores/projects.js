import { ref } from 'vue'
import { defineStore } from 'pinia'
import { normalizeApiError } from '../services/api'
import {
  addProjectMember as addProjectMemberRequest,
  createProject as createProjectRequest,
  deleteProject as deleteProjectRequest,
  fetchProject as fetchProjectRequest,
  fetchProjects as fetchProjectsRequest,
  removeProjectMember as removeProjectMemberRequest,
  updateProject as updateProjectRequest,
} from '../services/projects'

export const useProjectsStore = defineStore('projects', () => {
  const projects = ref([])
  const currentProject = ref(null)
  const loading = ref(false)
  const loadingProject = ref(false)
  const saving = ref(false)
  const deleting = ref(false)
  const addingMember = ref(false)
  const removingMemberId = ref(null)
  const memberError = ref('')
  const errorMessage = ref('')
  const fieldErrors = ref({})

  function clearErrors() {
    errorMessage.value = ''
    fieldErrors.value = {}
  }

  function clearMemberError() {
    memberError.value = ''
  }

  function applyApiError(error) {
    const { status, message, fieldErrors: fields } = normalizeApiError(error)

    fieldErrors.value = fields

    const hasFieldErrors = Object.keys(fields).length > 0
    errorMessage.value = status === 422 && hasFieldErrors ? '' : message
  }

  function upsertProject(project) {
    const index = projects.value.findIndex((item) => item.id === project.id)

    if (index !== -1) {
      projects.value.splice(index, 1)
    }

    // El backend ordena por updated_at descendente; mantenemos el mismo criterio.
    projects.value.unshift(project)

    if (currentProject.value?.id === project.id) {
      currentProject.value = project
    }
  }

  async function fetchProjects() {
    clearErrors()
    loading.value = true
    projects.value = []

    try {
      projects.value = await fetchProjectsRequest()

      return true
    } catch (error) {
      applyApiError(error)

      return false
    } finally {
      loading.value = false
    }
  }

  async function fetchProject(id) {
    clearErrors()
    loadingProject.value = true
    currentProject.value = null

    try {
      currentProject.value = await fetchProjectRequest(id)

      return true
    } catch (error) {
      applyApiError(error)

      return false
    } finally {
      loadingProject.value = false
    }
  }

  async function createProject(payload) {
    clearErrors()
    saving.value = true

    try {
      const project = await createProjectRequest(payload)
      upsertProject(project)

      return project
    } catch (error) {
      applyApiError(error)

      return null
    } finally {
      saving.value = false
    }
  }

  async function updateProject(id, payload) {
    clearErrors()
    saving.value = true

    try {
      const project = await updateProjectRequest(id, payload)
      upsertProject(project)

      return project
    } catch (error) {
      applyApiError(error)

      return null
    } finally {
      saving.value = false
    }
  }

  async function deleteProject(id) {
    clearErrors()
    deleting.value = true

    try {
      await deleteProjectRequest(id)
      projects.value = projects.value.filter((item) => item.id !== id)

      if (currentProject.value?.id === id) {
        currentProject.value = null
      }

      return true
    } catch (error) {
      applyApiError(error)

      return false
    } finally {
      deleting.value = false
    }
  }

  async function addMember(projectId, userId) {
    clearMemberError()
    addingMember.value = true

    try {
      const project = await addProjectMemberRequest(projectId, userId)
      upsertProject(project)
      currentProject.value = project

      return project
    } catch (error) {
      const normalized = normalizeApiError(error)
      memberError.value = normalized.fieldErrors.user_id?.[0] ?? normalized.message

      return null
    } finally {
      addingMember.value = false
    }
  }

  async function removeMember(projectId, userId) {
    clearMemberError()
    removingMemberId.value = userId

    try {
      await removeProjectMemberRequest(projectId, userId)

      // El backend quita al miembro y deja sus tareas "Sin responsable":
      // recargamos el proyecto para reflejar la lista y los contadores reales.
      const project = await fetchProjectRequest(projectId)
      upsertProject(project)
      currentProject.value = project

      return true
    } catch (error) {
      const normalized = normalizeApiError(error)
      memberError.value = normalized.fieldErrors.user_id?.[0] ?? normalized.message

      return false
    } finally {
      removingMemberId.value = null
    }
  }

  return {
    projects,
    currentProject,
    loading,
    loadingProject,
    saving,
    deleting,
    addingMember,
    removingMemberId,
    memberError,
    errorMessage,
    fieldErrors,
    clearErrors,
    clearMemberError,
    fetchProjects,
    fetchProject,
    createProject,
    updateProject,
    deleteProject,
    addMember,
    removeMember,
  }
})
