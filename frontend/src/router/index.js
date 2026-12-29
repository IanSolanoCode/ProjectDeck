import { createRouter, createWebHistory } from 'vue-router'
import HomeView from '../views/HomeView.vue'
import LoginView from '../views/LoginView.vue'
import ProfileView from '../views/ProfileView.vue'
import ProjectDetailView from '../views/ProjectDetailView.vue'
import ProjectsView from '../views/ProjectsView.vue'
import RegisterView from '../views/RegisterView.vue'
import { useAuthStore } from '../stores/auth'

const routes = [
  {
    path: '/',
    name: 'home',
    component: HomeView,
    meta: { title: 'Inicio' },
  },
  {
    path: '/login',
    name: 'login',
    component: LoginView,
    meta: { title: 'Iniciar sesión', guestOnly: true },
  },
  {
    path: '/registro',
    name: 'register',
    component: RegisterView,
    meta: { title: 'Crear cuenta', guestOnly: true },
  },
  {
    path: '/perfil',
    name: 'perfil',
    component: ProfileView,
    meta: { title: 'Mi perfil', requiresAuth: true },
  },
  {
    path: '/proyectos',
    name: 'projects',
    component: ProjectsView,
    meta: { title: 'Tus proyectos', requiresAuth: true },
  },
  {
    path: '/proyectos/:id',
    name: 'project',
    component: ProjectDetailView,
    meta: { title: 'Proyecto', requiresAuth: true },
  },
  {
    path: '/:pathMatch(.*)*',
    redirect: { name: 'home' },
  },
]

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
  scrollBehavior: () => ({ top: 0 }),
})

/**
 * Guard global: antes de entrar a cualquier ruta se asegura de que la sesión
 * esté recuperada (bootstrap) y decide según los metadatos de la ruta.
 */
router.beforeEach(async (to) => {
  const auth = useAuthStore()

  if (!auth.initialized) {
    await auth.bootstrap()
  }

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  if (to.meta.guestOnly && auth.isAuthenticated) {
    return { name: 'projects' }
  }

  return true
})

router.afterEach((to) => {
  document.title = to.meta.title ? `${to.meta.title} | ProjectDeck` : 'ProjectDeck'
})

export default router
