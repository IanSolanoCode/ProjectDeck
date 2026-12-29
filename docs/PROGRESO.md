# Progreso de ProjectDeck

Última actualización: 2026-12-28

El alcance y las reglas de negocio están en `docs/PLAN.md`.

## Estado actual

- **Estructura base:** completada y verificada.
- **Documentación para agentes:** completada.
- **Fase 1 — Autenticación:** completada y verificada contra MySQL.
- **Fase 2 — Proyectos y tareas:** completada y verificada contra MySQL.
- **Fase 3 — Tablero Kanban:** completada y verificada contra MySQL (ratón y táctil, orden persistente).
- **Fase 4 — Equipos, Parte A (compañeros y miembros):** completada y verificada contra MySQL. **Detenida a la espera de que el dueño la pruebe.**
- **Fase 4 — Equipos, Parte B (asignación y aprobación):** pendiente; no iniciada. Incluye asignar tareas a miembros, que el miembro mueva solo sus tareas, aprobación/devolución con comentario obligatorio y pulido de la vista de miembro.

## Hecho

- **Backend base** (`backend/api/`): Laravel 13.49 + Sanctum 4.5; CORS con credenciales, dominios stateful, `GET /api/health`, `GET /sanctum/csrf-cookie`.
- **Base de datos MySQL:** base `projectdeck`; migraciones ejecutadas: `users` (con `friend_code` único), `companions`, `projects`, `project_user`, `tasks` (con `position`), `cache`, `jobs`, `personal_access_tokens` y `sessions`.
- **Autenticación (fase 1):** registro, login, logout y usuario actual con Sanctum SPA; `friend_code` `PD-XXXX-XXXX`; validación y mensajes en español; límites de intentos en login y registro.
- **Proyectos y tareas (fase 2):** CRUD con Policies, `TaskWorkflow`, `assignee_id` nullable con `nullOnDelete`, «Sin responsable».
- **Tablero Kanban (fase 3):** `TaskBoard` (posiciones contiguas `0..n-1` por proyecto + estado), endpoint `/move`, `vue-draggable-plus`, arrastre optimista con rollback + recarga de tareas si falla, táctil con asa y auto-scroll, selector como alternativa.
- **Equipos — Parte A (esta entrega):**
  - Tabla `companions` (dos filas por pareja para una relación mutua); relaciones `User::companions()`, `User::isCompanionWith()`, `Project::isMember()`.
  - Endpoints: `GET/POST/DELETE /api/companions` (alta por código con limitador `companions`: 10 intentos/min por usuario → `429` + `Retry-After`), `POST /api/friend-code/regenerate`, `POST /api/projects/{project}/members`, `DELETE /api/projects/{project}/members/{member}` (scoped, solo dueño).
  - `TeamService`: alta de compañero por código (normaliza a mayúsculas, rechaza código propio/inexistente/ya compañeros), eliminación mutua y **simétrica** con limpieza de membresías cruzadas y tareas → `assignee_id = null`, alta/baja de miembros con tareas del proyecto → `Sin responsable`.
  - **Privacidad:** `CompanionResource` devuelve solo `id` y `name`; se usa para compañeros, `members` y `owner` del proyecto. Ningún endpoint de compañeros/miembros devuelve correo; el correo propio sigue en `/api/user` y en el perfil.
  - `ProjectResource`: añade `role` (`owner` | `member`), `owner` (`id`, `name`), `members_count`, `members` (`id`, `name`). `GET /api/projects` devuelve proyectos propios + aquellos donde participo como miembro; `GET /api/projects/{project}` carga `owner` y `members`.
  - Policies: `ProjectPolicy::view` y `TaskPolicy::view` permiten dueño o miembro; `update`/`delete`/`manageMembers` y `create/update/move/delete` de tareas siguen siendo solo del dueño (Parte B ampliará `move` al miembro responsable).
  - Tests nuevos en `tests/Feature/Teams/`: `CompanionTest`, `FriendCodeTest`, `ProjectMemberTest` (incluye `test_companions_and_members_only_expose_id_and_name_never_email`) y `TeamAuthorizationTest` (dueño, miembro, ajeno e invitado). Total: **92 tests, 868 aserciones**.
