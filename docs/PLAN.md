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
| 2 | Proyectos y tareas | CRUD de proyectos y tareas, permisos y estados | Dueño elige compañeros y asigna tareas; miembros ven todo y solo mueven lo suyo; estados y aprobación |
| 3 | Kanban | Tablero visual con arrastrar y soltar | Permisos de movimiento, aprobación/devolución con comentario y paso directo del dueño |
| 4 | Equipos | Compañeros y gestión de miembros | Código regenerable, agregar compañero por código sin aprobación, relación mutua y eliminable |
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

- Tablero con las cuatro columnas de estado y arrastrar y soltar.
- El movimiento respeta los permisos y las reglas de estado: el dueño aprueba o devuelve a **En proceso** con un comentario cuando haya tareas de miembros, y las tareas del dueño siguen pasando directo a **Aprobada**.

### Fase 4: Equipos

- Cada usuario comparte su código desde el perfil y puede regenerarlo (el código anterior deja de servir).
- Quien ingresa un código válido agrega a ese usuario como compañero sin aprobación; la relación es mutua y se puede eliminar.
- El dueño elige qué compañeros participan en cada proyecto y les asigna tareas; los miembros ven todas las tareas del proyecto y solo mueven las suyas. Las Policies, `project_user` y `tasks.assignee_id` ya están preparados para ello.
- Gestión de compañeros y de miembros por proyecto en el frontend; comentarios de aprobación/devolución si no quedaron cubiertos en la fase 3.

### Fase 5: Google y despliegue

- Acceso con Google (se decidirá si como método alternativo o complementario al correo/contraseña).
- Preparación para producción: build del frontend, variables de entorno, dominios stateful y CORS definitivos, cookies seguras, base de datos de producción, HTTPS y despliegue.

## Flujo de trabajo por fase

1. El dueño pide explícitamente iniciar una fase (o una tarea concreta dentro de ella).
2. Se revisa el estado en `docs/PROGRESO.md` y las reglas de este documento.
3. Se implementa solo lo que corresponde a la fase, con pruebas del backend y verificación en el navegador.
4. Al terminar: se actualiza `docs/PROGRESO.md`, se explica qué se hizo y cómo se conectan las piezas, y se hace el commit correspondiente.

## Decisiones abiertas para fases futuras

Estas decisiones no bloquean la fase 1 y se resolverán con el dueño cuando se inicie la fase correspondiente:

- Qué ocurre con las tareas asignadas si un miembro deja de participar en un proyecto o si se elimina la relación de compañeros.
- Si el dueño puede mover a mano una tarea propia entre columnas o solo crearla y editarla.
- Cómo se gestiona el paso a **Aprobada** de una tarea del dueño cuando la mueve él mismo en el tablero.
- Detalles del acceso con Google y de la plataforma de despliegue.
