<script setup>
import { RouterLink, RouterView } from 'vue-router'
import BrandMark from './components/BrandMark.vue'
</script>

<template>
  <div class="app-shell">
    <header class="topbar">
      <RouterLink to="/" class="brand" aria-label="ProjectDeck, ir al inicio">
        <BrandMark />
        <span class="brand__name">ProjectDeck</span>
      </RouterLink>
      <span class="phase-pill">Fase 1: estructura base</span>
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
  align-items: center;
  justify-content: space-between;
  gap: 16px;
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

.phase-pill {
  padding: 7px 14px;
  border: 1px solid var(--line);
  border-radius: 999px;
  background: rgba(248, 250, 253, 0.78);
  color: var(--ink-soft);
  font-size: 0.82rem;
  font-weight: 500;
  white-space: nowrap;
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

  .phase-pill {
    font-size: 0.76rem;
    padding: 6px 11px;
  }
}
</style>
