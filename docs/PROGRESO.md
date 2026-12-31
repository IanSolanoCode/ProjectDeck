# Progreso de ProjectDeck

Última actualización: 2026-12-30

El alcance y las reglas de negocio están en `docs/PLAN.md`.

## Estado actual

- **Estructura base:** completada y verificada.
- **Documentación para agentes:** completada.
- **Fase 1 — Autenticación:** completada y verificada contra MySQL.
- **Fase 2 — Proyectos y tareas:** completada y verificada contra MySQL.
- **Fase 3 — Tablero Kanban:** completada y verificada contra MySQL (ratón y táctil, orden persistente).
- **Fase 4 — Equipos, Parte A (compañeros y miembros):** completada, probada por el dueño y verificada contra MySQL.
- **Fase 4 — Equipos, Parte B (asignación, permisos de miembro y aprobación con comentarios):** completada y verificada contra MySQL (backend, frontend y navegador real).

## Hecho

- **Backend base** (`backend/api/`): Laravel 13.49 + Sanctum 4.5; CORS con credenciales, dominios stateful, `GET /api/health`, `GET /sanctum/csrf-cookie`.
- **Base de datos MySQL:** base `projectdeck`; migraciones ejecutadas: `users` (con `friend_code` único), `companions`, `projects`, `project_user`, `tasks` (con `position`), `task_comments`, `cache`, `jobs`, `personal_access_tokens` y `sessions`.
- **Autenticación (fase 1):** registro, login, logout y usuario actual con Sanctum SPA; `friend_code` `PD-XXXX-XXXX`; validación y mensajes en español; límites de intentos en login y registro.
- **Proyectos y tareas (fase 2):** CRUD con Policies, `TaskWorkflow`, `assignee_id` nullable con `nullOnDelete`, «Sin responsable».
- **Tablero Kanban (fase 3):** `TaskBoard` (posiciones contiguas `0..n-1` por proyecto + estado), endpoint `/move`, `vue-draggable-plus`, arrastre optimista con rollback + recarga de tareas si falla, táctil con asa y auto-scroll, selector como alternativa.
- **Equipos — Parte A:**
  - Tabla `companions` (dos filas por pareja para una relación mutua); relaciones `User::companions()`, `User::isCompanionWith()`, `Project::isMember()`.
  - Endpoints `GET/POST/DELETE /api/companions` (alta por código con limitador `companions`: 10 intentos/min por usuario → `429` + `Retry-After`), `POST /api/friend-code/regenerate`, `POST /api/projects/{project}/members`, `DELETE /api/projects/{project}/members/{member}` (scoped, solo dueño).
  - `TeamService`: alta de compañero por código normalizado, eliminación mutua y **simétrica** con limpieza de membresías cruzadas y tareas → `assignee_id = null`, alta/baja de miembros con tareas del proyecto → «Sin responsable».
  - **Privacidad:** `CompanionResource` devuelve solo `id` y `name` para compañeros, `members` y `owner` del proyecto; nunca el correo.
  - `ProfileView` (compañeros y regenerar código), `ProjectMembers`, `ProjectsView`/`ProjectCard` con «Tuyos» y «Compartidos contigo».
