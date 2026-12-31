# Convenciones del backend (Laravel)

Lee primero el `AGENTS.md` de la raíz: sus reglas de trabajo aplican a todo el repo y no se repiten aquí. Este archivo solo cubre el backend en `backend/api/`.

## Entorno

- PHP 8.4, Laravel 13, Sanctum 4.5, MySQL 8 (base `projectdeck`) y PHPUnit 12.
- `phpunit.xml` ejecuta los tests con SQLite `:memory:` y `SESSION_DRIVER=array`. Los tests nunca deben apuntar a la base MySQL real.
- La verificación end-to-end (navegador, cookies, CSRF real) se hace contra MySQL con `php artisan serve` y la base migrada.

## Organización del código

- **Rutas:** `routes/api.php` (Laravel añade el prefijo `/api`; los nombres de ruta no lo repiten). `/sanctum/csrf-cookie` lo registra Sanctum.
- **Controladores:** `app/Http/Controllers/Api/`, delgados, con dependencias inyectadas. La lógica de dominio va en `app/Services/` o acciones; los modelos en `app/Models/`.
- **Validación:** siempre con Form Requests en `app/Http/Requests/` (autorización + reglas + `messages()`/`attributes()` cuando haga falta). No validar con `$request->validate()` en el controlador salvo casos triviales.
- **Respuestas:** usar API Resources (`app/Http/Resources/`) con la envoltura estándar `{ "data": ... }`. Los errores usan el formato JSON de Laravel (`message`, `errors`). JSON en `snake_case`.
- **Recursos anidados y permisos:** las rutas anidadas se registran con `->scoped()` (una tarea de otro proyecto da `404`) y se autorizan con Policies. Los `403` y `404` de la API se traducen al español en `bootstrap/app.php`; si un borrado es en cascada, se documenta en la migración y se prueba.
- **Orden del tablero:** cualquier operación que cree, cambie de estado, mueva o borre tareas pasa por `TaskBoard` (posiciones contiguas `0..n-1` por `proyecto + estado`, transacción con `lockForUpdate`). `TaskWorkflow` sigue siendo la única fuente de la regla de estados y de `approved_at`: incluye la matriz dueño/miembro (el miembro solo mueve sus tareas, nunca a `approved` ni desde `approved`; el dueño en tareas de miembros desde `in_review` solo aprueba, devuelve a `in_progress` con comentario obligatorio o reordena; `in_review → todo` prohibido). `PATCH .../move` acepta `position` opcional (sin ella, al final del carril) y `comment`; devuelve el tablero completo agrupado por carril y ordenado por `position`; no dupliques lógica de orden en los controladores.
- **Asignación y comentarios:** `StoreTaskRequest`/`UpdateTaskRequest` validan que `assignee_id` sea el dueño o un miembro actual (al crear, omitido o `null` asigna al dueño; al editar, `required`). Solo se guardan comentarios en `task_comments` cuando el dueño devuelve a `in_progress` una tarea de miembro desde `in_review` (comentario recortado, máx. 1000, obligatorio); un `comment` en cualquier otra transición se ignora. `Task::comments()` va del más antiguo al más reciente y `TaskCommentResource` expone `author` solo con `id` y `name`. `TaskPolicy::move` permite al dueño o al miembro responsable; `create/update/delete` son solo del dueño.
- **Compañeros y miembros (privacidad):** las respuestas de compañeros, miembros, dueño, responsables y autores de comentarios usan `id` y `name` (compañeros/miembros/dueño vía `CompanionResource`), **nunca el correo**; el correo propio solo sale en `UserResource` (`/api/user`). El alta/baja de compañeros y miembros y la limpieza de membresías/tareas (`assignee_id = null`) viven en `TeamService`; no las reimplementes en controladores. Los límites de intentos (`register`, `companions`) se definen en `AppServiceProvider`.
- **Cambios de esquema:** siempre en una migración nueva; no editar migraciones ya ejecutadas.
- **Textos:** los archivos de idioma viven en `lang/es/`. Los nombres de clases, columnas y variables van en inglés; los mensajes visibles al usuario, en español.

## Autenticación y seguridad

