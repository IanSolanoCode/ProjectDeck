# Progreso de ProjectDeck

Última actualización: 2026-12-28

El alcance y las reglas de negocio están en `docs/PLAN.md`.

## Estado actual

- **Estructura base:** completada y verificada.
- **Documentación para agentes:** completada.
- **Fase 1 — Autenticación:** completada y verificada contra MySQL.
- **Fase 2 — Proyectos y tareas:** completada y verificada contra MySQL (solo el dueño; base preparada para miembros).
- **Fase 3 — Kanban:** pendiente (siguiente fase; solo se inicia cuando el dueño lo pida).

## Hecho

- **Backend base** (`backend/api/`): Laravel 13.49 + Sanctum 4.5; CORS con credenciales, dominios stateful, `GET /api/health`, `GET /sanctum/csrf-cookie`.
- **Base de datos MySQL:** base `projectdeck`; migraciones ejecutadas: `users` (con `friend_code` único), `projects`, `project_user`, `tasks`, `cache`, `jobs`, `personal_access_tokens` y `sessions`.
- **Autenticación (fase 1):** registro, login, logout y usuario actual con Sanctum SPA (cookies, CSRF); `friend_code` `PD-XXXX-XXXX`; validación y mensajes en español; límite de intentos (login 5 fallos/min por correo + IP; registro 5 peticiones/min por IP); 22 tests de autenticación.
- **Proyectos y tareas (fase 2):**
  - Tablas `projects` (`owner_id`), `project_user` (pivote de miembros, creado vacío y sin endpoints) y `tasks` (`project_id`, `assignee_id` nullable con `nullOnDelete`, `title`, `description`, `priority`, `due_date`, `status`, `approved_at`).
  - Endpoints CRUD completos: `/api/projects` y `/api/projects/{project}/tasks` (rutas anidadas con `->scoped()`), con `ProjectResource`, `TaskResource`, Form Requests y mensajes en español.
  - Enums `TaskStatus` (`todo`, `in_progress`, `in_review`, `approved`) y `TaskPriority` (`low`, `medium`, `high`), con etiquetas en español en la UI.
  - Permisos con `ProjectPolicy` y `TaskPolicy` (solo el dueño en esta fase); `403` y `404` de la API en español desde `bootstrap/app.php`.
  - `TaskWorkflow`: las tareas del dueño pasan directo a **Aprobada** al pedir «En revisión»; `approved_at` se marca al aprobar y se limpia al salir de Aprobada. Una tarea **sin responsable** conserva «En revisión».
  - Al crear una tarea el responsable es siempre el dueño; la API ignora cualquier `assignee_id` enviado por el cliente. La API y la UI soportan `assignee: null` («Sin responsable»), incluido el caso de borrar al responsable (`nullOnDelete`).
  - Tests nuevos: `ProjectCrudTest`, `ProjectAuthorizationTest`, `TaskCrudTest`, `TaskAuthorizationTest` y `TaskStatusTest` (32 tests nuevos; 56 en total con los de autenticación y ejemplo).
- **Frontend (fase 2):**
  - Vistas `ProjectsView` (`/proyectos`) y `ProjectDetailView` (`/proyectos/:id`) con estados de carga, vacío y error (`StatePanel`), modales de formulario (`ModalDialog`, `ProjectFormModal`, `TaskFormModal`) y confirmación antes de borrar (`ConfirmDialog`).
  - `ProjectCard`, `TaskItem` (prioridad, fecha límite, responsable o «Sin responsable», selector de estado con actualización inmediata), `FormField` ampliado con `textarea` y `select`.
  - Stores `projects` y `tasks` (Pinia, estilo setup), servicios `projects.js` y `tasks.js` (CSRF antes de mutar) y constantes de estados/prioridades en `constants/tasks.js`.
  - Rutas protegidas `/proyectos` y `/proyectos/:id`; navegación con sesión «Proyectos · Mi perfil»; tras login/registro se va a `/proyectos` (se respeta `?redirect=`); interceptor central de `401` que limpia la sesión y vuelve al login.
  - `HomeView` actualizada al estado real del producto; sin etiquetas de fase en la interfaz.
- **Documentación:** `AGENTS.md` raíz, `backend/api/AGENTS.md`, `frontend/AGENTS.md`, `opencode.json`, `docs/PLAN.md`, este archivo y `README.md` actualizados.

## Pendiente

- **Fase 3 — Kanban:** tablero con las cuatro columnas y arrastrar y soltar respetando permisos y reglas de estado; aprobación/devolución con comentario cuando existan tareas de miembros.
- **Fase 4 — Equipos:** agregar compañeros por código sin aprobación, relación mutua y eliminable, regenerar código; seleccionar miembros por proyecto y asignarles tareas (las Policies, `project_user` y `tasks.assignee_id` ya están preparados).
- **Fase 5 — Google y despliegue.**
- **Tests de frontend:** no hay runner JS configurado; la verificación del frontend es build + navegador real. Las pruebas de contrato viven en el backend.
- **Filtros, búsqueda, paginación y notificaciones:** no se incluyeron en la fase 2 (no estaban pedidos).
- **Copiar código en el perfil:** en el navegador automatizado el portapapeles rechazó el permiso y se mostró el aviso alternativo; conviene confirmarlo en un navegador normal.

## Decisiones tomadas

