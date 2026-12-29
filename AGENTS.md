# ProjectDeck — guía para agentes

## Qué es

ProjectDeck es un gestor de proyectos con tablero Kanban para proyectos personales y equipos pequeños. Es un proyecto de portafolio y su dueño está aprendiendo Vue.

El producto se construye por fases (ver `docs/PLAN.md`). El estado actual, lo pendiente y las decisiones tomadas viven en `docs/PROGRESO.md`.

## Stack

- **Backend** (`backend/api/`): Laravel 13, PHP 8.4, Sanctum 4.5 en modo SPA (cookies de sesión) y MySQL 8.
- **Frontend** (`frontend/`): Vue 3 con Vite (JavaScript, sin TypeScript), Vue Router 4, Pinia 4 y axios.
- **Documentación**: `README.md` (puesta en marcha), `docs/PLAN.md` (fases y reglas de negocio) y `docs/PROGRESO.md` (avance).

## Estructura

```text
ProjectDeck/
├── AGENTS.md                 Este archivo: reglas generales
├── opencode.json             Configuración de OpenCode (instrucciones por carpeta)
├── README.md                 Cómo levantar el proyecto
├── docs/
│   ├── PLAN.md               Fases y reglas de negocio
│   └── PROGRESO.md           Hecho, pendiente y decisiones
├── backend/api/              API Laravel (ver backend/api/AGENTS.md)
└── frontend/                 SPA Vue (ver frontend/AGENTS.md)
```

## Comandos

Backend (desde `backend/api/`):

```powershell
php artisan serve          # API en http://localhost:8000
php artisan test           # tests PHPUnit (SQLite en memoria, no MySQL)
php artisan migrate        # aplica migraciones a la base projectdeck
php artisan route:list     # rutas registradas
php artisan config:clear   # tras cambiar .env
vendor/bin/pint            # formato de código PHP
```

Frontend (desde `frontend/`):

```powershell
npm install
npm run dev                # SPA en http://localhost:5173 (puerto fijo)
npm run build              # build de producción
```

Para probar de verdad hacen falta los dos servidores a la vez y MySQL en marcha con la base `projectdeck` migrada. Usa `http://localhost` (no `127.0.0.1`) en ambos para que coincidan CORS y cookies.

## Reglas de trabajo

1. **Explica lo que haces.** El dueño está aprendiendo Vue. Al terminar una tarea, explica en español qué archivos principales creaste o cambiaste, cómo se conectan entre sí y por qué tomaste cada decisión. Cuando aparezcan conceptos de Vue (reactividad, `v-model`, props y emits, Pinia, guards, ciclo de vida, etc.), explícalos con palabras sencillas.
2. **No avances de fase sin que lo pida.** Implementa solo la fase solicitada de `docs/PLAN.md`; no adelantes funcionalidades de fases posteriores ni cambies reglas de negocio por iniciativa propia.
3. **Prueba antes de dar algo por terminado.** Ejecuta las pruebas y verificaciones que correspondan (tests del backend, build del frontend, prueba real en navegador cuando aplique). Sé honesto: si algo no se pudo verificar, dilo claramente.
4. **Actualiza `docs/PROGRESO.md` al final de cada tarea.** Registra qué se hizo, qué queda pendiente y qué decisiones se tomaron. El avance del proyecto va ahí, no en la interfaz.
5. **La interfaz es para el portafolio.** No muestres etiquetas de fase, números de fase ni notas internas de desarrollo en la UI. El copy visible debe hablar del producto, en español y en sentence case.
6. **Idioma.** Documentación, interfaz, mensajes y explicaciones en español; identificadores de código en inglés.
7. **Credenciales y secretos.** No inventes contraseñas ni las escribas en código, docs o commits. Los `.env` reales no se versionan ni se muestran; `.env.example` debe reflejar las claves necesarias sin valores secretos. Si falta una credencial para verificar algo, pídesela al dueño o déjala pendiente y documentada.
8. **Alcance del repo.** No instales dependencias ni herramientas que no hagan falta para la tarea. No borres trabajo existente sin revisarlo antes.
9. **Commits.** Cuando se pida un commit, usa mensajes claros en español (Conventional Commits: `docs:`, `feat:`, `fix:`, `test:`, `chore:`) y no incluyas archivos ignorados (`.env`, `vendor`, `node_modules`, `dist`).

## Dónde mirar

- `docs/PLAN.md`: fases y reglas de negocio (fuente de verdad del producto).
- `docs/PROGRESO.md`: estado actual y decisiones.
- `backend/api/AGENTS.md`: convenciones del backend.
- `frontend/AGENTS.md`: convenciones del frontend.
