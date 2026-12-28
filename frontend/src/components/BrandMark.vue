<script setup>
defineProps({
  size: { type: Number, default: 34 },
})
</script>

<template>
  <svg
    class="brand-mark"
    :width="size"
    :height="size"
    viewBox="0 0 36 36"
    fill="none"
    aria-hidden="true"
  >
    <rect width="36" height="36" rx="10" fill="#13233c" />
    <rect x="8" y="10" width="5" height="16" rx="2" fill="#f8fafd" />
    <rect x="15.5" y="10" width="5" height="11" rx="2" fill="#f8fafd" fill-opacity="0.72" />
    <rect x="23" y="10" width="5" height="7" rx="2" fill="#7ea2ff" />
    <circle cx="25.5" cy="22.5" r="1.6" fill="#7ea2ff" />
  </svg>
</template>

<style scoped>
.brand-mark {
  display: block;
  flex-shrink: 0;
}
</style>
