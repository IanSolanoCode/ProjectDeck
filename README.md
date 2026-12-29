# ProjectDeck

Gestor de proyectos con tablero Kanban (**Por hacer**, **En proceso**, **En revisión**, **Aprobada**) para proyectos personales o de equipos pequeños.

**Estado actual:** estructura base, autenticación, gestión de proyectos y tareas, tablero Kanban con arrastrar y soltar y **compañeros y miembros de proyecto (Parte A de Equipos)**. El dueño gestiona sus proyectos y miembros; los miembros ya pueden ver los proyectos donde participan y su tablero en solo lectura. Queda pendiente la **Parte B de Equipos** (asignar tareas a miembros, que los miembros muevan sus propias tareas, aprobación/devolución con comentarios) y Google. El plan de fases está en [`docs/PLAN.md`](docs/PLAN.md) y el avance detallado en [`docs/PROGRESO.md`](docs/PROGRESO.md).

## Stack

| Parte | Tecnología |
|---|---|
| Backend | Laravel 13.49 (PHP 8.4), Sanctum 4.5, MySQL 8.0 |
| Frontend | Vue 3.5, Vite 8, Vue Router 4, Pinia 4, axios 1.x (JavaScript) |
| Arrastrar y soltar | `vue-draggable-plus` 0.6.1 (envoltorio Vue 3 de SortableJS 1.15) |
| Tipografías | Bricolage Grotesque y JetBrains Mono (instaladas localmente con Fontsource) |

## Estructura

```text
ProjectDeck/
├── AGENTS.md                    Guía general para agentes de IA
├── opencode.json                Instrucciones por carpeta para OpenCode
├── docs/
│   ├── PLAN.md                  Fases y reglas de negocio
│   └── PROGRESO.md              Hecho, pendiente y decisiones
├── backend/api/                 API Laravel (ver backend/api/AGENTS.md)
│   ├── app/Enums/               TaskStatus, TaskPriority
│   ├── app/Http/Controllers/Api/  Auth, Companion, FriendCode, Project, ProjectMember, Task
│   ├── app/Http/Requests/       Auth/, Store/Update Project y Task, MoveTaskRequest,
│   │                            StoreCompanionRequest, StoreProjectMemberRequest
│   ├── app/Http/Resources/      UserResource, CompanionResource (solo id y nombre),
│   │                            ProjectResource, TaskResource
│   ├── app/Models/              User, Project, Task
│   ├── app/Policies/            ProjectPolicy, TaskPolicy
│   ├── app/Services/            FriendCodeGenerator, TaskWorkflow, TaskBoard, TeamService
│   ├── app/Providers/AppServiceProvider.php   Limitadores de registro y compañeros
│   ├── bootstrap/app.php        statefulApi() y errores 401/403/404 en español
│   ├── config/cors.php          CORS con credenciales para el frontend
│   ├── config/sanctum.php
│   ├── lang/es/                 Mensajes de validación y autenticación
│   ├── routes/api.php           health, auth, companions, friend-code, projects, members, tasks y /move
│   ├── database/migrations/     users, companions, projects, project_user, tasks (con position), cache, jobs, tokens
│   └── tests/Feature/           Auth/, Projects/, Tasks/, Teams/ (Companion, FriendCode, ProjectMember, TeamAuthorization)
└── frontend/                    SPA Vue (ver frontend/AGENTS.md)
    ├── src/
    │   ├── components/          AuthLayout, FormField, ModalDialog, ConfirmDialog, StatePanel,
    │   │                        ProjectCard, ProjectFormModal, ProjectMembers, TaskFormModal,
    │   │                        KanbanBoard, KanbanLane, KanbanCard, ...
    │   ├── constants/           tasks.js (estados, prioridades y etiquetas)
    │   ├── views/               HomeView, LoginView, RegisterView, ProfileView,
    │   │                        ProjectsView, ProjectDetailView
    │   ├── stores/              auth.js, companions.js, projects.js, tasks.js, health.js
    │   ├── services/            api.js (axios + CSRF + 401), auth.js, companions.js, projects.js, tasks.js, health.js
    │   ├── router/              index.js (rutas y guards)
    │   ├── App.vue              Navegación según la sesión
    │   └── main.js
    ├── .env.example             VITE_API_URL=http://localhost:8000/api
    └── vite.config.js           Puerto fijo 5173
```

