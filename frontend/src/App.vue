<script setup>
import { RouterLink, RouterView } from 'vue-router'
import BrandMark from './components/BrandMark.vue'
import { useAuthStore } from './stores/auth'

const auth = useAuthStore()
</script>

<template>
  <div class="app-shell">
    <header class="topbar">
      <RouterLink to="/" class="brand" aria-label="ProjectDeck, ir al inicio">
        <BrandMark />
        <span class="brand__name">ProjectDeck</span>
      </RouterLink>

      <nav class="account-nav" aria-label="Cuenta">
        <template v-if="!auth.initialized">
          <span class="account-nav__skeleton" aria-hidden="true"></span>
          <span class="sr-only">Cargando sesión…</span>
        </template>

        <template v-else-if="auth.isAuthenticated">
          <RouterLink :to="{ name: 'projects' }" class="nav-link" active-class="is-active">
            Proyectos
          </RouterLink>
          <RouterLink :to="{ name: 'perfil' }" class="nav-link" active-class="is-active">
            Mi perfil
          </RouterLink>
        </template>

        <template v-else>
          <RouterLink :to="{ name: 'login' }" class="nav-link" active-class="is-active">
            Iniciar sesión
          </RouterLink>
          <RouterLink :to="{ name: 'register' }" class="nav-cta">Crear cuenta</RouterLink>
        </template>
      </nav>
    </header>

    <main class="page">
      <RouterView />
    </main>

    <footer class="footer">
      <span>ProjectDeck</span>
      <span>Laravel 13, Sanctum, Vue 3, Vite y MySQL 8</span>
    </footer>
  </div>
</template>

<style scoped>
.app-shell {
  display: flex;
  flex-direction: column;
  width: min(100%, 1280px);
  min-height: 100vh;
  margin: 0 auto;
  padding: 0 clamp(18px, 4vw, 40px);
}

.topbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px 16px;
  padding: 24px 0 20px;
}

.brand {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  border-radius: 10px;
  color: var(--ink);
  text-decoration: none;
}

.brand__name {
  font-size: 1.25rem;
  font-weight: 700;
  letter-spacing: -0.03em;
}

.account-nav {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 4px 8px;
}

.account-nav__skeleton {
  display: inline-block;
  width: 112px;
  height: 32px;
  border-radius: 999px;
  background: rgba(197, 211, 228, 0.6);
}

.nav-link {
  padding: 8px 12px;
  border-radius: 10px;
  color: var(--ink-soft);
  font-size: 0.9rem;
  font-weight: 600;
  text-decoration: none;
  transition:
    color 0.15s ease,
    background-color 0.15s ease;
}

.nav-link:hover {
  color: var(--ink);
  background: rgba(248, 250, 253, 0.85);
}

.nav-link.is-active {
  color: var(--ink);
  background: rgba(219, 229, 251, 0.75);
}

.nav-cta {
  display: inline-flex;
  align-items: center;
  padding: 9px 15px;
  border: 1px solid var(--ink);
  border-radius: 999px;
  background: var(--ink);
  color: #f6f9fd;
  font-size: 0.88rem;
  font-weight: 600;
  text-decoration: none;
  white-space: nowrap;
  transition:
    background-color 0.15s ease,
    transform 0.15s ease;
}

.nav-cta:hover {
  background: #1d3354;
}

.nav-cta:active {
  transform: translateY(1px);
}

.nav-cta:focus-visible {
  outline: 2px solid var(--brand);
  outline-offset: 3px;
}

.page {
  flex: 1;
  padding: clamp(20px, 3vw, 36px) 0 48px;
}

.footer {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 8px 16px;
  padding: 20px 0 28px;
  border-top: 1px solid rgba(19, 35, 60, 0.12);
  color: var(--muted);
  font-size: 0.84rem;
}

@media (max-width: 520px) {
  .topbar {
    padding-top: 18px;
  }

  .nav-link {
    padding: 7px 9px;
    font-size: 0.86rem;
  }

  .nav-cta {
    padding: 8px 13px;
    font-size: 0.84rem;
  }
}
</style>