- **Stack:** Laravel 13 + PHP 8.4 + MySQL 8 + Sanctum 4.5; Vue 3 + Vite 8 + Vue Router 4 + Pinia 4 + axios (JavaScript, sin TypeScript).
- **Autenticación SPA con cookies:** Sanctum stateful, sin tokens Bearer; CSRF con `/sanctum/csrf-cookie` antes de cada petición que modifica datos.
- **Sesiones en archivo:** `SESSION_DRIVER=file`.
- **Contrato de autenticación:** registro `201`, login `200`, logout `204`, usuario `200`, validación/credenciales `422`, invitado `401`, límite `429`; recursos con envoltura `{ "data": ... }`.
- **Código de compañero:** `friend_code` único de 12 caracteres (`PD-XXXX-XXXX`, alfabeto sin `0/O/1/I/L`), generado al registrarse; regenerarlo y gestionar compañeros es de la fase de Equipos.
- **Proyectos:** solo `name` y `description`; borrado físico en cascada (con confirmación en la UI); sin papelera ni archivado.
- **Tareas:** `title`, `description`, `priority` (`low`/`medium`/`high`, por defecto `medium`), `due_date` nullable (`AAAA-MM-DD`), `status` (`todo` por defecto), `approved_at` y `assignee_id` **nullable con `nullOnDelete`**. En esta fase el responsable al crear es siempre el dueño; la API no permite cambiarlo.
- **«Sin responsable»:** la API devuelve `"assignee": null` y la UI lo muestra como «Sin responsable»; en una tarea sin responsable, «En revisión» no se convierte en «Aprobada».
- **Estados:** si el dueño elige «En revisión» en una tarea suya, se guarda como **Aprobada** con `approved_at`; «Aprobada» también se puede elegir directamente; salir de Aprobada limpia `approved_at`. El selector muestra siempre lo que devuelve el servidor.
- **Permisos:** `ProjectPolicy` y `TaskPolicy` solo permiten al dueño en esta fase; `project_user` queda creada para miembros futuros sin rehacer tablas. `403` y `404` de la API en español.
- **Límite de intentos:** login 5 fallos/minuto por correo + IP (se limpia al acertar); registro 5 peticiones/minuto por IP (limitador nombrado `register`).
- **Idioma:** `APP_LOCALE=es` con `lang/es/`; documentación, UI y mensajes en español, identificadores en inglés.
- **Estado en el cliente:** el usuario vive solo en memoria (Pinia); nada en `localStorage`/`sessionStorage`.
- **Interfaz:** sin etiquetas de fase ni notas internas; tras login/registro se entra a `/proyectos`; el perfil sigue en la navegación.
- **Laravel Boost:** no se instala.

## Verificación de la última tarea

- `php artisan migrate` contra MySQL: correcto (migraciones `create_projects_table`, `create_project_user_table`, `create_tasks_table`).
- `php artisan test`: **56 tests pasados, 466 aserciones** (24 previos + 32 de proyectos y tareas).
- `vendor/bin/pint --test`: correcto.
- `npm run build`: correcto.
- **Navegador real contra MySQL** (`http://localhost:5173` + `http://localhost:8000`):
  - Registro → `/proyectos` con estado vacío; crear proyecto vacío → `422` con error en español; crear «Rediseño web» → `201`, modal cerrado y tarjeta con contadores.
  - Detalle de proyecto: estado vacío de tareas; crear tarea vacía → `422`; crear tarea con prioridad alta, fecha `2026-12-30` y estado «En proceso» → `201`, tarjeta con responsable «Ana Pérez» y fecha «30 dic 2026».
  - Crear tarea en «En revisión» → el servidor la guarda como «Aprobada»; cambio rápido del selector «En revisión» → «Aprobada» en otra tarea del dueño.
  - Editar tarea: validación de título vacío (`422`), cambio de título, prioridad, estado y fecha vacía → `200`, tarjeta actualizada («Sin fecha límite»).
  - Borrar tarea: diálogo `alertdialog` con foco en Cancelar; cancelar conserva la tarea; confirmar → `204` y la tarea desaparece.
  - Tarea **sin responsable** creada en MySQL para la prueba: la tarjeta muestra «Sin responsable»; el modal de edición muestra «Sin responsable» y el aviso «Esta tarea no tiene responsable…»; cambiar a «En revisión» la deja en «En revisión»; «Aprobada» funciona.
  - Editar proyecto → `200`; al volver a `/proyectos` la tarjeta muestra «2 tareas · 1 aprobada».
  - Proyecto inexistente `/proyectos/999999` → panel de error con «Recurso no encontrado.» y botones Reintentar / Volver a mis proyectos.
  - Eliminar proyecto: confirmación con aviso de borrado en cascada; cancelar no borra; confirmar → `204`, vuelve a `/proyectos` con el estado vacío.
  - Aislamiento entre usuarios contra la API real: un segundo usuario recibe `403` en español al ver, editar o borrar el proyecto y las tareas del primero, y ve su propia lista vacía.
- **Visual:** capturas a 1440 px y 390 px reales de proyectos, detalle y modal de tarea, sin desbordamiento horizontal; navegación «Proyectos · Mi perfil» y sin etiquetas de fase.
- **Limpieza:** usuarios de prueba (`ana.fase2@projectdeck.test`, `luis.fase2@projectdeck.test`) eliminados; se conservó el usuario `juan` que ya existía. Proyectos y tareas de prueba eliminados (cascada). Caché limpiada. Servidores detenidos.