- **Frontend (Parte A):**
  - `ProfileView`: tarjeta «Tus compañeros» (agregar por código con errores de campo/generales, lista con nombre y «Quitar» con confirmación, estados de carga/vacío/error) y botón «Regenerar código» con confirmación y aviso; el correo solo se muestra en la propia cuenta.
  - `ProjectMembers.vue`: panel de miembros en el detalle del proyecto. El dueño agrega desde un `<select>` de compañeros disponibles (solo nombres) y quita con confirmación (aviso de tareas «Sin responsable», refresco de proyecto y tareas); el miembro lo ve en solo lectura.
  - `ProjectsView` / `ProjectCard`: secciones «Tuyos» y «Compartidos contigo»; tarjetas de miembro con insignia «Como miembro», «Proyecto de {dueño}» y sin Editar/Eliminar.
  - `ProjectDetailView`, `KanbanBoard`, `KanbanLane`, `KanbanCard`: rol dueño/miembro; en esta parte el miembro ve el tablero en **solo lectura** (sin asa, sin selector activo, sin Editar/Eliminar/Nueva tarea ni gestión de miembros; ayuda «Solo el dueño puede mover y gestionar las tareas.»). La Parte B activará el movimiento de sus tareas.
  - Stores/servicios nuevos: `companions` (fetch/add/remove) y acciones `regenerateFriendCode` (auth), `addMember`/`removeMember` (projects). `FormField` admite `placeholder`.

## Pendiente

- **Fase 4 — Equipos, Parte B (siguiente; solo cuando el dueño la pida tras probar la Parte A):**
  - Asignar tareas del dueño a sí mismo o a un miembro actual (`assignee_id` validado en `Store/UpdateTaskRequest`), con selector de responsable en el modal de tarea.
  - `TaskPolicy::move` para el miembro responsable sobre sus propias tareas; nunca a `Aprobada` ni si ya están aprobadas; el selector del miembro usa `/move` sin `position` (se añade al final del carril).
  - Aprobación del dueño (`approved`) y devolución a `En proceso` con **comentario obligatorio** (tabla `task_comments`, visible para el responsable); desde `En revisión` en tarea de miembro no se podrá pasar a `Por hacer`; botones «Aprobar»/«Devolver» y diálogo de comentario.
  - Tests de asignación, permisos de miembro y aprobación/comentarios; verificación en navegador con dueño, miembro y ajeno.
- **Fase 5 — Google y despliegue.**
- **Tests de frontend:** sin runner JS; verificación con build + navegador real.
- **Filtros, búsqueda, paginación y notificaciones:** no incluidas.
- **Copiar código en el perfil:** en el navegador automatizado el portapapeles rechazó el permiso y se mostró el aviso alternativo; conviene confirmarlo en un navegador normal.

## Decisiones tomadas

- **Stack:** Laravel 13 + PHP 8.4 + MySQL 8 + Sanctum 4.5; Vue 3 + Vite 8 + Vue Router 4 + Pinia 4 + axios (JavaScript); `vue-draggable-plus` 0.6.1 para el arrastre.
- **Privacidad de compañeros y miembros (Parte A):** las respuestas de compañeros, miembros y dueño dentro de un proyecto solo incluyen `id` y `name`; **nunca el correo**. La UI tampoco muestra correos de otras personas; el correo propio solo aparece en el perfil. Hay una prueba explícita de ello.
- **Compañeros:** tabla `companions` con dos filas por pareja `(A, B)` y `(B, A)`; alta por código normalizado (mayúsculas, sin espacios), sin aprobación; límite de **10 intentos/min por usuario autenticado** (incluidos los fallidos) → `429` + `Retry-After`; regenerar código invalida el anterior y no toca compañeros ni membresías.
- **Eliminación de compañero:** simétrica; cada uno sale de los proyectos del otro donde era miembro y las tareas asignadas a quien sale quedan «Sin responsable» (mismo estado, posición y comentarios). Quitar un miembro de un proyecto solo afecta a ese proyecto.
- **Miembros:** solo el dueño agrega (únicamente a compañeros actuales, no a sí mismo ni repetidos) o quita; el dueño no está en `project_user`.
- **Acceso en la Parte A:** dueño y miembros ven proyecto, miembros y todas las tareas; solo el dueño crea/edita/mueve/borra en esta parte. El tablero del miembro es de solo lectura.
- **Autenticación SPA:** Sanctum stateful con cookies y CSRF; sin tokens Bearer; `SESSION_DRIVER=file`.
- **Tareas y tablero:** `position` contigua por `(proyecto, estado)` gestionada por `TaskBoard`; `TaskWorkflow` decide estados; `/move` devuelve el tablero normalizado; error de `/move` → rollback + recarga de tareas. `assignee_id` nullable con `nullOnDelete`; al crear se asigna al dueño; «Sin responsable» soportado en API y UI.
- **Interfaz:** sin etiquetas de fase; tras login/registro se entra a `/proyectos`.
- **Laravel Boost:** no se instala.

