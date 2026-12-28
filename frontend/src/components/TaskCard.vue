<script setup>
defineProps({
  title: { type: String, required: true },
  description: { type: String, default: '' },
  /** upcoming | done */
  variant: { type: String, default: 'upcoming' },
})
</script>

<template>
  <article class="task" :class="`task--${variant}`">
    <span v-if="variant === 'done'" class="task__check" aria-hidden="true">
      <svg viewBox="0 0 16 16" fill="none">
        <path
          d="M3.2 8.4l3.1 3.1 6.5-7"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
        />
      </svg>
    </span>
    <span v-else class="task__marker" aria-hidden="true"></span>

    <div class="task__text">
      <h3 class="task__title">{{ title }}</h3>
      <p v-if="description" class="task__description">{{ description }}</p>
    </div>
  </article>
</template>

<style scoped>
.task {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 12px 13px;
  border-radius: 12px;
}

.task--upcoming {
  border: 1px dashed #b3c4d9;
  background: rgba(255, 255, 255, 0.32);
}

.task--done {
  border: 1px solid #d5e0ec;
  background: var(--card);
  box-shadow: 0 1px 2px rgba(19, 35, 60, 0.05);
}

.task__marker {
  flex-shrink: 0;
  width: 16px;
  height: 16px;
  margin-top: 2px;
  border: 1.5px dashed #8fa3bd;
  border-radius: 50%;
}

.task__check {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 19px;
  height: 19px;
  margin-top: 1px;
  border-radius: 50%;
  background: var(--done-soft);
  color: var(--done);
}

.task__check svg {
  width: 12px;
  height: 12px;
}

.task__title {
  font-size: 0.92rem;
  font-weight: 600;
  line-height: 1.35;
  letter-spacing: -0.01em;
  color: var(--ink);
}

.task--upcoming .task__title {
  font-weight: 550;
  color: var(--ink-soft);
}

.task__description {
  margin-top: 3px;
  font-size: 0.82rem;
  line-height: 1.48;
  color: var(--muted);
}
</style>