## Requisitos

- **PHP 8.3 o superior** (probado con 8.4.19) con las extensiones `pdo_mysql`, `mbstring`, `openssl`, `curl`, `fileinfo`, `xml`, `ctype`, `tokenizer` y `bcmath`.
- **Composer 2.x** (probado con 2.9.8).
- **MySQL 8.x** en ejecución (probado con 8.0.43).
- **Node.js 20.19+ o 22.12+** y npm (probado con Node 24.15.0 y npm 11.12.1).

## Puesta en marcha

### 1. Crear la base de datos

Con MySQL en marcha, crea la base una sola vez:

```sql
CREATE DATABASE projectdeck CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Desde la terminal (si `mysql` no está en el PATH, usa la ruta completa; en Windows suele estar en `C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe`):

```powershell
mysql -u root -p -e "CREATE DATABASE projectdeck CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

### 2. Backend (`backend/api`)

```powershell
cd backend/api
composer install
Copy-Item .env.example .env   # solo si .env no existe todavía
php artisan key:generate      # solo si .env no tiene APP_KEY
```

Edita `backend/api/.env` y escribe tu contraseña real en `DB_PASSWORD=`. Si tu usuario de MySQL no es `root`, ajusta también `DB_USERNAME`. **La contraseña no se versiona**: `.env` está ignorado por Git y `.env.example` la deja vacía.

```powershell
php artisan migrate
php artisan serve
```

- API: <http://localhost:8000>
- Health check: <http://localhost:8000/api/health>

### 3. Frontend (`frontend`)

En otra terminal:

```powershell
cd frontend
npm install
Copy-Item .env.example .env   # VITE_API_URL=http://localhost:8000/api
npm run dev
```

- App: <http://localhost:5173>

> **Importante:** usa `http://localhost` (no `127.0.0.1`) tanto en el navegador como en `VITE_API_URL`, para que el origen coincida con CORS y las cookies de sesión viajen entre puertos. Si cambias de puerto u origen, actualiza `FRONTEND_URL` y `SANCTUM_STATEFUL_DOMAINS` en el backend y `VITE_API_URL` en el frontend; después ejecuta `php artisan config:clear` y reinicia Vite.

## Rutas de la aplicación

| Ruta | Acceso | Qué hace |
|---|---|---|
| `/` | Pública | Portada con el estado de la API y accesos a login/registro o a los proyectos |
| `/registro` | Solo invitados | Crear cuenta; al terminar inicia sesión y lleva a `/proyectos` |
| `/login` | Solo invitados | Iniciar sesión; admite `?redirect=` interno y por defecto lleva a `/proyectos` |
| `/perfil` | Requiere sesión | Cuenta, código de compañero (copiar y regenerar), agregar/quitar compañeros por código y cerrar sesión |
| `/proyectos` | Requiere sesión | Proyectos propios y «Compartidos contigo»; crear, editar y eliminar solo los propios |
| `/proyectos/:id` | Requiere sesión | Tablero Kanban y panel de miembros. El dueño gestiona miembros y tareas; el miembro ve el tablero en solo lectura en esta parte |

Estados de carga, vacío y error están cubiertos en ambas vistas de proyectos. Si un invitado entra a una ruta protegida, el guard lo envía a `/login?redirect=...`. La sesión se mantiene al recargar: al arrancar, la app pregunta a `GET /api/user` quién es el usuario (una sola vez). Si la sesión caduca usando la app, el interceptor de `401` limpia el usuario y vuelve al login.

## API

### Autenticación y salud