## Verificación de la última tarea (Parte A de Equipos)

- `php artisan migrate` contra MySQL: `create_companions_table` aplicada.
- `php artisan test`: **92 tests, 868 aserciones**, todos en verde (23 nuevos de la Parte A).
- `vendor/bin/pint --test` y `npm run build`: correctos.
- **Navegador real contra MySQL (Chrome/CDP):**
  - Ana (dueña) en `/perfil`: correo propio visible; código `PD-AAAA-AAAA`; código inválido `ABC-123` → `422` con error junto al campo; código de Luis en minúsculas y con espacios → `201`, aparece «Luis Companion» (sin su correo en la página), aviso de éxito y el campo se limpia.
  - Regenerar código: diálogo `alertdialog` con foco en Cancelar; cancelar no cambia el código; confirmar → `200`, código nuevo `PD-CK9K-PT5Z`, aviso visible; el código viejo (`PD-AAAA-AAAA`) ya no sirve para agregar (`422`).
  - Proyecto: panel de miembros con dueño + formulario de alta; opciones del selector solo con nombres; agregar a Luis → `201`, miembro listado con etiqueta «Miembro» y botón Quitar; sin correos de Luis ni de Ana en la página; tras agregarlo ya no quedan compañeros disponibles y aparece el enlace al perfil.
  - Luis (miembro) en `/proyectos`: sección «Compartidos contigo», tarjeta «Equipo E2E · Como miembro · Proyecto de Ana Equipo», sin Editar/Eliminar. En el tablero: «Compartido contigo por Ana Equipo», panel de miembros en solo lectura, sin «Nueva tarea», sin asa, sin selector activo (estados estáticos), sin Editar/Eliminar; ayuda «Solo el dueño puede mover y gestionar las tareas.». Sin correos visibles; sin desbordamiento a 1440 px y 390 px.
  - Quitar miembro (Ana): diálogo `alertdialog` con aviso de pérdida de acceso y tareas «Sin responsable»; cancelar conserva al miembro; confirmar → `DELETE /members/7` `204`, lista de miembros actualizada, `GET /tasks` refresca y «Tarea para Luis» pasa a «Sin responsable» manteniendo estado y posición.
  - Eliminar compañero (Ana, desde el perfil): confirmación con aviso de relación mutua; `DELETE /companions/7` `204`; lista de compañeros vacía; al volver al proyecto Luis ya no es miembro y su tarea sigue «Sin responsable»; en MySQL `companions=0`, `project_user=0`, tarea con `assignee_id = NULL`.
  - API real: Marta (ajena) no ve el proyecto (`403`), su lista está vacía y su lista de compañeros también; `GET /api/companions` de Ana devuelve solo `{id, name}`; `owner` del proyecto solo `id, name`; límite de intentos de Marta: 10 intentos `422`, el 11.º `429` con `Retry-After: 58` y mensaje en español; tras eliminar al compañero, Luis obtiene `403` en el proyecto y sus tareas y `0` proyectos en su lista.
- **Limpieza:** usuarios de prueba (`ana.equipo@projectdeck.test`, `luis.equipo@projectdeck.test`, `marta.equipo@projectdeck.test`) eliminados; los datos existentes de `juan` (proyecto «libreria», tarea «inicio») quedaron intactos. Caché limpiada; servidores y Chrome de prueba detenidos. **Sin push.**
