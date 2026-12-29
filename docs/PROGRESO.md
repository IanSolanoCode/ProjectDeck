# Progreso de ProjectDeck

Última actualización: 2026-12-28

El alcance y las reglas de negocio están en `docs/PLAN.md`.

## Estado actual

- **Estructura base:** completada y verificada.
- **Documentación para agentes:** completada.
- **Fase 1 — Autenticación:** pendiente (siguiente tarea).

## Hecho

- **Backend base** (`backend/api/`): Laravel 13.49 + Sanctum 4.5 instalado con `php artisan install:api`; CORS con credenciales, dominios stateful de Sanctum, `GET /api/health` con diagnóstico de MySQL, `GET /sanctum/csrf-cookie` operativo.
- **Base de datos MySQL:** base `projectdeck` creada y migraciones iniciales ejecutadas (users, cache, jobs, personal_access_tokens).
- **Frontend base** (`frontend/`): Vue 3 + Vite con Router, Pinia y axios configurados; vista inicial tipo tablero que consulta `/api/health`; build de producción funcionando.
- **Documentación para agentes:** `AGENTS.md` raíz, `backend/api/AGENTS.md`, `frontend/AGENTS.md`, `opencode.json`, `docs/PLAN.md` y este archivo. Se eliminó `backend/api/CLAUDE.md` (stub de Laravel Boost).

## Pendiente

- **Fase 1 — Autenticación** (ver `docs/PLAN.md`): registro, login, logout, usuario actual, perfil con código de compañero, límite de intentos, mensajes en español, pruebas y vistas Vue.
- **Fase 2 — Proyectos y tareas.**
- **Fase 3 — Kanban.**
- **Fase 4 — Equipos** (agregar y eliminar compañeros por código, regenerar código).
- **Fase 5 — Google y despliegue.**
- **Tests de frontend:** no hay runner JS configurado; la verificación del frontend es build + navegador real. Las pruebas de contrato viven en el backend.

## Decisiones tomadas

- **Stack:** Laravel 13 + PHP 8.4 + MySQL 8 + Sanctum 4.5 en el backend; Vue 3 + Vite 8 + Vue Router 4 + Pinia 4 + axios (JavaScript, sin TypeScript) en el frontend.
- **Autenticación SPA con cookies:** Sanctum en modo stateful (`$middleware->statefulApi()`, dominios `localhost:5173` y `localhost:8000`), sin tokens Bearer; CSRF mediante `/sanctum/csrf-cookie`.
- **CORS:** origen tomado de `FRONTEND_URL` (`http://localhost:5173`) y `supports_credentials=true`.
- **Sesiones en archivo:** `SESSION_DRIVER=file` para que `/api/health` y `/sanctum/csrf-cookie` funcionen aunque MySQL no esté disponible; la tabla `sessions` existe por si se quiere volver a `database`.
- **Código de compañero:** columna `friend_code` única, formato `PD-XXXX-XXXX` con alfabeto sin caracteres ambiguos (sin `0/O/1/I/L`). Se genera al registrarse; regenerarlo y agregar/eliminar compañeros pertenece a la fase de Equipos.
- **Límite de intentos:** se aplicará en login y en registro (5 intentos por minuto por correo + IP) con respuesta `429` en español y cabecera `Retry-After`.
- **Respuestas de usuario:** API Resource estándar de Laravel con envoltura `{ "data": ... }`.
- **Idioma de la aplicación:** se configurará `APP_LOCALE=es` con archivos de idioma en `lang/es/` al implementar la autenticación.
- **Estilos:** tokens propios en `frontend/src/style.css`, fuentes locales Bricolage Grotesque y JetBrains Mono; sin framework CSS.
- **Laravel Boost:** no se instala; se retiró el stub que lo pedía.
- **Interfaz:** sin etiquetas de fase ni notas internas; el avance solo se documenta aquí.

## Verificación de la última tarea

- Conexión a MySQL con la contraseña del `.env`: correcta.
- `php artisan migrate`: 4 migraciones ejecutadas en `projectdeck`.
- `php artisan test`: 2 tests pasados (antes de la fase de autenticación).
- `npm run build`: correcto (fase anterior).
