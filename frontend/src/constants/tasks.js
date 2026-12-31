export const TASK_STATUSES = [
  { value: 'todo', label: 'Por hacer' },
  { value: 'in_progress', label: 'En proceso' },
  { value: 'in_review', label: 'En revisión' },
  { value: 'approved', label: 'Aprobada' },
]

// Estados que un miembro puede elegir para sus propias tareas (nunca «Aprobada»).
export const MEMBER_TASK_STATUSES = TASK_STATUSES.filter((status) => status.value !== 'approved')

export const TASK_PRIORITIES = [
  { value: 'low', label: 'Baja' },
  { value: 'medium', label: 'Media' },
  { value: 'high', label: 'Alta' },
]

export function statusLabel(value) {
  return TASK_STATUSES.find((status) => status.value === value)?.label ?? value
}

export function priorityLabel(value) {
  return TASK_PRIORITIES.find((priority) => priority.value === value)?.label ?? value
}

/**
 * Convierte "AAAA-MM-DD" en una fecha legible en español, sin desfase de zona horaria.
 */
export function formatDueDate(value) {
  if (!value) {
    return 'Sin fecha límite'
  }

  const [year, month, day] = value.split('-').map(Number)
  const date = new Date(year, month - 1, day)

  return new Intl.DateTimeFormat('es', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  }).format(date)
}