- Sanctum en modo SPA con cookies de sesión: `$middleware->statefulApi()` ya está activo en `bootstrap/app.php`. No usar tokens Bearer para la SPA ni devolver tokens en las respuestas.
- Rutas privadas con `auth:sanctum`. Al autenticar, regenerar la sesión; al cerrar sesión, hacer logout del guard `web`, invalidar la sesión y regenerar el token CSRF.
- **Acceso con Google (Socialite):** rutas `GET /auth/google` y `GET /auth/google/callback` en `routes/web.php` (no `/api`) para conservar la sesión web y el `state` OAuth; el login final usa `Auth::guard('web')->login()` + `session()->regenerate()`, la misma sesión que reconoce Sanctum SPA. `GoogleAccountService` crea usuarios nuevos con `password = null`, `google_id`, `email_verified_at` y `friend_code` con `FriendCodeGenerator`; exige correo verificado; **no vincula automáticamente** cuentas existentes por correo (opción A): si el correo ya existe con contraseña → error `email_exists`, si ya tiene otro `google_id` → `account_conflict`. Errores al login de la SPA con `?google_error=<código>` en español; detalles técnicos solo al log. No guardar tokens de Google ni exponer `google_id`/contraseña. Credenciales solo en `.env` (`GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`); tests con `Socialite::fake()` o URL offline, nunca llamando a Google.
- CSRF obligatorio en POST/PUT/PATCH/DELETE de peticiones stateful (el frontend obtiene la cookie con `GET /sanctum/csrf-cookie`). PHPUnit desactiva la verificación CSRF por estar en tests; no desactivarla en la aplicación.
- Límite de intentos con `RateLimiter`. **Login:** 5 intentos fallidos por minuto por correo + IP (clave `login|correo|ip`), se limpia al acertar. **Registro:** 5 peticiones por minuto por IP mediante el limitador nombrado `register` (`throttle:register`), que cuenta todas las peticiones. Al superar cualquiera de los dos, responder `429` con mensaje en español y cabecera `Retry-After`.
- Validación: correos normalizados a minúsculas antes de validar y guardar; contraseñas con mínimo 8 caracteres y confirmación (`confirmed`); usar las reglas de Laravel y mensajes en español. El registro debe comprobar unicidad de correo.
- Nunca devolver contraseñas, `remember_token` ni tokens en JSON (usar `$hidden` y Resources). En login no revelar si el correo existe: mensaje genérico de credenciales.
- CORS y dominios stateful: `config/cors.php`, `FRONTEND_URL` y `SANCTUM_STATEFUL_DOMAINS`. Si cambia un origen o puerto, actualizar backend, frontend y `README.md`.
- `GET /api/health` debe seguir siendo público y devolver JSON de diagnóstico aunque MySQL falle; no exponer excepciones en respuestas (se registran en `storage/logs/laravel.log`).
- Autorización: cuando existan recursos con dueño o miembros (fases posteriores), usar Policies o comprobaciones centralizadas; nunca confiar en datos del frontend para permisos.

## Convenciones de código

- Seguir el estilo existente: tipos en parámetros y retornos, atributos de Eloquent (`#[Fillable]`, `#[Hidden]`) como en `User`, constructores promocionados cuando aporten claridad.
- Formato con Laravel Pint: `vendor/bin/pint` antes de cerrar una tarea (o `vendor/bin/pint --test` para comprobar).
- Sin lógica de negocio en rutas closure salvo endpoints de diagnóstico simples.
- Mantener el contrato de la API estable: si cambia la forma de una respuesta o un código de estado, actualizar frontend, `README.md` y tests a la vez.

## Pruebas (PHPUnit)

- Tests basados en clases (no Pest): Feature en `tests/Feature/`, unitarios en `tests/Unit/`. Usar `RefreshDatabase` y factories.
- Para probar la sesión SPA real, incluir las cabeceras `Origin` y `Referer` de `http://localhost:5173` en las peticiones: Sanctum solo aplica sesión y cookies a peticiones stateful.
- Cada flujo debe cubrir el camino correcto y los errores: `201`/`200`/`204`, validación `422` con mensajes en español, credenciales incorrectas, `401` para invitados, `429` por límite de intentos, estructura JSON y estado de la base de datos (contraseña hasheada, código único, etc.).
- Cuando un test encadene peticiones con sesión (login → `/api/user` → logout → `/api/user`), llama a `Auth::forgetGuards()` entre petición y petición. PHPUnit reutiliza la app y los guards cachean el usuario resuelto (estado y `wasRecentlyCreated`), algo que no ocurre en HTTP real, donde cada petición arranca de cero.
- Ejecutar `php artisan test` antes de dar una tarea por terminada y reportar el resultado.

## Entorno y credenciales

- `.env` es local y no se versiona; `.env.example` debe incluir cualquier clave nueva (sin secretos). No escribir contraseñas reales en docs, código, tests ni commits.
- Si falta la contraseña de MySQL o la base no está disponible, decirlo y dejar la verificación pendiente; no sustituir la prueba real contra MySQL por SQLite sin avisar.
- Tras cambiar `.env`, ejecutar `php artisan config:clear`.
