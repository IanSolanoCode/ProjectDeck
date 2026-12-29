# Progreso de ProjectDeck

Última actualización: 2026-12-28

El alcance y las reglas de negocio están en `docs/PLAN.md`.

## Estado actual

- **Estructura base:** completada y verificada.
- **Documentación para agentes:** completada.
- **Fase 1 — Autenticación:** completada y verificada contra MySQL.
- **Fase 2 — Proyectos y tareas:** pendiente (siguiente fase; solo se inicia cuando el dueño lo pida).

## Hecho

- **Backend base** (`backend/api/`): Laravel 13.49 + Sanctum 4.5 instalado con `php artisan install:api`; CORS con credenciales, dominios stateful de Sanctum, `GET /api/health` con diagnóstico de MySQL y `GET /sanctum/csrf-cookie` operativo.
- **Base de datos MySQL:** base `projectdeck` creada; migraciones ejecutadas: `users` (con `friend_code` único), `cache`, `jobs`, `personal_access_tokens` y `sessions` (creada por la migración de users).
- **Autenticación (fase 1):**
  - `POST /api/register`, `POST /api/login`, `POST /api/logout` y `GET /api/user` con Sanctum SPA (cookies de sesión, sin tokens Bearer).
  - Código de compañero `friend_code` con formato `PD-XXXX-XXXX`, generado en el servidor al registrarse y visible en el perfil.
  - Validación en el backend con Form Requests y mensajes en español (`APP_LOCALE=es`, `lang/es/validation.php`, `lang/es/auth.php`); `401` también en español.
  - Límite de intentos: login 5 fallos/minuto por correo + IP (se limpia al acertar); registro 5 peticiones/minuto por IP. Ambos responden `429` con `Retry-After` y mensaje en español.
  - Tests PHPUnit: `RegistrationTest`, `LoginTest` y `SessionTest` (22 tests de autenticación; 24 en total con los de ejemplo), 209 aserciones. Formato con Laravel Pint.
- **Frontend:**
  - Vistas `LoginView`, `RegisterView` y `ProfileView` con componentes reutilizables `AuthLayout` y `FormField`; mismo lenguaje visual del tablero, responsive verificado a 390 px.
  - Store `auth` de Pinia (estilo setup), servicio `services/auth.js` y helpers de CSRF/errores en `services/api.js`.
  - Router con `/login` y `/registro` solo para invitados, `/perfil` protegida y guard global que recupera la sesión con `GET /api/user` antes de decidir. La sesión se mantiene al recargar sin usar `localStorage`.
  - Navegación en `App.vue` según la sesión; `HomeView` actualizada con el estado real del producto y sin etiquetas de fase.
- **Documentación:** `AGENTS.md` raíz, `backend/api/AGENTS.md`, `frontend/AGENTS.md`, `opencode.json`, `docs/PLAN.md`, `docs/PROGRESO.md` y `README.md` actualizado. Se eliminó `backend/api/CLAUDE.md` (stub de Laravel Boost).

## Pendiente

- **Fase 2 — Proyectos y tareas** (ver `docs/PLAN.md`): CRUD, dueño elige compañeros del proyecto y asigna tareas, miembros ven todo pero solo mueven lo suyo, estados y reglas de aprobación.
- **Fase 3 — Kanban:** tablero con las cuatro columnas y arrastrar y soltar respetando permisos y transiciones.
- **Fase 4 — Equipos:** agregar compañeros por código sin aprobación, relación mutua y eliminable, regenerar código de compañero.
- **Fase 5 — Google y despliegue.**
- **Tests de frontend:** no hay runner JS configurado; la verificación del frontend es build + navegador real. Las pruebas de contrato viven en el backend.
- **Copiar código en el perfil:** en el navegador automatizado de pruebas el portapapeles rechazó el permiso y se mostró el aviso alternativo; conviene confirmar el copiado en un navegador normal (requiere gesto y permiso del usuario).

## Decisiones tomadas

- **Stack:** Laravel 13 + PHP 8.4 + MySQL 8 + Sanctum 4.5 en el backend; Vue 3 + Vite 8 + Vue Router 4 + Pinia 4 + axios (JavaScript, sin TypeScript) en el frontend.
- **Autenticación SPA con cookies:** Sanctum en modo stateful (`$middleware->statefulApi()`, dominios `localhost:5173` y `localhost:8000`), sin tokens Bearer; CSRF mediante `/sanctum/csrf-cookie` antes de cada POST.
- **Sesiones en archivo:** `SESSION_DRIVER=file` para que `/api/health` y `/sanctum/csrf-cookie` funcionen aunque MySQL no esté disponible; la tabla `sessions` existe por si se quiere volver a `database`.
- **Contrato de autenticación:** registro `201`, login `200`, logout `204`, usuario actual `200`, validación y credenciales incorrectas `422`, invitado `401`, límite `429`. Recursos con envoltura `{ "data": ... }`; el JSON usa `snake_case`.
- **Código de compañero:** `friend_code` único de 12 caracteres, formato `PD-XXXX-XXXX` con alfabeto sin `0/O/1/I/L`; se genera al registrarse. Regenerarlo y agregar/eliminar compañeros pertenece a la fase de Equipos.
- **Límite de intentos:** login 5 fallos/minuto por correo + IP (contador se limpia al acertar); registro 5 peticiones/minuto por IP (limitador nombrado `register`, cuenta todas las peticiones).
- **Idioma:** `APP_LOCALE=es` con `lang/es/`; documentación, UI y mensajes en español, identificadores en inglés.
- **Estado en el cliente:** el usuario vive solo en memoria (Pinia); no se guarda nada en `localStorage`/`sessionStorage`; la sesión se reconstruye con `GET /api/user`.
- **Estilos:** tokens propios en `frontend/src/style.css`, fuentes locales Bricolage Grotesque y JetBrains Mono; sin framework CSS.
- **Interfaz:** sin etiquetas de fase ni notas internas; el avance solo se documenta aquí.
- **Laravel Boost:** no se instala; se retiró el stub que lo pedía.

## Verificación de la última tarea

- `php artisan migrate` contra MySQL: correcto (migración `add_friend_code_to_users_table` aplicada).
- `php artisan test`: 24 tests pasados, 209 aserciones.
- `vendor/bin/pint --test`: correcto.
- `npm run build`: correcto.
- **Navegador real contra MySQL** (`http://localhost:5173` + `http://localhost:8000`):
  - Invitado en `/perfil` → redirige a `/login?redirect=/perfil`.
  - Registro vacío → `422` con errores en español bajo cada campo (`aria-invalid` y `aria-describedby` correctos); registro válido → `201`, redirige a `/perfil` y muestra nombre, correo y código.
  - Recargar `/perfil` mantiene la sesión (`GET /api/user` → `200`), sin datos en `localStorage`/`sessionStorage`.
  - Con sesión, `/login` redirige a `/perfil`; cerrar sesión (`POST /api/logout` → `204`) lleva a `/` y vuelve a mostrar los accesos de invitado.
  - Login con contraseña incorrecta → `422` con mensaje junto al campo; con la correcta → `200` y vuelve a `/perfil`.
  - Límites en la app real con cookies y CSRF: login `422` ×5 → `429` con `Retry-After`; registro `422` ×5 → `429` con `Retry-After`.
  - `GET /api/health` → `200` con `"connected": true`; home sin etiquetas de fase.
  - Sin desbordamiento horizontal a 390 px en registro y perfil; navegación y tarjetas revisadas en escritorio y móvil.
  - El usuario de prueba creado durante la verificación se eliminó de MySQL al terminar.
