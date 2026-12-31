# Plan de ProjectDeck

ProjectDeck es un gestor de proyectos con tablero Kanban para proyectos personales y equipos pequeños.

El estado de avance de cada fase se lleva en `docs/PROGRESO.md`. Este documento define el alcance y las reglas de negocio; no se avanza a la siguiente fase sin que el dueño lo pida.

## Reglas de negocio

Estas reglas son permanentes y aplican a todas las fases en las que sean relevantes:

1. **Código de compañero.** Cada usuario tiene un código único para compartir, que puede regenerar. Quien ingresa el código de otro usuario lo agrega como compañero sin necesidad de aprobación. La relación es mutua y se puede eliminar.
2. **Dueño del proyecto.** El dueño elige qué compañeros entran en cada proyecto y asigna las tareas.
3. **Permisos de los miembros.** Los miembros ven todas las tareas del proyecto, pero solo mueven las suyas.
4. **Estados y aprobación.** Los estados de una tarea son: **Por hacer**, **En proceso**, **En revisión** y **Aprobada**.
   - El dueño aprueba una tarea o la devuelve a **En proceso** con un comentario.
   - Las tareas del propio dueño pasan directo a **Aprobada** (no necesitan revisión de nadie más).

## Fases

| # | Fase | Objetivo | Reglas que implementa |
|---|---|---|---|
| 1 | Autenticación | Cuentas y sesión SPA con Sanctum | Código de compañero (se genera y se muestra en el perfil) |
| 2 | Proyectos y tareas | CRUD de proyectos y tareas, permisos y estados | Solo el dueño; estados y reglas de aprobación del dueño (base preparada para miembros) |
| 3 | Kanban | Tablero visual con arrastrar y soltar y orden persistente | Reglas de estado y permiso del dueño al mover; los comentarios de aprobación/devolución pasan a la fase 4 |
| 4 | Equipos | Compañeros, miembros por proyecto y aprobación con comentarios | Código regenerable, agregar/eliminar compañeros, miembros por proyecto, asignación, miembros mueven solo lo suyo, dueño aprueba o devuelve con comentario |
| 5 | Google y despliegue | Acceso con Google y puesta en producción | — |

### Fase 1: Autenticación

- Registro, inicio de sesión, cierre de sesión y usuario actual con Sanctum SPA (cookies de sesión, sin tokens Bearer).
- El código de compañero (`friend_code`, formato `PD-XXXX-XXXX`) se genera al registrarse y se muestra en el perfil. En esta fase no se agregan compañeros ni se regenera el código.
- Validación en el backend con mensajes en español y límite de intentos en login y registro.
- En Vue: vistas de registro, login y perfil, store de Pinia, rutas protegidas y sesión que se mantiene al recargar.
- Pruebas del backend para los casos correctos y los errores.
- **Fuera de alcance:** proyectos, tareas, compañeros y Google. Tampoco incluye recuperar contraseña ni verificación de correo.

### Fase 2: Proyectos y tareas

- CRUD completo de proyectos y de tareas dentro de cada proyecto, en la API y en Vue.
- Tareas con título, descripción, prioridad (baja, media, alta), fecha límite opcional, responsable y estado.
- En esta fase **solo el dueño** ve y modifica sus proyectos y es el responsable de las tareas. La base de datos ya incluye `project_user` (miembros) y `tasks.assignee_id` nullable con `nullOnDelete`; una tarea puede quedar como «Sin responsable».
- Estados (**Por hacer**, **En proceso**, **En revisión**, **Aprobada**) con selector; las tareas del dueño pasan directo a **Aprobada**. El resto de reglas de aprobación con comentario y de miembros se completan en las fases siguientes.
- Permisos con Policies y pruebas de que un usuario no puede ver ni modificar lo de otro.
- **Fuera de alcance en esta fase:** tablero Kanban con arrastrar y soltar (fase 3), gestión de compañeros y asignación de tareas a miembros (fase 4), Google (fase 5).

### Fase 3: Tablero Kanban

- Tablero en el detalle del proyecto con los grupos **Por hacer**, **En proceso** y **Terminadas**; Terminadas se divide en los carriles **En revisión** y **Aprobada**.
- Arrastrar y soltar entre carriles y para ordenar dentro de uno, guardando estado y orden (`position`) en la base de datos. En móvil funciona con el dedo (asa de arrastre y auto-scroll) y el selector de estado se conserva como alternativa sin arrastrar.
- Las reglas de estado siguen en el backend: las tareas del dueño pasan directo a **Aprobada** al soltarlas en En revisión; una tarea sin responsable se queda en En revisión. Si falla el guardado, la tarjeta vuelve a su sitio y después se vuelven a pedir las tareas al servidor para mostrar lo que realmente quedó guardado.
- **Fuera de alcance en esta fase:** los comentarios de aprobación y devolución pasan a la fase de Equipos, cuando existan tareas de miembros.

### Fase 4: Equipos

- Cada usuario comparte su código desde el perfil y puede regenerarlo (el código anterior deja de servir).
- Quien ingresa un código válido agrega a ese usuario como compañero sin aprobación; la relación es mutua y se puede eliminar.
- El dueño elige qué compañeros participan en cada proyecto y les asigna tareas; los miembros ven todas las tareas del proyecto y solo mueven las suyas. Las Policies, `project_user` y `tasks.assignee_id` ya están preparados para ello.
- **Aprobación y devolución con comentario:** el dueño aprueba las tareas de los miembros o las devuelve a **En proceso** con un comentario; las tareas del dueño siguen pasando directo a **Aprobada**.
- Gestión de compañeros y de miembros por proyecto en el frontend.

### Fase 5: Google y despliegue

- Acceso con Google como método complementario al correo/contraseña (Laravel Socialite + Sanctum SPA): botón «Continuar con Google» en login y registro, con elección de cuenta y código de compañero automático para usuarios nuevos.
- Si el correo ya está registrado con contraseña, no se vincula automáticamente: se bloquea el acceso con Google y se pide iniciar sesión con la contraseña. Las cuentas creadas solo con Google no tienen contraseña por ahora.
- **Mejora futura (fuera de esta entrega):** permitir que un usuario que ya inició sesión con contraseña vincule su cuenta de Google desde su perfil («Vincular con Google»), demostrando la propiedad de la sesión; nunca vinculación automática por coincidencia de correo.
- Preparación para producción: build del frontend, variables de entorno, dominios stateful y CORS definitivos, cookies seguras, base de datos de producción, HTTPS y despliegue.

## Flujo de trabajo por fase

1. El dueño pide explícitamente iniciar una fase (o una tarea concreta dentro de ella).
2. Se revisa el estado en `docs/PROGRESO.md` y las reglas de este documento.
3. Se implementa solo lo que corresponde a la fase, con pruebas del backend y verificación en el navegador.
4. Al terminar: se actualiza `docs/PROGRESO.md`, se explica qué se hizo y cómo se conectan las piezas, y se hace el commit correspondiente.

## Decisiones abiertas para fases futuras

Estas decisiones no bloquean las fases actuales y se resolverán con el dueño cuando se inicie la fase correspondiente:

- Qué ocurre con las tareas asignadas si un miembro deja de participar en un proyecto o si se elimina la relación de compañeros.
- Cómo se muestran y conservan los comentarios de aprobación y devolución (fase de Equipos).
- Detalles de la plataforma de despliegue (la vinculación desde el perfil quedó anotada como mejora futura en la Fase 5).
