<script setup>
import BoardColumn from '../components/BoardColumn.vue'
import HealthCard from '../components/HealthCard.vue'
import TaskCard from '../components/TaskCard.vue'

const upcoming = [
  {
    title: 'Acceso a tu cuenta',
    description: 'Registro e inicio de sesión con cookies de Sanctum.',
  },
  {
    title: 'Proyectos y tareas',
    description: 'Crear, editar y archivar proyectos con sus tareas.',
  },
  {
    title: 'Tablero Kanban',
    description: 'Mover tareas entre Por hacer, En proceso y Listas.',
  },
]

const done = [
  'API con Laravel 13 y Sanctum',
  'MySQL configurado en el entorno',
  'Frontend Vue 3 con Vite, Router y Pinia',
  'Cliente axios con cookies y token CSRF',
]
</script>

<template>
  <div class="home">
    <section class="intro" aria-labelledby="page-title">
      <h1 id="page-title" class="intro__title">Un tablero para lo que estás construyendo.</h1>
      <p class="intro__lead">
        ProjectDeck organiza proyectos personales y de equipos pequeños en tres columnas:
        Por hacer, En proceso y Listas. Esta primera fase deja lista la base técnica y te
        muestra aquí mismo si el frontend ya habla con la API.
      </p>
    </section>

    <div class="board">
      <BoardColumn class="board__todo" title="Por hacer" tone="todo" :count="upcoming.length">
        <TaskCard
          v-for="task in upcoming"
          :key="task.title"
          :title="task.title"
          :description="task.description"
          variant="upcoming"
        />
      </BoardColumn>

      <BoardColumn class="board__progress" title="En proceso" tone="progress" :count="1">
        <HealthCard />
      </BoardColumn>

      <BoardColumn class="board__done" title="Listas" tone="done" :count="done.length">
        <TaskCard v-for="task in done" :key="task" :title="task" variant="done" />
      </BoardColumn>
    </div>
  </div>
</template>

<style scoped>
.home {
  display: flex;
  flex-direction: column;
  gap: clamp(28px, 4vw, 44px);
}

.intro {
  display: grid;
  grid-template-columns: minmax(0, 1.1fr) minmax(0, 0.9fr);
  gap: clamp(20px, 4vw, 56px);
  align-items: end;
}

.intro__title {
  max-width: 15ch;
  font-size: clamp(2.3rem, 4.9vw, 4rem);
  font-weight: 700;
  line-height: 1.02;
  letter-spacing: -0.04em;
  color: var(--ink);
}

.intro__lead {
  max-width: 46ch;
  font-size: clamp(1rem, 1.2vw, 1.075rem);
  line-height: 1.6;
  color: var(--ink-soft);
}

.board {
  display: grid;
  grid-template-columns: minmax(0, 0.92fr) minmax(0, 1.22fr) minmax(0, 0.92fr);
  gap: clamp(14px, 1.6vw, 20px);
  align-items: stretch;
}

@media (max-width: 1040px) {
  .intro {
    grid-template-columns: 1fr;
    align-items: start;
    gap: 16px;
  }

  .intro__title {
    max-width: 18ch;
  }

  .board {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  }

  /* En tablet y móvil la comprobación en vivo aparece primero. */
  .board__progress {
    order: -1;
    grid-column: 1 / -1;
  }
}

@media (max-width: 680px) {
  .intro__title {
    max-width: none;
  }

  .board {
    grid-template-columns: 1fr;
  }

  .board__progress {
    grid-column: auto;
  }
}
</style>
