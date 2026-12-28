# ProjectDeck

Gestor de proyectos con tablero Kanban (**Por hacer**, **En proceso**, **Listas**) para proyectos personales o de equipos pequeños.

Esta es la **fase 1: estructura base**. Deja listas la API, la base de datos y la comunicación con el frontend. Todavía **no** incluye login, registro, CRUD, tablero Kanban ni Google.

## Stack

| Parte | Tecnología |
|---|---|
| Backend | Laravel 13.49 (PHP 8.4), Sanctum 4.5, MySQL 8.0 |
| Frontend | Vue 3.5, Vite 8, Vue Router 4, Pinia 4, axios 1.x (JavaScript) |
| Tipografías | Bricolage Grotesque y JetBrains Mono (instaladas localmente con Fontsource) |

## Estructura

```text
ProjectDeck/
├── backend/
│   └── api/                     API Laravel
│       ├── app/Models/User.php  Usa HasApiTokens
│       ├── bootstrap/app.php    statefulApi() de Sanctum
│       ├── config/cors.php      CORS con credenciales para el frontend
│       ├── config/sanctum.php
│       ├── routes/api.php       GET /api/health
│       ├── .env.example         MySQL + Sanctum + CORS (sin contraseña)
│       └── database/migrations/ users, cache, jobs, personal_access_tokens
├── frontend/
│   ├── src/
│   │   ├── components/          BrandMark, BoardColumn, TaskCard, HealthCard
│   │   ├── views/               HomeView (vista inicial)
│   │   ├── stores/              health.js (Pinia)
│   │   ├── services/            api.js (axios), health.js
│   │   ├── router/              index.js
│   │   ├── App.vue
│   │   └── main.js
│   ├── .env.example             VITE_API_URL=http://localhost:8000/api
│   └── vite.config.js           Puerto fijo 5173
├── .gitignore
└── README.md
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

Abre <http://localhost:5173>. La vista inicial llama a `GET /api/health` y muestra el resultado: estado de la API, estado de MySQL, código HTTP y el JSON recibido.

> **Importante:** usa `http://localhost` (no `127.0.0.1`) tanto en el navegador como en `VITE_API_URL`, para que el origen coincida con CORS y las cookies de sesión viajen entre puertos. Si cambias de puerto u origen, actualiza `FRONTEND_URL` y `SANCTUM_STATEFUL_DOMAINS` en el backend y `VITE_API_URL` en el frontend; después ejecuta `php artisan config:clear` y reinicia Vite.

## Endpoint `GET /api/health`

Cuando la API y MySQL responden (HTTP 200):

```json
{
  "status": "ok",
  "service": "ProjectDeck API",
  "timestamp": "2026-12-28T23:08:10+00:00",
  "database": {
    "connected": true,
    "name": "projectdeck",
    "message": "Conexión a MySQL establecida."
  }
}
```

Si la API responde pero MySQL no (HTTP 503):

```json
{
  "status": "error",
  "service": "ProjectDeck API",
  "timestamp": "2026-12-28T23:06:34+00:00",
  "database": {
    "connected": false,
    "name": "projectdeck",
    "message": "No se pudo conectar a MySQL."
  }
}
```

El detalle técnico del fallo queda en `backend/api/storage/logs/laravel.log`, no en la respuesta.

## Autenticación SPA: lo que ya está preparado

No hay pantallas ni rutas de login todavía, pero la base para Sanctum con cookies está configurada:

- `php artisan install:api` instaló **Laravel Sanctum 4.5** y publicó `routes/api.php`.
- `app/Models/User.php` incluye el trait `HasApiTokens`.
- `bootstrap/app.php` activa `$middleware->statefulApi()` para que las peticiones del frontend local usen sesión y CSRF.
- `SANCTUM_STATEFUL_DOMAINS=localhost:5173,localhost:8000,127.0.0.1:5173,127.0.0.1:8000`.
- `config/cors.php`: `allowed_origins` toma `FRONTEND_URL` (`http://localhost:5173`), `supports_credentials` es `true` y cubre `api/*` y `sanctum/csrf-cookie`.
- `GET /sanctum/csrf-cookie` ya responde `204` y entrega las cookies `XSRF-TOKEN` y `projectdeck-session`.
- `frontend/src/services/api.js` es el cliente axios con `withCredentials: true`, `withXSRFToken: true`, `xsrfCookieName: 'XSRF-TOKEN'` y `xsrfHeaderName: 'X-XSRF-TOKEN'`.

Notas:

- `SESSION_DRIVER=file` se eligió para que `/api/health` y `/sanctum/csrf-cookie` sigan funcionando aunque MySQL todavía no esté conectado. La tabla `sessions` ya se crea en las migraciones, por si prefieres cambiar a `SESSION_DRIVER=database` más adelante.
- `CACHE_STORE` y `QUEUE_CONNECTION` siguen en `database` (valor por defecto de Laravel); una vez corridas las migraciones funcionan con normalidad.

## Comandos útiles

Backend:

```powershell
php artisan route:list      # rutas registradas
php artisan migrate         # crea las tablas
php artisan config:clear    # limpia caché de configuración tras editar .env
php artisan test            # tests de Laravel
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
- **Errores de CORS o cookies:** confirma que abres la app en `http://localhost:5173`, que la API está en `http://localhost:8000` y ejecuta `php artisan config:clear` después de tocar `.env`.
- **Puerto ocupado:** Vite usa el puerto `5173` con `strictPort: true`. Libera el puerto o cámbialo en `vite.config.js` junto con `FRONTEND_URL` y `SANCTUM_STATEFUL_DOMAINS`.
