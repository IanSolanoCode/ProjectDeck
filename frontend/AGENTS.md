# Convenciones del frontend (Vue 3)

Lee primero el `AGENTS.md` de la raíz: sus reglas de trabajo aplican a todo el repo y no se repiten aquí. Este archivo solo cubre la SPA en `frontend/`.

## Stack y estilo de código

- Vue 3 con `<script setup>` y Composition API; JavaScript, sin TypeScript.
- Vite 8 (puerto 5173 fijo con `strictPort`), Vue Router 4, Pinia 4 y axios 1.x.
- Componentes en PascalCase (`HealthCard.vue`); vistas con sufijo `View` (`HomeView.vue`). Stores como `useAuthStore`, `useHealthStore`.
- No usar Options API (`data()`, `methods`, `computed` de componente) ni mezclar estilos de API. La reactividad se expresa con `ref`, `computed` y `props`.
- Las props se declaran con tipo y valor por defecto; los eventos con `defineEmits`. Mantener los componentes pequeños y con una responsabilidad clara.

## Estructura y responsabilidades

- `src/views/`: una vista por ruta. Orquestan componentes y store; no llaman a axios directamente.
- `src/components/`: piezas reutilizables y presentacionales (reciben props, emiten eventos, usan slots cuando aporten).
- `src/stores/`: estado compartido con Pinia en estilo setup (`defineStore('nombre', () => { ... })`), con estado derivado en `computed` y acciones `async`. El estado solo se modifica dentro del store.
- `src/services/`: único lugar donde se usa axios. `api.js` es la instancia compartida; un archivo por recurso (`health.js`, `auth.js`, ...) expone funciones que devuelven la promesa de axios.
- `src/router/`: rutas con nombre, `meta` (`requiresAuth`, `guestOnly`, `title`) y guard global. El título del documento se actualiza en el router.

## Contrato HTTP

- `api.js` usa `VITE_API_URL` (por defecto `http://localhost:8000/api`), con `withCredentials: true`, `withXSRFToken: true`, `xsrfCookieName: 'XSRF-TOKEN'` y `xsrfHeaderName: 'X-XSRF-TOKEN'`.
- Antes de cualquier POST/PUT/PATCH/DELETE, llamar a `ensureCsrfCookie()` (GET a `/sanctum/csrf-cookie` en la raíz del backend, no bajo `/api`). Axios adjunta después `X-XSRF-TOKEN` automáticamente.
- No usar tokens Bearer ni guardar credenciales, tokens o el usuario en `localStorage`/`sessionStorage`. La sesión vive en la cookie y se reconstruye al recargar consultando `GET /api/user`.
- **Google no va por axios:** «Continuar con Google» (`GoogleAuthButton.vue`) es un enlace de página completa a `${BACKEND_URL}/auth/google?redirect=...` construido con `googleAuthUrl()` en `services/auth.js` (solo acepta rutas internas). El backend inicia sesión en la misma cookie web y vuelve a la SPA; al cargar, `bootstrap()` recupera el usuario con `GET /api/user`.
- Los recursos llegan envueltos en `{ data: ... }`. Los errores de Laravel traen `{ message, errors }`; normalizarlos en un helper y mostrar los mensajes del backend (en español) junto a cada campo y/o como mensaje general.
- Manejar con cuidado: `401` (sesión caducada: limpiar usuario y llevar a login), `419` (CSRF caducado: renovar cookie y reintentar o pedir recargar), `429` (límite de intentos: mostrar `message`), errores de red (mensaje claro sin tecnicismos).
- No mostrar errores técnicos crudos (stack traces, mensajes de axios) al usuario.

## Autenticación y rutas

- `useAuthStore` expone `user`, `initialized`, `loading`, `errorMessage`, `fieldErrors`, `isAuthenticated` y las acciones `bootstrap()`, `login()`, `register()`, `logout()`.
- `bootstrap()` se ejecuta una sola vez (lo dispara el guard) y consulta `GET /api/user`; un `401` significa "invitado", no un error visible.
- Guard global: esperar a `bootstrap()` antes de decidir; mandar invitados a `login` con `?redirect=` desde rutas `requiresAuth`, y llevar usuarios autenticados fuera de rutas `guestOnly`. Tras login o registro, volver al `redirect` válido o a `perfil`.
- Tras `logout()`, limpiar el estado del store y navegar a una ruta pública.
- **Acceso con Google:** botón «Continuar con Google» en `LoginView` y `RegisterView` (con separador «o»), conservando el formulario de correo/contraseña. `LoginView` traduce `?google_error=` a mensajes en español (`email_exists`, `account_conflict`, `email_unverified`, `cancelled`, `unavailable`, `failed` y genérico). Las cuentas solo de Google no tienen contraseña; no mostrar nunca `google_id` ni correos de otras personas.

## UI, estilos y accesibilidad

