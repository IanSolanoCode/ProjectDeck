# ProjectDeck

Gestor de proyectos con tablero Kanban (**Por hacer**, **En proceso**, **En revisión**, **Aprobada**) para proyectos personales o de equipos pequeños.

**Estado actual:** estructura base, autenticación con correo/contraseña, **acceso con Google** (Laravel Socialite + Sanctum SPA), gestión de proyectos y tareas, tablero Kanban con arrastrar y soltar y **equipos completos**: compañeros, miembros de proyecto, asignación de responsables, permisos de miembro y aprobación/devolución con comentarios. El dueño gestiona sus proyectos, miembros y tareas; los miembros ven los proyectos donde participan, mueven solo sus propias tareas (nunca a Aprobada) y reciben los comentarios cuando el dueño devuelve una tarea. Queda pendiente la preparación para producción y el despliegue (Fase 5). El plan de fases está en [`docs/PLAN.md`](docs/PLAN.md) y el avance detallado en [`docs/PROGRESO.md`](docs/PROGRESO.md).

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
│   ├── app/Exceptions/          GoogleAuthException
│   ├── app/Http/Controllers/Api/  Auth, Companion, FriendCode, Project, ProjectMember, Task
│   ├── app/Http/Controllers/Auth/ GoogleAuthController (redirección y callback de Google)
│   ├── app/Http/Requests/       Auth/, Store/Update Project y Task, MoveTaskRequest,
│   │                            StoreCompanionRequest, StoreProjectMemberRequest
│   ├── app/Http/Resources/      UserResource, CompanionResource (solo id y nombre),
│   │                            ProjectResource, TaskResource, TaskCommentResource (autor id y nombre)
│   ├── app/Models/              User, Project, Task, TaskComment
│   ├── app/Policies/            ProjectPolicy, TaskPolicy
│   ├── app/Services/            FriendCodeGenerator, TaskWorkflow, TaskBoard, TeamService,
│   │                            GoogleAccountService, GoogleProfile
│   ├── app/Providers/AppServiceProvider.php   Limitadores de registro y compañeros
│   ├── bootstrap/app.php        statefulApi() y errores 401/403/404 en español
│   ├── config/cors.php          CORS con credenciales para el frontend
│   ├── config/services.php      Credenciales de Google (client_id, client_secret, redirect)
│   ├── config/sanctum.php
│   ├── lang/es/                 Mensajes de validación y autenticación
│   ├── routes/api.php           health, auth, companions, friend-code, projects, members, tasks y /move
│   ├── routes/web.php           /auth/google y /auth/google/callback (sesión web para OAuth)
│   ├── database/migrations/     users (con google_id y password nullable), companions, projects, project_user, tasks, task_comments, cache, jobs, tokens
│   └── tests/Feature/           Auth/ (incluye GoogleAuthTest), Projects/, Tasks/ (incluye Assignment, MemberPermissions, Approval), Teams/
└── frontend/                    SPA Vue (ver frontend/AGENTS.md)
    ├── src/
    │   ├── components/          AuthLayout, FormField, GoogleAuthButton, ModalDialog, ConfirmDialog,
    │   │                        StatePanel, ProjectCard, ProjectFormModal, ProjectMembers, TaskFormModal,
    │   │                        KanbanBoard, KanbanLane, KanbanCard, ReturnTaskDialog, ...
    │   ├── constants/           tasks.js (estados, estados disponibles para miembros, prioridades y etiquetas)
    │   ├── views/               HomeView, LoginView, RegisterView, ProfileView,
    │   │                        ProjectsView, ProjectDetailView
    │   ├── stores/              auth.js, companions.js, projects.js, tasks.js, health.js
    │   ├── services/            api.js (axios + CSRF + 401), auth.js (incluye URL de Google), companions.js, projects.js, tasks.js, health.js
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