- **Equipos — Parte B (esta entrega):**
  - **Comentarios:** migración `create_task_comments_table` (`task_id` en cascada, `user_id` autor, `body`, timestamps); modelos `TaskComment` y relación `Task::comments()` ordenada del más antiguo al más reciente; `TaskCommentResource` expone `id`, `body`, `author { id, name }` y `created_at`; `TaskResource` incluye `comments` cuando está cargado.
  - **Asignación:** `StoreTaskRequest` acepta `assignee_id` opcional/nullable (omitido o `null` → dueño) y `UpdateTaskRequest` lo acepta con `sometimes|required|integer` (`null` → «El responsable es obligatorio.»); ambos validan que sea el dueño o un miembro actual (`422` «El responsable debe ser el dueño o un miembro del proyecto.»). `TaskController` asigna/actualiza el responsable y carga `assignee` y `comments.author`.
  - **Permisos:** `TaskPolicy::move` permite al dueño o al miembro con la tarea asignada; `create/update/delete` siguen siendo solo del dueño. El miembro que intenta editar, crear, borrar o mover tareas ajenas recibe `403`; una tarea de otro proyecto, `404`.
  - **Workflow (`TaskWorkflow::apply`):** fuente única de las reglas de estado y `approved_at`:
    - Tarea del dueño: cualquier estado; `in_review` se guarda como `approved` con `approved_at`.
    - Tarea sin responsable: el dueño la mueve libremente; `in_review` se queda en `in_review`.
    - Tarea de miembro movida por el miembro responsable: solo si no está `approved`; destinos `todo`, `in_progress`, `in_review`; a `approved` → `422` «Solo el dueño puede aprobar una tarea.»; desde `approved` → `422` «Una tarea aprobada ya no se puede mover.»; reordenar dentro del carril permitido.
    - Tarea de miembro movida por el dueño: cualquier transición; desde `in_review` solo `approved` (aprueba), `in_progress` (devuelve con comentario obligatorio) o `in_review` (reordenar); hacia `todo` → `422` «Una tarea en revisión solo se puede aprobar o devolver a En proceso.»; directa a `approved` desde otros estados y reapertura permitidas; salir de `approved` limpia `approved_at`.
  - **Devolución con comentario:** `in_review` → `in_progress` en tarea de miembro exige `comment` no vacío (se recorta; máximo 1000; vacío o solo espacios → `422` en `comment` «El comentario es obligatorio para devolver la tarea a En proceso.»). `TaskBoard` guarda el comentario en la misma transacción; `PATCH /move` y `PATCH /tasks/{task}` comparten la regla. Un `comment` en cualquier otra transición se ignora y no se guarda. Aprobar no crea comentario.
  - **Tablero:** `PATCH .../move` acepta `position` opcional/nullable (sin ella añade al final del carril) y `comment`; devuelve el tablero completo normalizado. `TaskBoard::updateStatus()` (formulario) también acepta comentario y coloca al final del destino.
  - **Tests nuevos en `tests/Feature/Tasks/`:** `TaskAssignmentTest` (asignación, reasignación, validaciones, miembro bloqueado, miembro retirado), `TaskMemberPermissionsTest` (tablero completo, mover/reordenar propias, nunca aprobar ni mover aprobadas, sin CRUD, ajeno/invitado/retirado) y `TaskApprovalTest` (aprobar, devolver con comentario obligatorio y visible, transiciones inválidas, comentario ignorado fuera de devolución, reapertura, reasignación en formulario, miembro retirado conserva comentarios, invitado/ajeno). Se actualizaron 3 aserciones antiguas (posición opcional y responsable validado). Total: **119 tests, 1211 aserciones**.
- **Frontend (Parte B):**
  - `constants/tasks.js`: `MEMBER_TASK_STATUSES` (sin `approved`).
  - `stores/tasks.js`: `updateTaskStatus` usa `/move` sin `position` y sustituye las tareas con el tablero devuelto; errores por tarjeta (`statusError`); `moveTask` maneja `{ status, position?, comment? }`.
  - `ReturnTaskDialog.vue`: diálogo con comentario obligatorio (máx. 1000, validación de vacío/espacios en cliente, foco inicial en el textarea, estado ocupado «Devolviendo…», error del servidor visible, cancelar bloqueado mientras envía).
  - `KanbanBoard.vue`: recibe `project` (rol, dueño, miembros) y usa el store de auth; `canMoveTask` (dueño siempre; miembro solo sus tareas no aprobadas), `canReviewTask` (dueño en tareas de miembro en `in_review`), `needsReturnComment`; el dueño ve **Aprobar** y **Devolver…**; la devolución desde botón, selector, arrastre o modal abre el diálogo de comentario antes de guardar; cancelar restaura la foto del arrastre y no envía peticiones; si falla, restaura la foto, recarga tareas y muestra el error; ayuda distinta para dueño y miembro.
  - `KanbanCard.vue` / `KanbanLane.vue`: asa y selector solo si la tarjeta es movible (el miembro no puede mover tareas ajenas ni aprobadas; las aprobadas muestran estado estático), opciones de estado filtradas para el miembro, botones de revisión, bloque «Comentario de devolución» con el comentario más reciente y su autor.
  - `TaskFormModal.vue`: recibe `project`; «Responsable» es un `<select>` con dueño (`nombre (tú)`) y miembros actuales por nombre, placeholder «Sin responsable — elige uno» al editar una tarea sin responsable; campo dinámico «Comentario de devolución» obligatorio cuando se edita una tarea en `in_review` con estado `in_progress` y responsable miembro; envía `assignee_id` (o `null`) y `comment` solo cuando corresponde; pistas de estado según el responsable elegido.
  - `ProjectDetailView.vue`: pasa `:project` a `KanbanBoard` y `TaskFormModal`.

## Pendiente

- **Fase 5 — Google y despliegue.**
- **Tests de frontend:** sin runner JS; verificación con build + navegador real.
- **Filtros, búsqueda, paginación y notificaciones:** no incluidas.
- **Copiar código en el perfil:** en el navegador automatizado el portapapeles rechazó el permiso y se mostró el aviso alternativo; conviene confirmarlo en un navegador normal.
- **Historial completo de comentarios en la UI:** las tarjetas muestran el comentario más reciente; la API devuelve el historial completo (del más antiguo al más reciente).