| Método y ruta | Acceso | Respuesta |
|---|---|---|
| `GET /api/health` | Público | `200` si API y MySQL están bien; `503` con JSON de diagnóstico si MySQL falla |
| `GET /sanctum/csrf-cookie` | Público | `204`; entrega las cookies `XSRF-TOKEN` y `projectdeck-session` |
| `POST /api/register` | Público | `201` con el usuario; crea la cuenta, genera el código e inicia sesión |
| `POST /api/login` | Público | `200` con el usuario; `422` si las credenciales no coinciden |
| `POST /api/logout` | `auth:sanctum` | `204`; cierra la sesión y regenera el token CSRF |
| `GET /api/user` | `auth:sanctum` | `200` con el usuario actual; `401` en español si no hay sesión |

### Proyectos y tareas (solo el dueño)

| Método y ruta | Acción | Respuesta |
|---|---|---|
| `GET /api/projects` | Proyectos propios, con `tasks_count` y `approved_tasks_count` | `200` |
| `POST /api/projects` | Crear proyecto (`name`, `description`) | `201` |
| `GET /api/projects/{project}` | Detalle de un proyecto propio | `200` |
| `PUT/PATCH /api/projects/{project}` | Editar nombre y/o descripción | `200` |
| `DELETE /api/projects/{project}` | Borrar el proyecto y sus tareas en cascada | `204` |
| `GET /api/projects/{project}/tasks` | Tareas del proyecto agrupadas por carril y ordenadas por `position` | `200` |
| `POST /api/projects/{project}/tasks` | Crear tarea; el responsable se asigna al dueño y se coloca al final de su carril | `201` |
| `GET /api/projects/{project}/tasks/{task}` | Detalle de una tarea | `200` |
| `PUT/PATCH /api/projects/{project}/tasks/{task}` | Editar campos y/o estado (PATCH parcial permitido). Si cambia el estado, se coloca al final del carril destino | `200` |
| `PATCH /api/projects/{project}/tasks/{task}/move` | Arrastrar y soltar: cuerpo `{ "status": "...", "position": 0 }`; devuelve **todo el tablero normalizado** | `200` |
| `DELETE /api/projects/{project}/tasks/{task}` | Borrar la tarea y renumerar su carril | `204` |

- **Permisos:** el dueño y los miembros del proyecto pueden ver el proyecto, sus miembros y todas sus tareas. En esta parte (A de Equipos) **solo el dueño** puede crear, editar, mover o borrar proyectos y tareas y gestionar miembros; el miembro tiene acceso de solo lectura (la Parte B le permitirá mover sus propias tareas). Un invitado recibe `401`; otro usuario recibe `403` («No tienes permiso para realizar esta acción.»); una tarea que no pertenece al proyecto de la URL recibe `404` («Recurso no encontrado.»).
- **Proyecto** (`name` obligatorio, máx. 255; `description` opcional, máx. 2000). Respuesta:

```json
{
  "data": {
    "id": 1,
    "name": "Rediseño web",
    "description": "Nueva web del estudio.",
    "tasks_count": 2,
    "approved_tasks_count": 1,
    "created_at": "2026-12-28T20:00:00+00:00",
    "updated_at": "2026-12-28T20:30:00+00:00"
  }
}
```

- **Tarea** (`title` obligatorio, máx. 255; `description` opcional, máx. 5000; `priority` en `low|medium|high`, por defecto `medium`; `due_date` opcional con formato `AAAA-MM-DD`; `status` en `todo|in_progress|in_review|approved`, por defecto `todo`). Cada tarea tiene una `position` contigua (`0..n-1`) dentro de su carril. Respuesta:

```json
{
  "data": {
    "id": 7,
    "project_id": 1,
    "title": "Preparar wireframes",
    "description": "Pantallas principales del tablero.",
    "priority": "high",
    "due_date": "2026-12-30",
    "status": "in_progress",
    "position": 0,
    "assignee": { "id": 1, "name": "Ana Pérez" },
    "approved_at": null,
    "created_at": "2026-12-28T20:10:00+00:00",
    "updated_at": "2026-12-28T20:10:00+00:00"
  }
}
```

