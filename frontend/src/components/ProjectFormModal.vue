<script setup>
import { onMounted, reactive } from 'vue'
import FormField from './FormField.vue'
import ModalDialog from './ModalDialog.vue'
import { useProjectsStore } from '../stores/projects'

const props = defineProps({
  project: { type: Object, default: null },
})

const emit = defineEmits(['close'])

const projects = useProjectsStore()
const isEditing = Boolean(props.project)

const form = reactive({
  name: props.project?.name ?? '',
  description: props.project?.description ?? '',
})

onMounted(() => projects.clearErrors())

async function handleSubmit() {
  const payload = {
    name: form.name,
    description: form.description.trim() === '' ? null : form.description,
  }

  const saved = props.project
    ? await projects.updateProject(props.project.id, payload)
    : await projects.createProject(payload)

  if (saved) {
    emit('close')
  }
}
</script>

<template>
  <ModalDialog
    :title="isEditing ? 'Editar proyecto' : 'Nuevo proyecto'"
    :description="
      isEditing
        ? 'Cambia el nombre o la descripción de tu proyecto.'
        : 'Ponle nombre a tu proyecto; podrás añadir tareas justo después.'
    "
    @close="emit('close')"
  >
    <form id="project-form" class="form-stack" novalidate @submit.prevent="handleSubmit">
      <p v-if="projects.errorMessage" class="auth-alert" role="alert">
        {{ projects.errorMessage }}
      </p>

      <FormField
        id="project-name"
        v-model="form.name"
        label="Nombre"
        :maxlength="255"
        :error="projects.fieldErrors.name?.[0] ?? ''"
        required
        autofocus
      />

      <FormField
        id="project-description"
        v-model="form.description"
        as="textarea"
        label="Descripción (opcional)"
        :rows="4"
        :error="projects.fieldErrors.description?.[0] ?? ''"
      />
    </form>

    <template #footer>
      <button
        type="button"
        class="button button--ghost"
        :disabled="projects.saving"
        @click="emit('close')"
      >
        Cancelar
      </button>
      <button
        type="submit"
        form="project-form"
        class="button button--primary"
        :disabled="projects.saving"
      >
        {{ projects.saving ? 'Guardando…' : isEditing ? 'Guardar cambios' : 'Crear proyecto' }}
      </button>
    </template>
  </ModalDialog>
</template>