## Decisiones tomadas

- **Stack:** Laravel 13 + PHP 8.4 + MySQL 8 + Sanctum 4.5; Vue 3 + Vite 8 + Vue Router 4 + Pinia 4 + axios (JavaScript); `vue-draggable-plus` 0.6.1 para el arrastre.
- **Privacidad de compañeros, miembros y responsables:** las respuestas de compañeros, miembros, dueño, responsables y autores de comentarios solo incluyen `id` y `name`; **nunca el correo**. La UI tampoco muestra correos de otras personas; el correo propio solo aparece en el perfil.
- **Compañeros:** tabla `companions` con dos filas por pareja `(A, B)` y `(B, A)`; alta por código normalizado, sin aprobación; límite de **10 intentos/min por usuario autenticado** → `429` + `Retry-After`; regenerar código invalida el anterior y no toca compañeros ni membresías.
- **Eliminación de compañero:** simétrica; cada uno sale de los proyectos del otro donde era miembro y las tareas asignadas a quien sale quedan «Sin responsable» (mismo estado, posición y comentarios). Quitar un miembro de un proyecto solo afecta a ese proyecto.
- **Miembros:** solo el dueño agrega (únicamente a compañeros actuales, no a sí mismo ni repetidos) o quita; el dueño no está en `project_user`.
- **Asignación:** solo el dueño asigna o reasigna; el responsable debe ser el dueño o un miembro actual. Al crear sin `assignee_id` o con `null` se asigna al dueño; al editar no se admite dejarlo vacío.
- **Permisos y flujo de tareas de miembros:** dueño y miembros ven todo el proyecto y sus comentarios. Solo el dueño crea/edita/borra y gestiona miembros. El miembro mueve solo sus tareas propias por `/move`, entre `todo`/`in_progress`/`in_review`, sin aprobar ni mover aprobadas. El dueño mueve cualquier tarea de miembro, pero desde `in_review` solo puede aprobar, devolver a `in_progress` con comentario obligatorio o reordenar en `in_review` (no pasar a `todo`).
- **Comentarios:** tabla `task_comments`; solo se crean en devoluciones del dueño desde `in_review` a `in_progress` en tarea de miembro; se guardan recortados, máximo 1000 caracteres; se devuelven del más antiguo al más reciente; se conservan al quitar al miembro o eliminar al compañero. `comment` en otras transiciones se ignora.
- **Tablero:** `position` contigua por `(proyecto, estado)` gestionada por `TaskBoard`; `TaskWorkflow` decide estados; `/move` devuelve el tablero normalizado; `position` opcional (sin ella al final del carril destino); error de `/move` → rollback + recarga de tareas. Selector del miembro y del dueño usan `/move` sin posición.
- **Interfaz de devolución:** diálogo con comentario obligatorio para botón/selector/arrastre; campo dinámico en el formulario de edición; la tarjeta muestra el comentario más reciente con su autor.
- **Autenticación SPA:** Sanctum stateful con cookies y CSRF; sin tokens Bearer; `SESSION_DRIVER=file`.
- **Interfaz:** sin etiquetas de fase; tras login/registro se entra a `/proyectos`.
- **Laravel Boost:** no se instala.

## Verificación de la última tarea (Parte B de Equipos)