- **Responsable:** al crear una tarea se asigna siempre al dueño del proyecto; cualquier `assignee_id` enviado por el cliente se ignora. `tasks.assignee_id` es nullable con `nullOnDelete`: si se borra el usuario responsable, la tarea permanece en el proyecto con `"assignee": null` y la UI muestra **«Sin responsable»**.
- **Estados y aprobación del dueño:** etiquetas en la UI: `todo` → Por hacer, `in_progress` → En proceso, `in_review` → En revisión, `approved` → Aprobada. Si el dueño elige «En revisión» en una tarea suya, el servidor la guarda como **Aprobada** y marca `approved_at`; si sale de Aprobada, `approved_at` se limpia. En una tarea **sin responsable**, «En revisión» se conserva tal cual (no se aprueba sola); «Aprobada» sí se puede elegir directamente.
- **Borrado:** eliminar un proyecto borra sus tareas en cascada. La UI siempre pide confirmación antes de borrar un proyecto o una tarea.
- **Preparado para miembros:** la tabla `project_user` ya se usa para los miembros del proyecto y `tasks.assignee_id` (nullable) está listo para asignar tareas a miembros en la Parte B. `ProjectResource` incluye `role` (`owner` | `member`), `owner` (`{id, name}`), `members_count` y `members` (`[{id, name}]`).

### Compañeros y miembros (Parte A de Equipos)

| Método y ruta | Acceso | Qué hace |
|---|---|---|
| `GET /api/companions` | auth | Lista mis compañeros (`[{ "id", "name" }]`) |
| `POST /api/companions` | auth + `throttle:companions` | Body `{ "code": "PD-XXXX-XXXX" }`; agrega un compañero por su código y crea la relación mutua → `201` `{ "data": { "id", "name" } }` |
| `DELETE /api/companions/{companion}` | auth | Elimina la relación mutua y hace la limpieza de proyectos/tareas → `204` |
| `POST /api/friend-code/regenerate` | auth | Regenera mi `friend_code`; el anterior deja de funcionar → `200` con el usuario propio |
| `POST /api/projects/{project}/members` | dueño | Body `{ "user_id": 7 }` (debe ser un compañero); agrega al miembro → `201` con el proyecto y sus `members` |
| `DELETE /api/projects/{project}/members/{member}` | dueño, `->scoped()` | Quita al miembro del proyecto → `204` |

- **Privacidad:** las respuestas de compañeros y miembros (incluidos `owner` y `members` de un proyecto) solo devuelven **`id` y `nombre`**, nunca el correo. El correo propio solo se muestra en el perfil y en `/api/user`.
- **Relación mutua:** al agregar a alguien con su código se crean dos filas en `companions`, `(A, B)` y `(B, A)`; ambos se ven en su lista y no hace falta aprobación. El código se normaliza a mayúsculas y sin espacios. Errores `422` en español: formato inválido, código inexistente, código propio o «Ya son compañeros.».
- **Límite de intentos:** `POST /api/companions` admite **10 intentos por minuto por usuario autenticado** (también cuenta los fallidos). El intento 11 responde `429` con `Retry-After` y mensaje en español.
- **Regenerar código:** el código anterior deja de existir de inmediato; los compañeros actuales, proyectos y tareas no cambian.
- **Miembros del proyecto:** solo el dueño agrega o quita; solo puede agregar a **sus compañeros actuales** (no a sí mismo, no a un no-compañero ni a alguien que ya es miembro → `422`). Quitar a un miembro solo afecta a ese proyecto.
- **Limpieza al perder acceso:** al quitar un miembro de un proyecto, o al eliminar un compañero (limpieza **simétrica**: cada uno sale de los proyectos del otro donde era miembro), las tareas asignadas a quien sale quedan **«Sin responsable»** (`assignee_id = null`), conservando título, estado, posición y comentarios.
- **Lista de proyectos:** `GET /api/projects` devuelve los proyectos propios y aquellos donde participo como miembro (`role: "member"`), con `owner: { id, name }`.
- **Pendiente (Parte B):** asignar tareas a miembros, que los miembros muevan solo sus tareas, aprobación/devolución con comentarios obligatorios y restricciones de creación/edición/borrado para miembros (el backend ya bloquea estas últimas en la Parte A).