Si vas a usar el inicio de sesión con Google, añade también las credenciales de Google Cloud a `backend/api/.env` (ver [Acceso con Google](#acceso-con-google-socialite--sanctum-spa)) y ejecuta `php artisan config:clear`.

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
| `/registro` | Solo invitados | Crear cuenta con correo/contraseña o con «Continuar con Google»; al terminar inicia sesión y lleva a `/proyectos` |
| `/login` | Solo invitados | Iniciar sesión con correo/contraseña o con «Continuar con Google»; admite `?redirect=` interno y muestra avisos de Google (`?google_error=`) |
| `/perfil` | Requiere sesión | Cuenta, código de compañero (copiar y regenerar), agregar/quitar compañeros por código y cerrar sesión |
| `/proyectos` | Requiere sesión | Proyectos propios y «Compartidos contigo»; crear, editar y eliminar solo los propios |
| `/proyectos/:id` | Requiere sesión | Tablero Kanban y panel de miembros. El dueño gestiona miembros y tareas, aprueba o devuelve tareas de miembros con comentario; el miembro ve todo el tablero, mueve solo sus tareas y no puede crearlas, editarlas, borrarlas ni aprobarlas |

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

### Acceso con Google (Socialite + Sanctum SPA)

| Método y ruta | Acceso | Qué hace |
|---|---|---|
| `GET /auth/google` | Público (web) | Guarda en sesión el destino interno (`?redirect=/...`, por defecto `/proyectos`) y redirige a Google con scopes `openid profile email`, `prompt=select_account` y `state` OAuth |
| `GET /auth/google/callback` | Público (web) | Valida el perfil de Google, inicia sesión con el guard `web` (la misma sesión que reconoce Sanctum SPA) y redirige a `FRONTEND_URL` + destino; en errores redirige a `${FRONTEND_URL}/login?google_error=...` |

- **Rutas web, no `/api`:** el callback llega desde Google como navegación GET de página completa sin cabeceras `Origin`/`Referer` de la SPA; el middleware `web` mantiene la sesión y el `state` de OAuth. La cookie de sesión de `localhost` se comparte entre puertos, así que la SPA recupera la sesión con `GET /api/user`. No se usan tokens Bearer.
- **Variables en `backend/api/.env`** (no versionar `.env`; `.env.example` las incluye vacías):
  ```env
  GOOGLE_CLIENT_ID=...
  GOOGLE_CLIENT_SECRET=...
  GOOGLE_REDIRECT_URI=http://localhost:8000/auth/google/callback
  ```
  Tras cambiar `.env`, ejecuta `php artisan config:clear`. Si faltan, el login redirige con `google_error=unavailable`.
- **Credenciales en Google Cloud:**
  1. Crea o elige un proyecto en <https://console.cloud.google.com/>.
  2. Configura la pantalla de consentimiento (**Google Auth Platform / OAuth consent screen**): tipo **External** (o **Internal** en Workspace), nombre de la app, correos de contacto y scopes `openid`, `email` y `profile`. En estado **Testing**, añade tu cuenta en **Test users**.
  3. Crea **APIs & Services → Credentials → Create credentials → OAuth client ID**, tipo **Web application**.
  4. En **Authorized JavaScript origins** añade `http://localhost:5173` y en **Authorized redirect URIs** añade exactamente `http://localhost:8000/auth/google/callback` (sin barra final).
  5. Copia el **Client ID** y el **Client secret** a `backend/api/.env` y ejecuta `php artisan config:clear`.
- **Flujo:** el botón «Continuar con Google» de login y registro es un enlace de página completa a `${BACKEND_URL}/auth/google?redirect=...`. Google pide elegir cuenta (`prompt=select_account`). El callback valida que el correo de Google exista y esté verificado (`email_verified`), busca al usuario por `google_id` y, si no existe, decide por correo.
- **Usuario nuevo con Google:** se crea con `name`, `email` normalizado, `google_id`, `email_verified_at`, `password = null` y su **código de compañero** (`friend_code` `PD-XXXX-XXXX`, generado con `FriendCodeGenerator`). Se inicia sesión y vuelve al destino interno.
- **Usuario que ya entró con Google:** se busca por `google_id`; inicia sesión sin duplicar, conserva su `friend_code` y su correo, y actualiza el nombre si cambió en Google.
- **Correo ya registrado con contraseña (opción A, sin vincular):** no se guarda `google_id` ni se inicia sesión; se redirige al login con `google_error=email_exists` y el mensaje «Ya existe una cuenta con este correo. Inicia sesión con tu contraseña.». **No hay vinculación automática por coincidencia de correo** porque el registro con contraseña no verifica el correo y alguien podría haber registrado antes el correo de otra persona. Si la cuenta ya está vinculada a otro `google_id`, se bloquea con `account_conflict`. La vinculación desde el perfil (usuario autenticado con contraseña que pulsa «Vincular con Google») queda anotada como mejora futura en `docs/PLAN.md`.
- **Privacidad y seguridad:** `google_id`, `password` y tokens nunca se exponen en `UserResource`; no se guardan tokens de Google; el destino de vuelta solo acepta rutas internas (`/...`, nunca `//host` ni URLs absolutas); los errores técnicos van al log y al usuario solo le llega un código en español.
- **Códigos de `?google_error=` en el login:** `email_exists`, `account_conflict`, `email_unverified`, `cancelled`, `unavailable`, `failed` (cualquier otro muestra el mensaje genérico de fallo).
- **Cuentas solo de Google:** no tienen contraseña; intentar entrar con correo/contraseña responde el `422` genérico de credenciales. El registro con correo/contraseña sigue igual y no permite duplicar correos.
- **Pruebas sin llamar a Google:** `tests/Feature/Auth/GoogleAuthTest.php` usa `Socialite::fake()` para el callback y construye la URL de autorización sin red (comprueba `client_id`, `redirect_uri`, `scope`, `state`, `prompt=select_account`, bloqueo de correos existentes, correo no verificado, cancelación, estado inválido, fallos y credenciales ausentes). La verificación real con una cuenta de Google queda pendiente de que el dueño ponga sus credenciales y complete el consentimiento.

### Proyectos y tareas

| Método y ruta | Acción | Respuesta |
|---|---|---|
| `GET /api/projects` | Proyectos propios y compartidos donde participo, con `role`, `owner`, `members_count`, `tasks_count` y `approved_tasks_count` | `200` |
| `POST /api/projects` | Crear proyecto (`name`, `description`); solo el dueño | `201` |
| `GET /api/projects/{project}` | Detalle de un proyecto propio o compartido (con `owner` y `members`) | `200` |
| `PUT/PATCH /api/projects/{project}` | Editar nombre y/o descripción; solo el dueño | `200` |
| `DELETE /api/projects/{project}` | Borrar el proyecto y sus tareas en cascada; solo el dueño | `204` |
| `GET /api/projects/{project}/tasks` | Tareas del proyecto agrupadas por carril, ordenadas por `position`, con `comments` | `200` |
| `POST /api/projects/{project}/tasks` | Crear tarea (solo dueño); `assignee_id` opcional (dueño o miembro actual; por defecto dueño); se coloca al final de su carril | `201` |
| `GET /api/projects/{project}/tasks/{task}` | Detalle de una tarea (dueño o miembro) | `200` |
| `PUT/PATCH /api/projects/{project}/tasks/{task}` | Editar campos, responsable y/o estado (solo dueño; PATCH parcial). Acepta `comment` para devolver; si cambia el estado, se coloca al final del carril destino | `200` |
| `PATCH /api/projects/{project}/tasks/{task}/move` | Mover en el tablero: `{ "status": "...", "position"?: 0, "comment"?: "..." }`; `position` es opcional (sin ella, al final del carril). Devuelve **todo el tablero normalizado** | `200` |
| `DELETE /api/projects/{project}/tasks/{task}` | Borrar la tarea y renumerar su carril; solo dueño | `204` |

- **Permisos:** el dueño y los miembros del proyecto pueden ver el proyecto, sus miembros, todas sus tareas y sus comentarios. Solo el dueño crea, edita, borra o reasigna proyectos y tareas, gestiona miembros, aprueba tareas y las devuelve con comentario. Un miembro solo puede mover sus propias tareas mediante `/move` y nunca puede moverlas a `approved` ni mover una ya aprobada. Un invitado recibe `401`; otro usuario recibe `403` («No tienes permiso para realizar esta acción.»); una tarea que no pertenece al proyecto de la URL recibe `404` («Recurso no encontrado.»).
- **Proyecto** (`name` obligatorio, máx. 255; `description` opcional, máx. 2000). Respuesta:

```json
{
  "data": {
    "id": 1,
    "name": "Rediseño web",
    "description": "Nueva web del estudio.",
    "tasks_count": 2,
    "approved_tasks_count": 1,
    "role": "owner",
    "owner": { "id": 1, "name": "Ana Pérez" },
    "members_count": 1,
    "members": [{ "id": 2, "name": "Luis Gómez" }],
    "created_at": "2026-12-28T20:00:00+00:00",
    "updated_at": "2026-12-28T20:30:00+00:00"
  }
}
```

- **Tarea** (`title` obligatorio, máx. 255; `description` opcional, máx. 5000; `priority` en `low|medium|high`, por defecto `medium`; `due_date` opcional con formato `AAAA-MM-DD`; `status` en `todo|in_progress|in_review|approved`, por defecto `todo`; `assignee_id` opcional al crear y reasignable al editar). Cada tarea tiene una `position` contigua (`0..n-1`) dentro de su carril. Respuesta:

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
    "assignee": { "id": 2, "name": "Luis Gómez" },
    "comments": [
      {
        "id": 1,
        "body": "Faltan las pruebas del login.",
        "author": { "id": 1, "name": "Ana Pérez" },
        "created_at": "2026-12-30T20:10:00+00:00"
      }
    ],
    "approved_at": null,
    "created_at": "2026-12-28T20:10:00+00:00",
    "updated_at": "2026-12-28T20:10:00+00:00"
  }
}
```

- **Responsable:** el dueño puede asignar una tarea a sí mismo o a un miembro actual del proyecto. `assignee_id` es opcional al crear (si se omite o es `null`, se asigna al dueño) y no admite `null` al editar («El responsable es obligatorio.»). Un usuario que no sea el dueño ni miembro actual recibe `422` («El responsable debe ser el dueño o un miembro del proyecto.»). `assignee` solo expone `id` y `name`, nunca el correo. `tasks.assignee_id` es nullable con `nullOnDelete`: si se quita al miembro o se borra el usuario, la tarea permanece con `"assignee": null` y la UI muestra **«Sin responsable»**.
- **Estados y aprobación:** etiquetas en la UI: `todo` → Por hacer, `in_progress` → En proceso, `in_review` → En revisión, `approved` → Aprobada. En una tarea del dueño, «En revisión» se guarda como **Aprobada** y marca `approved_at`; en una tarea sin responsable, «En revisión» se conserva. Al salir de Aprobada, `approved_at` se limpia. Las reglas de tareas de miembros (aprobación y devolución con comentario obligatorio) están detalladas más abajo.
- **Borrado:** eliminar un proyecto borra sus tareas y sus comentarios en cascada. La UI siempre pide confirmación antes de borrar un proyecto o una tarea.
- **Preparado para miembros:** `ProjectResource` incluye `role` (`owner` | `member`), `owner`, `members_count` y `members`. La tabla `task_comments` guarda el historial de devoluciones.

### Compañeros y miembros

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

### Asignación, permisos y aprobación de tareas de miembros

- **Asignación:** solo el dueño asigna o reasigna tareas (`POST/PUT/PATCH .../tasks`); el miembro no puede crear, editar ni borrar tareas aunque sean suyas (`403`). El selector de responsable del formulario ofrece al dueño y a los miembros actuales (solo nombres).
- **Movimiento del miembro responsable:** `PATCH .../move` solo lo autoriza `TaskPolicy::move` si es el dueño o si el miembro tiene la tarea asignada. El miembro puede mover sus tareas entre `todo`, `in_progress` e `in_review`, reordenar dentro de un carril y retomarlas desde `in_review`; nunca hacia `approved` (`422` «Solo el dueño puede aprobar una tarea.») ni una tarea ya aprobada (`422` «Una tarea aprobada ya no se puede mover.»). El selector de estado del miembro no muestra «Aprobada» y usa `/move` sin `position` (se añade al final del carril).
- **Transiciones del dueño en tareas de miembros:** puede moverlas libremente entre estados (aprobarlas directamente, reabrirlas, etc.). Cuando una tarea de miembro está en `in_review`, el dueño solo puede:
  - **Aprobarla** (`approved`, marca `approved_at`; no guarda comentario).
  - **Devolverla a En proceso** (`in_progress`) con un **comentario obligatorio** (máx. 1000 caracteres; vacío o solo espacios → `422` en `comment` «El comentario es obligatorio para devolver la tarea a En proceso.»). El comentario se guarda en `task_comments` dentro de la misma transacción del movimiento.
  - Reordenarla dentro de `in_review` (no es devolución; no guarda comentario).
  - Pasarla a `todo` no está permitido (`422` «Una tarea en revisión solo se puede aprobar o devolver a En proceso.»).
- **Comentarios:** `task_comments` guarda `task_id`, `user_id` (autor, el dueño), `body` y marcas de tiempo. Cada tarea incluye `comments` del más antiguo al más reciente con `id`, `body`, `author { id, name }` y `created_at`; el autor solo expone `id` y `name` (nunca el correo). Un `comment` enviado en cualquier otra transición se ignora y no se guarda. Al quitar al miembro o eliminar al compañero, sus tareas pasan a «Sin responsable» conservando sus comentarios.
- **UI:** el dueño ve los botones **Aprobar** y **Devolver…** en tareas de miembros en revisión; al devolver desde el botón, el selector, el arrastre o el formulario de edición se pide el comentario obligatorio (diálogo `ReturnTaskDialog` o campo dinámico en el modal). Cancelar un arrastre o una devolución restaura la tarjeta y no envía peticiones; si la petición falla, se restaura la tarjeta, se recargan las tareas del servidor y se muestra el error. Las tarjetas muestran el último comentario de devolución con su autor.

### Tablero Kanban (arrastrar y soltar)

- **Columnas:** **Por hacer** (`todo`), **En proceso** (`in_progress`) y **Terminadas**, que se divide en dos carriles: **En revisión** (`in_review`) y **Aprobada** (`approved`). El grupo Terminadas muestra el total y cada carril su contador.
- **Librería:** `vue-draggable-plus` 0.6.1, envoltorio Vue 3 de SortableJS 1.15. Se eligió porque SortableJS funciona con dedo en móvil (el DnD nativo HTML5 no), su `v-model` mantiene sincronizadas las cuatro listas locales al mover entre carriles y expone las opciones necesarias: asa de arrastre, animación y auto-scroll. Alternativas descartadas: DnD nativo y DnD propio con Pointer Events.
- **Arrastre:** cada tarjeta tiene un asa (`touch-action: none`); solo desde el asa se inicia el arrastre, así el resto de la tarjeta sigue haciendo scroll. En móvil las columnas se apilan y, al mantener el asa cerca del borde, la página se desplaza sola (auto-scroll). El **selector de estado** de cada tarjeta se conserva como alternativa sin arrastrar: mueve la tarea al final del carril destino (o la guarda como Aprobada si es del dueño y eliges En revisión).
- **Reglas de estado en el backend:** todas viven en `TaskWorkflow`. Al soltar una tarea del dueño en «En revisión», se guarda como **Aprobada** (`approved_at`) y el tablero devuelto la muestra en el carril Aprobada. Una tarea **sin responsable** en «En revisión» se queda en «En revisión». Un miembro solo mueve sus propias tareas, nunca a Aprobada ni desde Aprobada. El dueño puede aprobar una tarea de miembro en revisión o devolverla a En proceso con comentario obligatorio; desde En revisión no se puede pasar a Por hacer.
- **Guardado y error:** el movimiento se ve al instante (UI optimista) y se envía a `PATCH .../move` con el carril e índice finales (o sin índice si se usa el selector). Si el backend responde correctamente, el store reemplaza sus tareas con el tablero normalizado de la respuesta. Si la petición falla, la tarjeta **vuelve primero a su sitio original**, se muestra el error y **después se vuelven a pedir las tareas al servidor** (`GET .../tasks`) para enseñar lo que realmente quedó guardado: un error de red no garantiza que el servidor no haya guardado. Mientras se guarda, se bloquean nuevos arrastres y se muestra «Guardando cambios…». Si el dueño arrastra o selecciona En proceso una tarea de miembro en revisión, primero se abre el diálogo de comentario; hasta confirmar no se envía nada.
- **Orden en base de datos:** `tasks.position`, con posiciones contiguas `0..n-1` por `(proyecto, estado)`. Todas las escrituras que afectan al orden (crear, cambiar estado, mover, borrar) pasan por `TaskBoard`, que renumera dentro de una transacción con `lockForUpdate`.
- **Comentarios de devolución:** se guardan en `task_comments` solo cuando el dueño devuelve a En proceso una tarea de miembro desde En revisión. La tarjeta muestra el comentario más reciente con su autor; el miembro ve el historial completo en la API y el último en el tablero.

### Registro e inicio de sesión

- **Registro** (`POST /api/register`): `name` (obligatorio, máx. 255), `email` (obligatorio, válido y único; se normaliza a minúsculas) y `password` + `password_confirmation` (obligatoria, mínimo 8 caracteres y confirmada). Crea el usuario, le asigna un `friend_code` único y deja la sesión iniciada. También se puede crear cuenta desde «Continuar con Google».
- **Login** (`POST /api/login`): `email` y `password`. Credenciales incorrectas (o una cuenta solo de Google sin contraseña) → `422` con el mensaje genérico «Estas credenciales no coinciden con nuestros registros.». Al acertar se regenera la sesión. También existe el acceso con Google (`GET /auth/google`).
- **Logout** (`POST /api/logout`): cierra la sesión del guard `web`, la invalida y regenera el token CSRF.
- **Usuario actual** (`GET /api/user`): devuelve `id`, `name`, `email` y `friend_code`. Nunca devuelve la contraseña, `google_id` ni tokens.
- **Mensajes en español:** `APP_LOCALE=es` y archivos `lang/es/validation.php` y `lang/es/auth.php`; los errores `401`, `403` y `404` de la API también responden en español.
- **Validación:** siempre en el backend con Form Requests; el frontend muestra los mensajes devueltos por la API.

### Límite de intentos

- **Login:** 5 intentos fallidos por minuto por combinación correo + IP. El sexto intento (aunque la contraseña sea correcta) responde `429` con `Retry-After` y un mensaje en español. Un login correcto limpia el contador.
- **Registro:** 5 peticiones por minuto por IP (limitador nombrado `register`). La sexta responde `429` con `Retry-After` y un mensaje en español.

### Código de compañero

- Columna `friend_code` (12 caracteres, única) en `users`.
- Formato `PD-XXXX-XXXX` con alfabeto sin caracteres ambiguos (sin `0`, `O`, `1`, `I` ni `L`). Se genera en el servidor al registrarse (también al crear una cuenta nueva con Google).
- Se muestra en el perfil junto a las acciones para copiarlo, compartirlo (agregar compañeros por código) y regenerarlo.

### Autenticación SPA con cookies (sin tokens Bearer)

1. Antes de cada POST/PUT/PATCH/DELETE, el frontend llama a `ensureCsrfCookie()` (`GET /sanctum/csrf-cookie` en la raíz del backend, no bajo `/api`).
2. Axios envía las cookies (`withCredentials: true`) y la cabecera `X-XSRF-TOKEN` (`withXSRFToken: true`) en las peticiones a `api/*`.
3. Sanctum reconoce el origen `http://localhost:5173` como stateful y Laravel inicia la sesión.
4. El usuario solo se guarda en memoria (Pinia). No se usa `localStorage` ni `sessionStorage`; al recargar se recupera con `GET /api/user`.
5. Si la sesión caduca, la API responde `401` y la app vuelve al login; si el token CSRF caduca, `419` (el frontend pide recargar).
6. El acceso con Google usa la misma sesión web: el callback de `routes/web.php` inicia sesión con el guard `web` y, al volver a la SPA, `GET /api/user` la reconoce con las cookies de Sanctum.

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
