# Progreso de ProjectDeck

Última actualización: 2026-12-28

El alcance y las reglas de negocio están en `docs/PLAN.md`.

## Estado actual

- **Estructura base:** completada y verificada.
- **Documentación para agentes:** completada.
- **Fase 1 — Autenticación:** completada y verificada contra MySQL.
- **Fase 2 — Proyectos y tareas:** completada y verificada contra MySQL (solo el dueño; base preparada para miembros).
- **Fase 3 — Tablero Kanban:** completada y verificada contra MySQL (arrastrar y soltar con ratón y táctil, orden persistente).
- **Fase 4 — Equipos:** pendiente (siguiente fase; incluye compañeros, miembros por proyecto, asignación y comentarios de aprobación/devolución). Solo se inicia cuando el dueño lo pida.

## Hecho

- **Backend base** (`backend/api/`): Laravel 13.49 + Sanctum 4.5; CORS con credenciales, dominios stateful, `GET /api/health`, `GET /sanctum/csrf-cookie`.
- **Base de datos MySQL:** base `projectdeck`; migraciones ejecutadas: `users` (con `friend_code` único), `projects`, `project_user`, `tasks` (con `position`), `cache`, `jobs`, `personal_access_tokens` y `sessions`.
- **Autenticación (fase 1):** registro, login, logout y usuario actual con Sanctum SPA (cookies, CSRF); `friend_code` `PD-XXXX-XXXX`; validación y mensajes en español; límite de intentos (login 5 fallos/min por correo + IP; registro 5 peticiones/min por IP).
- **Proyectos y tareas (fase 2):** CRUD completo con Policies (solo el dueño), `TaskWorkflow` (tareas del dueño en «En revisión» → «Aprobada»; sin responsable se queda en «En revisión»; `approved_at` coherente), `assignee_id` nullable con `nullOnDelete` y soporte de «Sin responsable».
- **Tablero Kanban (fase 3):**
  - Migración `add_position_to_tasks_table`: columna `position` (unsigned int, default 0), backfill por proyecto+estado e índice `(project_id, status, position)`; se conserva `(project_id, status)` porque lo necesita la clave foránea de `project_id`.
  - Servicio `TaskBoard`: posiciones contiguas `0..n-1` por `(proyecto, estado)`; crea al final del carril, cambia estado colocando al final del destino, mueve a carril+índice, borra renumerando; todo en transacción con `lockForUpdate` y usando `TaskWorkflow` como única fuente de la regla de estados.
  - Endpoint `PATCH /api/projects/{project}/tasks/{task}/move` (`MoveTaskRequest`, `TaskPolicy::move`, ruta anidada con `->scoped()`): recibe `{ status, position }`, valida en español (`422`), devuelve el tablero completo agrupado por carril y ordenado por `position`. `TaskResource` incluye `position`.
  - `GET /tasks` ordena por carril y `position`; `POST` y `PATCH` usan `TaskBoard`; `DELETE` renumera el carril.
  - Tests nuevos `TaskBoardTest` (13 tests) y casos de `/move` en `TaskAuthorizationTest`: 69 tests en total.
- **Frontend (fase 3):**
  - Dependencia `vue-draggable-plus` 0.6.1 (SortableJS 1.15).
  - `KanbanBoard.vue`: grupos **Por hacer**, **En proceso** y **Terminadas** (con carriles **En revisión** y **Aprobada**); en escritorio tres grupos en fila y en móvil columnas apiladas.
  - `KanbanLane.vue`: lista ordenable con `VueDraggable`, asa `.drag-handle`, animación, `forceFallback`, auto-scroll (`scroll`, `bubbleScroll`) y zona de soltado vacía («Suelta una tarea aquí»).
  - `KanbanCard.vue` (sustituye a `TaskItem`): asa de arrastre visible y táctil, título, prioridad, fecha límite, responsable o «Sin responsable», **selector de estado** como alternativa sin arrastrar, Editar y Eliminar.
  - `stores/tasks.js`: `movingTaskId`, `boardError`, `moveTask()` (reemplaza `tasks` con el tablero normalizado) y `refreshTasks()` (recarga silenciosa); las acciones de selector, edición, creación y borrado mantienen las posiciones sincronizadas.
  - **Rollback + recarga:** si `/move` falla, `KanbanBoard` restaura la foto previa al arrastre (la tarjeta vuelve a su sitio) y justo después llama a `refreshTasks(projectId)` para mostrar lo que realmente quedó guardado; si la recarga también falla, se queda la foto original con el error visible.
  - `ProjectDetailView` usa el tablero; si no hay tareas muestra el CTA y los cuatro carriles vacíos. Se eliminó `TaskItem.vue`.
