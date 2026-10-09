# Despliegue en Laravel Forge (DigitalOcean)

## Servidor

- Servidor de aplicación en Forge sobre DigitalOcean con PHP 8.3+, PostgreSQL y Redis.
- Extensiones PHP necesarias: `imagick`, `redis`, `pgsql` (además de `pcntl`/`posix` para Horizon, incluidas por defecto).
- Node 22 para compilar los assets.

## Deploy script

```bash
cd /home/forge/<sitio>
git pull origin $FORGE_SITE_BRANCH

composer install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build

php artisan migrate --force
php artisan optimize
php artisan horizon:terminate
```

`horizon:terminate` hace que el daemon reinicie Horizon con el código nuevo.

## Procesos

- **Daemon**: `php artisan horizon` (Forge lo reinicia si se cae).
- **Scheduler**: activarlo en Forge (`php artisan schedule:run` cada minuto). Ejecuta `horizon:snapshot` cada cinco minutos y `photos:requeue-stuck` cada diez.

## Variables de entorno de producción

```dotenv
APP_ENV=production
APP_DEBUG=false

DB_CONNECTION=pgsql
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis
REDIS_CLIENT=phpredis

FILESYSTEM_DISK=spaces
DO_SPACES_KEY=
DO_SPACES_SECRET=
DO_SPACES_REGION=nyc3
DO_SPACES_BUCKET=
DO_SPACES_ENDPOINT=https://nyc3.digitaloceanspaces.com
DO_SPACES_URL=

# Solo para Rekognition
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=us-east-1
AWS_REKOGNITION_COLLECTION=photo-speed
```

Las credenciales de Spaces (`DO_SPACES_*`) van separadas de las de AWS (`AWS_*`), que se reservan para Rekognition.
Rekognition no puede leer de Spaces: las imágenes se envían como bytes (máx. 5 MB), redimensionadas antes con Intervention.
El usuario IAM de esas credenciales necesita los permisos de la sección «Rekognition», más abajo.
`AWS_REKOGNITION_COLLECTION` es el prefijo de las colecciones de caras: cada evento tiene la suya,
`{prefijo}-{APP_ENV}-event-{id}`, así que local y producción no se mezclan aunque usen la misma cuenta.

Si un job del pipeline se pierde o agota sus reintentos (Spaces o Rekognition no respondieron), la foto queda en
`uploaded`, en `processed` o lista sin sus caras (`faces_indexed_at` vacío). El scheduler corre `php artisan photos:requeue-stuck` cada 10 minutos y las vuelve a
encolar; también se puede lanzar a mano, con el slug de un evento o sin él.

Acceso a `/horizon` en producción: solo usuarios con el rol `admin`.

## Spaces: CORS

Si se suben archivos directamente desde el navegador (URLs prefirmadas), configura CORS en el bucket desde el panel de
DigitalOcean: origen = dominio de la app, métodos `GET`, `PUT`, `HEAD`, cabeceras `*`.

## Rekognition

Un usuario IAM propio para producción, distinto del de local, con una política solo de Rekognition: lectura de texto
(`DetectText`), caras (`DetectFaces`, `IndexFaces`, `SearchFaces`, `SearchFacesByImage`, `ListFaces`, `DeleteFaces`) y
colecciones (`CreateCollection`, `DeleteCollection`, `ListCollections`). Sus claves van en `AWS_ACCESS_KEY_ID` y
`AWS_SECRET_ACCESS_KEY`, con `AWS_DEFAULT_REGION=us-east-1`. Conviene una alerta de presupuesto en AWS Budgets.

Los vectores faciales los guarda Rekognition en una colección por evento (docs/ESPECIFICACION.md §5.1), así que no
hace falta `pgvector` en el servidor.