### Tablero Kanban (arrastrar y soltar)

- **Columnas:** **Por hacer** (`todo`), **En proceso** (`in_progress`) y **Terminadas**, que se divide en dos carriles: **En revisión** (`in_review`) y **Aprobada** (`approved`). El grupo Terminadas muestra el total y cada carril su contador.
- **Librería:** `vue-draggable-plus` 0.6.1, envoltorio Vue 3 de SortableJS 1.15. Se eligió porque SortableJS funciona con dedo en móvil (el DnD nativo HTML5 no), su `v-model` mantiene sincronizadas las cuatro listas locales al mover entre carriles y expone las opciones necesarias: asa de arrastre, animación y auto-scroll. Alternativas descartadas: DnD nativo y DnD propio con Pointer Events.
- **Arrastre:** cada tarjeta tiene un asa (`touch-action: none`); solo desde el asa se inicia el arrastre, así el resto de la tarjeta sigue haciendo scroll. En móvil las columnas se apilan y, al mantener el asa cerca del borde, la página se desplaza sola (auto-scroll). El **selector de estado** de cada tarjeta se conserva como alternativa sin arrastrar: mueve la tarea al final del carril destino (o la guarda como Aprobada si es del dueño y eliges En revisión).
- **Reglas de estado en el backend:** al soltar una tarea del dueño en «En revisión», `TaskWorkflow` la guarda como **Aprobada** (`approved_at`) y el tablero devuelto la muestra en el carril Aprobada. Una tarea **sin responsable** en «En revisión» se queda en «En revisión».
- **Guardado y error:** el movimiento se ve al instante (UI optimista) y se envía a `PATCH .../move` con el carril e índice finales. Si el backend responde correctamente, el store reemplaza sus tareas con el tablero normalizado de la respuesta. Si la petición falla, la tarjeta **vuelve primero a su sitio original**, se muestra el error y **después se vuelven a pedir las tareas al servidor** (`GET .../tasks`) para enseñar lo que realmente quedó guardado: un error de red no garantiza que el servidor no haya guardado. Mientras se guarda, se bloquean nuevos arrastres y se muestra «Guardando cambios…».
- **Orden en base de datos:** `tasks.position`, con posiciones contiguas `0..n-1` por `(proyecto, estado)`. Todas las escrituras que afectan al orden (crear, cambiar estado, mover, borrar) pasan por `TaskBoard`, que renumera dentro de una transacción con `lockForUpdate`.
- **Comentarios de aprobación y devolución:** no entran en esta fase; pasan a la fase de Equipos, cuando existan tareas de miembros.

### Registro e inicio de sesión

- **Registro** (`POST /api/register`): `name` (obligatorio, máx. 255), `email` (obligatorio, válido y único; se normaliza a minúsculas) y `password` + `password_confirmation` (obligatoria, mínimo 8 caracteres y confirmada). Crea el usuario, le asigna un `friend_code` único y deja la sesión iniciada.
- **Login** (`POST /api/login`): `email` y `password`. Credenciales incorrectas → `422` con el mensaje genérico «Estas credenciales no coinciden con nuestros registros.». Al acertar se regenera la sesión.
- **Logout** (`POST /api/logout`): cierra la sesión del guard `web`, la invalida y regenera el token CSRF.
- **Usuario actual** (`GET /api/user`): devuelve `id`, `name`, `email` y `friend_code`. Nunca devuelve la contraseña ni tokens.
- **Mensajes en español:** `APP_LOCALE=es` y archivos `lang/es/validation.php` y `lang/es/auth.php`; los errores `401`, `403` y `404` de la API también responden en español.
- **Validación:** siempre en el backend con Form Requests; el frontend muestra los mensajes devueltos por la API.

