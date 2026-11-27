# UTU Lab — Plataforma de proyectos del curso

Plataforma para que los alumnos suban sus proyectos (frontend + backend) y los ejecutemos del lado del servidor, cada uno aislado en su propio contenedor Docker.

## Pantallas

| Pantalla | URL | Quién |
|---|---|---|
| **Galería pública** | http://localhost:8080/ | Cualquiera. Escena 3D (Three.js + GSAP ScrollTrigger): un cohete por alumno; al hacer scroll cada cohete despega con fuego/humo y la cámara lo sigue. Clic en la tarjeta → abre el proyecto. |
| **Portal del alumno** | http://localhost:8080/portal | Alumno: login o **registro propio**, subir ZIP/RAR (FE + BE), deploy/stop/start, ver logs. |
| **Administración** | http://localhost:8080/admin | Docente: alta de alumnos, deploy/stop de cualquier proyecto, borrado. |

## Storage y cuotas

- Los archivos subidos van a **`STORAGE_HOST_PATH`** (por defecto `D:/utu-lab/storage`, ver `.env`).
- **Cuota: 10 GB por alumno** (constante `USER_QUOTA` en `api/public/index.php`). Se valida tras extraer el archivo; si supera, se borra y se rechaza.
- Máximo **2 GB por subida** (límites PHP en el Dockerfile).
- Formatos: **.zip** y **.rar** (RAR se extrae con `bsdtar`/libarchive).

## Arquitectura

```
┌────────────────────────────────────────────────────────────┐
│ Docker Desktop (Windows)                                   │
│                                                            │
│  utu-app        Apache+PHP con la plataforma (API + SPA)   │
│                 habla con el socket de Docker del host     │
│  utu-postgres   DB de la plataforma + DBs de alumnos       │
│  utu-mongo      DBs de alumnos (cuando piden mongo)        │
│                                                            │
│  utu-proy-1, utu-proy-2, …   un contenedor por proyecto:   │
│   - runtime php  → imagen php:8.2-apache  (puerto 8201+)   │
│   - runtime node → imagen node:20-alpine  (puerto 8201+)   │
└────────────────────────────────────────────────────────────┘
```

- Cada proyecto recibe un **puerto único** (8201, 8202, …) y corre en la red `utu-net`.
- Las DBs son **una por alumno** dentro del Postgres/Mongo compartido, con usuario y contraseña propios, inyectados como variables de entorno al contenedor del proyecto.

## Puesta en marcha (docente)

1. Requisito: **Docker Desktop** corriendo.
2. Copiar `.env.example` a `.env` y ajustar:
   - `ADMIN_PASSWORD` — contraseña del usuario `admin`.
   - `STORAGE_HOST_PATH` — ruta absoluta de `storage/` vista desde Windows (con barras `/`).
3. (Recomendado, una sola vez) pre-bajar las imágenes de runtime para que el primer deploy sea rápido:
   ```powershell
   docker pull php:8.2-apache; docker pull node:20-alpine
   ```
4. Levantar:
   ```powershell
   cd C:\Users\riktm\utu-lab
   docker compose up -d --build
   ```
5. Entrar a http://localhost:8080 → Portal del alumno → ingresar como `admin` / `admin123` → crear alumnos.

## Cómo trabaja el alumno

1. Ingresa a **/portal** con su usuario.
2. Sube un **.zip** de su proyecto que incluya un `utu.json` en la raíz:
   ```json
   { "nombre": "Mi App", "runtime": "php", "db": "none" }
   ```
3. Clic en **Deploy**. La plataforma asigna puerto, crea la DB si la pidió, y levanta su contenedor.
4. Su proyecto queda visible en la **galería pública** con su nombre.

### Convenciones del ZIP

**Runtime `php`** (imagen `php:8.2-apache`, puerto interno 80):
- La raíz del ZIP es el document root. `index.html` en la raíz, endpoints PHP donde quieras (ej. `api/hola.php`).
- **No zipear la carpeta proyecto completa con node_modules.**

**Runtime `node`** (imagen `node:20-alpine`, puerto interno 3000):
- Debe tener `package.json` con script `"start"`.
- El servidor debe escuchar en `process.env.PORT` (3000 dentro del contenedor).
- La plataforma corre `npm install --omit=dev && npm start` en cada deploy.

**Base de datos** (`"db": "postgres"` o `"mongo"` en `utu.json`):

| DB | Variables de entorno disponibles |
|---|---|
| postgres | `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` |
| mongo | `MONGO_URI`, `MONGO_DB` |

Cada deploy **recrea la DB desde cero** (DROP + CREATE). Ideal para clase; avisar a los alumnos.

Ejemplos completos en `ejemplos/demo-php` y `ejemplos/demo-node` (comprimir el *contenido* de la carpeta como .zip y subirlo).

## Desarrollo del frontend (sin rebuild de Docker)

```powershell
cd web
npm install
npm run dev     # http://localhost:5173, proxea /api a :8080
```

## Notas / límites conocidos (ideas para extender en clase)

- Los puertos de proyectos se publican en todas las interfaces: alumnos en la red del aula pueden abrir la galería usando la IP de la PC docente.
- Límites de CPU/RAM por contenedor: agregar `--memory=256m --cpus=0.5` al `docker run` en `api/public/index.php`.
- Red de los proyectos: hoy pueden llegar a internet (para `npm install`). Para cortarla: crear la red con `--internal` y servir FE estático desde la plataforma.
- Autenticación simple por token en tabla `sessions` (30 días). No hay CSRF/roles finos: es un entorno de aula, no producción.