- **Documentación:** `docs/PLAN.md` actualizado (fase 3 Kanban; comentarios de aprobación/devolución movidos a la fase 4; decisiones abiertas al día), `README.md` y este archivo. `AGENTS.md` de backend y frontend con las convenciones del tablero.

## Pendiente

- **Fase 4 — Equipos:** agregar compañeros por código sin aprobación, relación mutua y eliminable, regenerar código; seleccionar miembros por proyecto y asignarles tareas; los miembros ven todas las tareas y solo mueven las suyas; **aprobación y devolución con comentario** para tareas de miembros (el dueño aprueba o devuelve a En proceso con un comentario; las suyas siguen pasando directo a Aprobada).
- **Fase 5 — Google y despliegue.**
- **Tests de frontend:** no hay runner JS configurado; la verificación del frontend es build + navegador real (ratón y táctil vía CDP). Las pruebas de contrato viven en el backend.
- **Filtros, búsqueda, paginación y notificaciones:** no incluidas (no pedidas).
- **Copiar código en el perfil:** en el navegador automatizado el portapapeles rechazó el permiso y se mostró el aviso alternativo; conviene confirmarlo en un navegador normal.

## Decisiones tomadas

- **Stack:** Laravel 13 + PHP 8.4 + MySQL 8 + Sanctum 4.5; Vue 3 + Vite 8 + Vue Router 4 + Pinia 4 + axios (JavaScript, sin TypeScript); `vue-draggable-plus` 0.6.1 para el arrastre.
- **Autenticación SPA con cookies:** Sanctum stateful, sin tokens Bearer; CSRF con `/sanctum/csrf-cookie` antes de cada petición que modifica datos; `SESSION_DRIVER=file`.
- **Contrato de autenticación:** registro `201`, login `200`, logout `204`, usuario `200`, validación/credenciales `422`, invitado `401`, límite `429`; recursos con envoltura `{ "data": ... }`.
- **Código de compañero:** `friend_code` único de 12 caracteres (`PD-XXXX-XXXX`), generado al registrarse; regenerarlo y gestionar compañeros es de la fase de Equipos.
- **Proyectos:** solo `name` y `description`; borrado físico en cascada (con confirmación en la UI).
- **Tareas:** `title`, `description`, `priority` (`low`/`medium`/`high`, por defecto `medium`), `due_date` nullable (`AAAA-MM-DD`), `status`, `position`, `approved_at` y `assignee_id` nullable con `nullOnDelete`. Al crear, el responsable es siempre el dueño; la API no permite cambiarlo.
- **«Sin responsable»:** la API devuelve `"assignee": null` y la UI muestra «Sin responsable»; en una tarea sin responsable, «En revisión» no se convierte en «Aprobada» (también al arrastrar).
- **Estados:** si el dueño elige «En revisión» (selector o arrastre) en una tarea suya, se guarda como **Aprobada** con `approved_at`; «Aprobada» también se puede elegir directamente; salir de Aprobada limpia `approved_at`; reordenar dentro de Aprobada lo conserva. El selector muestra siempre lo que devuelve el servidor.
- **Tablero y orden:** `position` contigua `0..n-1` por `(proyecto, estado)`, renumerada por `TaskBoard` en transacción con `lockForUpdate`. Crear o cambiar estado con el selector/modal coloca al final del carril destino; el índice dentro del carril se cambia arrastrando.
- **API de arrastre:** `PATCH /api/projects/{project}/tasks/{task}/move` con `{ status, position }`; `position` se ajusta al tamaño del carril; errores de validación en español; devuelve el tablero completo agrupado por carril (todo, in_progress, in_review, approved) y ordenado por `position`.
- **UI del tablero:** arrastre optimista con foto previa; solo el asa inicia el arrastre en táctil (zona táctil amplia, `touch-action: none`), auto-scroll al acercarse a los bordes; el selector de estado se conserva como alternativa sin arrastrar y no se añaden botones de subir/bajar en esta fase.
- **Error al guardar un movimiento:** primero se restaura la tarjeta a su sitio original y luego se vuelven a pedir las tareas al servidor; no se asume que un error signifique que no se guardó nada. Si la recarga también falla, queda la foto original y el error visible.
- **Comentarios de aprobación/devolución:** fuera de la fase 3; se implementan en la fase de Equipos junto con los miembros.
- **Interfaz:** sin etiquetas de fase; tras login/registro se entra a `/proyectos`.
- **Laravel Boost:** no se instala.

