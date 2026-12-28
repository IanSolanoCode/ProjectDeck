<script setup>
defineProps({
  title: { type: String, required: true },
  /** todo | progress | done */
  tone: { type: String, default: 'todo' },
  count: { type: Number, default: 0 },
})
</script>

<template>
  <section class="column" :class="`column--${tone}`" :aria-labelledby="`column-title-${tone}`">
    <header class="column__header">
      <h2 :id="`column-title-${tone}`" class="column__title">
        <span class="column__dot" aria-hidden="true"></span>
        {{ title }}
      </h2>
      <span class="column__count">
        {{ count }}
        <span class="sr-only">{{ count === 1 ? 'elemento' : 'elementos' }}</span>
      </span>
    </header>

    <div class="column__body">
      <slot />
    </div>
  </section>
</template>

<style scoped>
.column {
  --tone: var(--todo);
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
  padding: 16px;
  border: 1px solid var(--line);
  border-top: 3px solid var(--tone);
  border-radius: 22px;
  background: rgba(247, 250, 253, 0.86);
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.9);
}

.column--progress {
  --tone: var(--brand);
  background: rgba(240, 245, 253, 0.92);
}

.column--done {
  --tone: var(--done);
}

.column__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 4px 4px 2px;
}

.column__title {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 1rem;
  font-weight: 650;
  letter-spacing: -0.015em;
  color: var(--ink);
}

.column__dot {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  background: var(--tone);
  flex-shrink: 0;
}

.column__count {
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

.column__body {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 10px;
}
</style>