- `php artisan migrate` contra MySQL: `create_task_comments_table` aplicada.
- `php artisan test`: **119 tests, 1211 aserciones**, todos en verde (27 nuevos de la Parte B).
- `vendor/bin/pint --test` y `npm run build`: correctos.
- **Navegador real contra MySQL (Chrome/CDP):**
  - **Luis (miembro):** ve las 5 tareas iniciales del proyecto; solo sus tareas no aprobadas tienen asa y selector (2 asas, 2 selectores; tareas de Ana, sin responsable y aprobada propia con estado estático); el selector de sus tareas solo ofrece «Por hacer», «En proceso» y «En revisión» (sin «Aprobada»); sin botones de crear/editar/eliminar/aprobar/devolver ni gestión de miembros. Mueve su tarea de Por hacer a En revisión con el selector (`PATCH /move` con `{"status":"in_review"}`, `200`) y vuelve a En proceso; envía otra a En revisión; arrastra su tarea de En proceso a Por hacer (`PATCH /move` con estado y posición, `200`, orden actualizado); sin comentarios creados. Sin correos visibles y sin desbordamiento a 1440 px y 390 px.
  - **Ana (dueña):** las 5 tarjetas iniciales tienen asa, selector con los 4 estados y Editar/Eliminar; las 2 tareas de Luis en revisión muestran Aprobar y Devolver…; sin correos visibles.
  - **Asignación:** «Nueva tarea» ofrece «Ana Equipo (tú)» y «Luis Companion» (sin correos); crea «Tarea nueva para Luis» asignada a Luis (`201`, `assignee_id: 12`); la edita y pasa a En proceso sin pedir comentario; la pasa a En revisión; el modal muestra el responsable preseleccionado y no muestra comentario salvo devolución.
  - **Aprobar:** botón Aprobar en «Luis por hacer» → `PATCH /move {"status":"approved"}` `200`, tarjeta en Aprobada sin botones de revisión ni comentario.
  - **Devolver con botón:** Devolver… en «Luis en proceso» abre el diálogo con foco en `#return-comment` (máx. 1000); solo espacios → error «Escribe un comentario para explicar qué hay que corregir.» y ninguna petición; cancelar no cambia nada ni envía peticiones; confirmar con «Faltan las pruebas del login.» muestra «Devolviendo…», envía `{"status":"in_progress","comment":"..."}` `200`, mueve a En proceso y la tarjeta muestra «Comentario de devolución» con el texto y «Ana Equipo».
  - **Devolver desde selector:** cambiar a En proceso una tarea de miembro en revisión abre el diálogo sin petición previa; cancelar deja la tarea en revisión; confirmar con «Ajusta el copy del botón.» → `200` y comentario visible.
  - **Devolver desde formulario:** editar «Tarea para modal» (En revisión) y cambiar a En proceso hace aparecer «Comentario de devolución» (`required`, máx. 1000); guardar vacío → `422` con error junto al campo «El comentario es obligatorio para devolver la tarea a En proceso.»; con «Corrige el formato de fechas.» → `200` y comentario visible. Cambiar el responsable a Ana oculta el campo; volver a Luis lo muestra; volver a En revisión lo oculta; cancelar no guarda.
  - **Devolver arrastrando:** arrastrar «Tarea para arrastrar» de En revisión a En proceso abre el diálogo (sin petición todavía); cancelar restaura la tarjeta a En revisión sin petición; arrastrar de nuevo y confirmar con «Revisa el responsive en móvil.» envía `status`, `comment` y `position` (`200`) y deja la tarjeta en En proceso con el comentario.
  - **Tarea sin responsable:** al editarla, el selector muestra «Sin responsable — elige uno»; guardar sin elegir → `422` «El responsable es obligatorio.» junto al campo; elegir a Ana → `200`.
  - **Luis ve los comentarios:** en su tablero aparecen los comentarios de devolución de sus 5 tareas devueltas (texto + «Ana Equipo»), sin correos; sus tareas aprobadas no tienen asa, selector ni botones y muestran «Aprobada» estática. Sin errores JS.
  - **Marta (ajena):** su lista de proyectos está vacía; al entrar al proyecto por URL recibe `403` en `/api/projects/9` y `/tasks` (`403`) y la vista muestra «No pudimos abrir este proyecto» con «No tienes permiso para realizar esta acción.», sin tablero.
- **API real (cookies + CSRF):** invitado `401` (con CSRF válido) en tareas y `/move`; Marta `403` en proyecto, tareas, `/move`, edición y borrado; Luis ve las 9 tareas y comentarios con autor `{id, name}` y claves exactas `id/body/author/created_at`, sin correos; Luis no puede aprobar (`422` «Solo el dueño puede aprobar una tarea.»), ni mover una aprobada (`422` «Una tarea aprobada ya no se puede mover.»), ni editar/crear/borrar/mover tareas ajenas (`403`); Ana no puede pasar de En revisión a Por hacer (`422`), devolver sin comentario/en blanco /> 1000 (`422`), aprobar no guarda comentario, reabrir una aprobada limpia `approved_at` (a En proceso y a Por hacer) y Luis puede volver a moverla; devolución con comentario guardado y visible para Luis; segundo comentario ordenado después del primero; reordenar con comentario no crea comentario; tarea de Ana en revisión se aprueba sola sin comentario; comentario ignorado en transiciones que no son devolución. Total final de comprobaciones de API: todas en verde.
- **Limpieza:** usuarios de prueba (`ana.equipob@projectdeck.test`, `luis.equipob@projectdeck.test`, `marta.equipob@projectdeck.test`) y su proyecto/tareas/comentarios eliminados; los datos reales existentes (incluidos `juan` con «libreria»/«inicio» y el resto de cuentas y proyectos del dueño) quedaron intactos. Caché limpiada; servidores y Chrome de prueba detenidos. **Sin push.**
