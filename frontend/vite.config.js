import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'

// https://vite.dev/config/
export default defineConfig({
  plugins: [vue()],
  server: {
    // Puerto fijo para que coincida con FRONTEND_URL y SANCTUM_STATEFUL_DOMAINS.
    port: 5173,
    strictPort: true,
  },
})
