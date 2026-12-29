<script setup>
import BrandMark from './BrandMark.vue'

defineProps({
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
  asideTitle: { type: String, required: true },
  asideText: { type: String, default: '' },
})

const taskStates = [
  { label: 'Por hacer', tone: 'todo' },
  { label: 'En proceso', tone: 'progress' },
  { label: 'En revisión', tone: 'review' },
  { label: 'Aprobada', tone: 'done' },
]
</script>

<template>
  <div class="auth-layout">
    <aside class="auth-aside">
      <div class="auth-aside__brand">
        <span class="auth-aside__mark">
          <BrandMark :size="26" />
        </span>
        <span class="auth-aside__name">ProjectDeck</span>
      </div>

      <div class="auth-aside__body">
        <p class="auth-aside__title">{{ asideTitle }}</p>
        <p class="auth-aside__text">{{ asideText }}</p>
      </div>

      <ol class="auth-aside__states" aria-label="Estados por los que pasa una tarea">
        <li
          v-for="(state, index) in taskStates"
          :key="state.label"
          class="auth-aside__state"
        >
          <span
            class="auth-aside__dot"
            :class="`auth-aside__dot--${state.tone}`"
            aria-hidden="true"
          ></span>
          <span class="auth-aside__state-label">{{ state.label }}</span>
          <span class="auth-aside__state-index" aria-hidden="true">
            {{ String(index + 1).padStart(2, '0') }}
          </span>
        </li>
      </ol>
    </aside>

    <section class="auth-main" aria-labelledby="auth-title">
      <header class="auth-main__header">
        <h1 id="auth-title" class="auth-main__title">{{ title }}</h1>
        <p v-if="subtitle" class="auth-main__subtitle">{{ subtitle }}</p>
      </header>

      <slot />

      <footer v-if="$slots.footer" class="auth-main__footer">
        <slot name="footer" />
      </footer>
    </section>
  </div>
</template>

<style scoped>
.auth-layout {
  display: grid;
  grid-template-columns: minmax(0, 0.92fr) minmax(0, 1.08fr);
  width: min(100%, 1040px);
  margin: 0 auto;
  overflow: hidden;
  border: 1px solid var(--line);
  border-radius: 26px;
  background: var(--card);
  box-shadow: 0 32px 64px -44px rgba(19, 35, 60, 0.55);
}

.auth-aside {
  display: flex;
  flex-direction: column;
  gap: 28px;
  padding: clamp(26px, 3.4vw, 42px);
  color: #e7eef8;
  background:
    radial-gradient(circle at 100% 0%, rgba(126, 162, 255, 0.32), transparent 52%),
    var(--ink);
}

.auth-aside__brand {
  display: flex;
  align-items: center;
  gap: 10px;
}

.auth-aside__mark {
  display: inline-flex;
  padding: 3px;
  border-radius: 12px;
  background: #f8fafd;
}

.auth-aside__name {
  font-size: 1.15rem;
  font-weight: 700;
  letter-spacing: -0.03em;
}

.auth-aside__body {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: clamp(8px, 4vh, 40px);
}

.auth-aside__title {
  max-width: 15ch;
  font-size: clamp(1.5rem, 2.4vw, 2.05rem);
  font-weight: 650;
  line-height: 1.12;
  letter-spacing: -0.03em;
  color: #f8fafd;
  text-wrap: balance;
}

.auth-aside__text {
  max-width: 32ch;
  font-size: 0.95rem;
  line-height: 1.6;
  color: #b9c7dc;
  text-wrap: pretty;
}

.auth-aside__states {
  display: flex;
  flex-direction: column;
  gap: 2px;
  margin: auto 0 0;
  padding: 16px 0 0;
  border-top: 1px solid rgba(231, 238, 248, 0.16);
  list-style: none;
}

.auth-aside__state {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 0;
  font-size: 0.9rem;
}

.auth-aside__dot {
  flex-shrink: 0;
  width: 9px;
  height: 9px;
  border-radius: 50%;
}

.auth-aside__dot--todo {
  background: #93a7c4;
}

.auth-aside__dot--progress {
  background: #7ea2ff;
}

.auth-aside__dot--review {
  background: #f3c266;
}

.auth-aside__dot--done {
  background: #5fd3a3;
}

.auth-aside__state-label {
  font-weight: 550;
  color: #e7eef8;
}

.auth-aside__state-index {
  margin-left: auto;
  font-family: var(--font-mono);
  font-size: 0.68rem;
  color: #8ea3c0;
}

.auth-main {
  display: flex;
  flex-direction: column;
  justify-content: center;
  gap: 22px;
  min-width: 0;
  padding: clamp(26px, 4vw, 48px);
  background: var(--card);
}

.auth-main__title {
  font-size: clamp(1.9rem, 3.2vw, 2.45rem);
  font-weight: 700;
  line-height: 1.05;
  letter-spacing: -0.035em;
  color: var(--ink);
}

.auth-main__subtitle {
  max-width: 42ch;
  margin-top: 10px;
  font-size: 0.97rem;
  line-height: 1.55;
  color: var(--muted);
}

.auth-main__footer {
  padding-top: 18px;
  border-top: 1px solid #e1e9f2;
  color: var(--muted);
  font-size: 0.88rem;
}

@media (max-width: 820px) {
  .auth-layout {
    grid-template-columns: 1fr;
    border-radius: 20px;
  }

  .auth-aside {
    gap: 14px;
    padding: 22px 22px 20px;
  }

  .auth-aside__body {
    gap: 6px;
    margin-top: 2px;
  }

  .auth-aside__title {
    max-width: none;
    font-size: 1.4rem;
  }

  .auth-aside__text {
    max-width: none;
    font-size: 0.9rem;
  }

  .auth-aside__states {
    display: none;
  }

  .auth-main {
    gap: 18px;
    padding: 24px 22px 26px;
  }
}
</style>