- Copy en español, sentence case y orientado a la persona usuaria. Sin etiquetas de fase, números de fase ni notas internas de desarrollo.
- Tokens de color, tipografía y espaciado en `src/style.css` (`--ink`, `--brand`, `--done`, etc.). Fuentes locales Bricolage Grotesque y JetBrains Mono. Estilos `scoped` por componente; no añadir frameworks CSS.
- Reutilizar los componentes y el lenguaje visual existente (tarjetas, columnas del tablero, badges) antes de crear nuevos.
- Estados de carga, vacío y error con `StatePanel`; formularios en modales con `ModalDialog`; cualquier borrado pide confirmación explícita con `ConfirmDialog`.
- Los selectores de estado muestran siempre el estado que devuelve el servidor (por ejemplo, «En revisión» → «Aprobada» en tareas del dueño) y vuelven al valor actual mientras la petición está en curso.
- **Tablero Kanban:** el arrastre usa `vue-draggable-plus` (SortableJS) con un asa `.drag-handle` (solo el asa inicia el arrastre; `touch-action: none` y auto-scroll). Las columnas locales son optimistas; antes de arrastrar se guarda una foto. Si `/move` falla, primero se restaura la foto (la tarjeta vuelve a su sitio) y después se llama a `refreshTasks()` para mostrar lo que realmente quedó guardado: no asumas que un error significa que no se guardó nada. El selector de estado se mantiene siempre como alternativa sin arrastrar.
- **Privacidad de compañeros y miembros:** la interfaz nunca muestra el correo de compañeros, miembros, dueño, responsables ni autores de comentarios; solo se muestra el correo propio en `ProfileView`. Las respuestas de la API para esos datos traen únicamente `id` y `name`; no las amplíes con más campos sin pedirlo.
- **Roles en proyectos:** `ProjectResource.role` (`owner` | `member`) decide qué controles se muestran. `ProjectMembers` gestiona miembros (solo el dueño agrega/quita; el miembro lo ve en solo lectura) y refresca las tareas tras quitar a alguien porque quedan «Sin responsable» y conservan sus comentarios. `KanbanBoard` recibe `project` y usa `useAuthStore`: el dueño mueve y gestiona todo; el miembro solo puede mover sus propias tareas no aprobadas (el resto no tiene asa ni selector y muestra el estado estático); el selector del miembro excluye «Aprobada» con `MEMBER_TASK_STATUSES`.
- **Asignación:** `TaskFormModal` recibe `project`; el responsable es un `<select>` con el dueño (`nombre (tú)`) y los miembros actuales (solo nombres, nunca correos), con placeholder «Sin responsable — elige uno» al editar una tarea sin responsable. Envía `assignee_id` (o `null` si queda vacío) y `comment` solo cuando la devolución lo exige.
- **Aprobación y devolución:** el dueño ve «Aprobar» y «Devolver…» en tareas de miembros en `in_review`. Devolver a `in_progress` una tarea de miembro desde `in_review` exige comentario: `ReturnTaskDialog` (botón, selector y arrastre; validación de vacío/espacios, máx. 1000, foco inicial en el textarea) o el campo dinámico «Comentario de devolución» de `TaskFormModal`. Cancelar restaura la foto del arrastre y no envía peticiones; si falla, se restaura la tarjeta, se llama a `refreshTasks()` y se muestra el error. Las tarjetas muestran el comentario de devolución más reciente con su autor.
- **Selector de estado:** llamar a `/move` sin `position` (añade al final del carril) y sustituir las tareas con el tablero devuelto; mostrar errores por tarjeta. No usar `PATCH /tasks/{task}` para cambiar el estado (queda para el modal de edición del dueño).
- Formularios: `<label>` asociado a cada campo, atributos `autocomplete` correctos, `aria-invalid` y `aria-describedby` en campos con error, errores junto al campo, resumen con `role="alert"`, botón deshabilitado mientras envía y foco visible.
- Responsive desde 320 px (sin scroll horizontal), contraste suficiente y respeto por `prefers-reduced-motion`.
- Usar componentes semánticos (`<header>`, `<main>`, `<nav>`, `<section>`, `<form>`) y un solo `<h1>` por vista.

## Verificación

- `npm run build` es obligatorio antes de dar por terminado un cambio; debe compilar sin errores.
- Probar en el navegador real con backend y frontend arrancados: consola sin errores JS no esperados, peticiones con los códigos previstos, estados de carga/error, recarga con sesión mantenida y rutas protegidas redirigiendo. Revisar también el ancho móvil.
- No hay runner de tests de frontend configurado; si se añade, documentarlo. El contrato de la API se valida con los tests del backend.
- Al entregar, explicar los conceptos de Vue nuevos que se hayan usado (reactividad, `v-model`, props/emits, Pinia, guards, ciclo de vida) y cómo se conectan vista ↔ store ↔ servicio ↔ API.
