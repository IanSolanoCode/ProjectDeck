<script setup>
import { RouterLink } from 'vue-router'
import BoardColumn from '../components/BoardColumn.vue'
import HealthCard from '../components/HealthCard.vue'
import TaskCard from '../components/TaskCard.vue'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()

const upcoming = [
  {
    title: 'Tablero Kanban',
    description: 'Arrastrar tareas entre columnas y revisar las del equipo.',
  },
  {
    title: 'Equipos',
    description: 'Agregar compañeros con tu código y asignarles tareas.',
  },
  {
    title: 'Acceso con Google',
    description: 'Entrar con tu cuenta de Google cuando lo necesites.',
  },
]

const done = [
  'Registro e inicio de sesión con cookies',
  'Proyectos y tareas con permisos',
  'Estados con aprobación directa del dueño',
  'Perfil con tu código de compañero',
]
</script>

<template>
  <div class="home">
    <section class="intro" aria-labelledby="page-title">
      <h1 id="page-title" class="intro__title">Un tablero para lo que estás construyendo.</h1>

      <div class="intro__aside">
        <p class="intro__lead">
          ProjectDeck organiza proyectos personales y de equipos pequeños en un tablero claro:
          qué falta, qué está en marcha y qué ya está listo. Crea tus proyectos, reparte tareas
          y comprueba de un vistazo cómo responde la API.
        </p>

        <div class="intro__actions">
          <template v-if="auth.isAuthenticated">
            <RouterLink :to="{ name: 'projects' }" class="button button--primary">
              Ir a mis proyectos
            </RouterLink>
          </template>
          <template v-else>
            <RouterLink :to="{ name: 'register' }" class="button button--primary">
              Crear cuenta
            </RouterLink>
            <RouterLink :to="{ name: 'login' }" class="button button--ghost">
              Iniciar sesión
            </RouterLink>
          </template>
        </div>
      </div>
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

.intro__aside {
  display: flex;
  flex-direction: column;
  gap: 18px;
  min-width: 0;
}

.intro__lead {
  max-width: 46ch;
  font-size: clamp(1rem, 1.2vw, 1.05rem);
  line-height: 1.6;
  color: var(--ink-soft);
}

.intro__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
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