### Límite de intentos

- **Login:** 5 intentos fallidos por minuto por combinación correo + IP. El sexto intento (aunque la contraseña sea correcta) responde `429` con `Retry-After` y un mensaje en español. Un login correcto limpia el contador.
- **Registro:** 5 peticiones por minuto por IP (limitador nombrado `register`). La sexta responde `429` con `Retry-After` y un mensaje en español.

### Código de compañero

- Columna `friend_code` (12 caracteres, única) en `users`.
- Formato `PD-XXXX-XXXX` con alfabeto sin caracteres ambiguos (sin `0`, `O`, `1`, `I` ni `L`). Se genera en el servidor al registrarse.
- Se muestra en el perfil. Compartir el código para agregar compañeros y regenerarlo llegarán en la fase de Equipos.

### Autenticación SPA con cookies (sin tokens Bearer)

1. Antes de cada POST/PUT/PATCH/DELETE, el frontend llama a `ensureCsrfCookie()` (`GET /sanctum/csrf-cookie` en la raíz del backend, no bajo `/api`).
2. Axios envía las cookies (`withCredentials: true`) y la cabecera `X-XSRF-TOKEN` (`withXSRFToken: true`) en las peticiones a `api/*`.
3. Sanctum reconoce el origen `http://localhost:5173` como stateful y Laravel inicia la sesión.
4. El usuario solo se guarda en memoria (Pinia). No se usa `localStorage` ni `sessionStorage`; al recargar se recupera con `GET /api/user`.
5. Si la sesión caduca, la API responde `401` y la app vuelve al login; si el token CSRF caduca, `419` (el frontend pide recargar).

## Comandos útiles

Backend:

```powershell
php artisan route:list      # rutas registradas
php artisan migrate         # aplica migraciones pendientes a projectdeck
php artisan config:clear    # limpia caché de configuración tras editar .env
php artisan test            # tests PHPUnit (SQLite en memoria)
vendor/bin/pint             # formato de código PHP
```

Frontend:

```powershell
npm run dev       # servidor de desarrollo en http://localhost:5173
npm run build     # build de producción en dist/
npm run preview   # sirve el build
```

## Solución de problemas

- **La tarjeta muestra "Falta conectar MySQL" (HTTP 503):** la API funciona, pero no conecta con la base. Revisa `DB_PASSWORD` en `backend/api/.env`, que el servicio de MySQL esté activo y que la base `projectdeck` exista. Luego ejecuta `php artisan migrate` y pulsa **Comprobar de nuevo**.
- **"API sin respuesta":** el backend no está corriendo o `VITE_API_URL` apunta a una URL incorrecta. Arranca `php artisan serve` y revisa `frontend/.env`.
- **Error 429 al registrarse, iniciar sesión o agregar compañeros:** es el límite de intentos. Espera el tiempo que indica `Retry-After` (como máximo un minuto) antes de reintentar.
- **Error 419:** el token CSRF caducó; recarga la página e inténtalo de nuevo.
- **Error 403 o 404 en proyectos/tareas:** solo puedes ver y modificar tus propios proyectos; si abres un proyecto que no existe o ya se borró, la vista muestra el error con opciones para reintentar o volver.
- **Errores de CORS o cookies:** confirma que abres la app en `http://localhost:5173`, que la API está en `http://localhost:8000` y ejecuta `php artisan config:clear` después de tocar `.env`.
- **Puerto ocupado:** Vite usa el puerto `5173` con `strictPort: true`. Libera el puerto o cámbialo en `vite.config.js` junto con `FRONTEND_URL` y `SANCTUM_STATEFUL_DOMAINS`.