## Verificación de la última tarea

- **Migración MySQL:** `add_position_to_tasks_table` aplicada. En el primer intento InnoDB rechazó eliminar el índice `(project_id, status)` porque lo usa la FK de `project_id`; se corrigió la migración para conservar ese índice y añadir `(project_id, status, position)`. La columna parcial se revirtió y la migración se reejecutó sin perder la tarea existente (quedó con `position = 0`).
- `php artisan test`: **69 tests pasados, 596 aserciones** (13 nuevos de tablero/orden y casos de `/move` en autorización).
- `vendor/bin/pint --test`: correcto.
- `npm run build`: correcto.
- **Navegador real contra MySQL (Chrome vía CDP, eventos reales de ratón y de dedo):**
  - Ratón: reordenar dentro de «Por hacer»; mover «Escribir guía» a «En proceso» en un índice intermedio; soltar una tarea del dueño en «En revisión» → aparece en «Aprobada» (posición pedida, `approved_at`); mover una tarea sin responsable desde «En revisión» a «En proceso» (el carril vacío muestra «Suelta una tarea aquí») y de vuelta al carril vacío de «En revisión» → se queda en «En revisión» con «Sin responsable».
  - Recarga: el orden y los estados se mantienen; comprobado también en MySQL (`position` contigua por carril).
  - Fallo con `/move` bloqueado: la tarjeta vuelve a su sitio, aparece el error y se dispara `GET /api/projects/3/tasks` para resincronizar; el estado visible coincide con el servidor.
  - **Respuesta de `/move` cortada después de que el servidor guardó** (fallo inducido en la fase de respuesta con CDP Fetch): la tarjeta vuelve, se recargan las tareas y termina en la posición realmente persistida en MySQL, con el error visible.
  - Táctil (390 px, `Input.dispatchTouchEvent`): reordenar dentro de «En proceso», mover a «Por hacer» vacío, soltar en «En revisión» una tarea del dueño → acaba en «Aprobada»; auto-scroll comprobado (la página se desplazó durante el arrastre y la tarjeta terminó en el carril destino).
  - Selector de estado sin arrastrar: «Propuesta de portada» (sin responsable) pasa a «En proceso» al final del carril y vuelve a «En revisión»; crear tarea con el modal la añade al final de «Por hacer»; eliminarla con confirmación renumera y sincroniza el tablero.
  - Visual: capturas a 1440 px y 390 px; sin desbordamiento horizontal; en móvil las columnas y los carriles de Terminadas se apilan, asa táctil de 40×42 px y texto de ayuda legible.
- **Limpieza:** usuario de prueba `ana.kanban@projectdeck.test` eliminado (proyecto y tareas en cascada); los datos que ya existían de otro usuario (`juan`: proyecto «libreria», tarea «inicio») quedaron intactos. Caché limpiada, servidores y Chrome de prueba detenidos.
