# Despliegue en Laravel Forge (DigitalOcean)

Guía de la tarea 1.20, en el orden en que se hace. Las casillas son para ir marcando en la 1.20b. Al final de cada cambio
del `.env` se corre `php artisan app:preflight --connect` en el servidor: revisa que no falte nada y prueba la base,
Redis y los dos buckets.

Costo de referencia al mes: Forge USD 19, droplet USD 24, Spaces USD 5 (250 GB y 1 TB de salida,
para los dos buckets), Resend USD 0 a 20 (sección 5). Rekognition se paga por uso.

## 1. Servidor

- [ ] En Forge, conectar DigitalOcean y crear un **App Server**:
    - Región **NYC3**, la misma de Spaces.
    - 4 GB de RAM y 2 vCPU (Basic, unos USD 24 al mes).
    - PHP 8.4, PostgreSQL 17 (la misma versión de local) y Redis.
- [ ] Revisar que PHP tenga `imagick`, `redis` y `pgsql`: `php -m | grep -E 'imagick|redis|pgsql'`. Si falta imagick:
      `sudo apt install php8.4-imagick` y reiniciar PHP-FPM desde Forge.
- [ ] En **Server → PHP**:
    - **Max File Upload Size**: 25 MB. Forge cambia `upload_max_filesize`, `post_max_size` y el `client_max_body_size` de
      nginx a la vez. El selfie llega del celular sin reducir, hasta 20 MB (`Selfie::MAX_KB`). Las fotos no pasan por
      PHP: van directo a Spaces.
    - **Max Execution Time**: 60 s. «Borrar mis datos» busca la cara en cada evento dentro del request (1.11d).
- [ ] Activar el **Monitoring** de DigitalOcean en el droplet (gratis) y crear alertas por correo:
    - CPU por encima del 90% durante 10 minutos;
    - memoria por encima del 90%;
    - disco por encima del 80%.

## 2. Sitio

- [ ] Crear el sitio con el dominio. Conectar el repositorio de GitHub, rama `main`.
- [ ] Crear la base `photo_speed` desde Forge (**Database**), con su usuario.
- [ ] **SSL**: certificado de Let's Encrypt, después de apuntar el DNS del dominio a la IP del droplet.
- [ ] Script de despliegue:

```bash
cd $FORGE_SITE_PATH
git pull origin $FORGE_SITE_BRANCH

$FORGE_COMPOSER install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build

$FORGE_PHP artisan migrate --force
$FORGE_PHP artisan optimize
$FORGE_PHP artisan horizon:terminate
```

`npm run build` necesita PHP y las dependencias de Composer: Wayfinder genera las rutas de TypeScript desde Laravel.
`horizon:terminate` hace que el daemon reinicie Horizon con el código nuevo.

- [ ] **Daemon**: `php artisan horizon` en el directorio del sitio, usuario `forge`. Forge lo reinicia si se cae.
- [ ] **Scheduler**: `php artisan schedule:run` cada minuto. Corre:

| Comando                                | Cuándo        | Para qué                                                    |
| -------------------------------------- | ------------- | ----------------------------------------------------------- |
| `horizon:snapshot`                     | cada 5 min    | métricas de Horizon                                         |
| `photos:requeue-stuck`                 | cada 10 min   | fotos que un job perdido dejó a medio pipeline (§5)         |
| `payments:reconcile`                   | cada 10 min   | pagos cuyo aviso de Wompi no llegó (§9)                     |
| `sales:settle`                         | cada 10 min   | paquetes por repartir y ventas sin registrar (§3.3)         |
| `orders:expire`, `ledger:release`      | cada hora     | órdenes sin pagar (§9) y saldos que cumplieron su retención |
| `backup:clean`, `backup:run --only-db` | 01:30 y 02:00 | respaldo de la base (sección 6)                             |
| `faces:delete-expired`                 | 03:00         | datos faciales vencidos (§6)                                |
| `uploads:prune`                        | 04:30         | originales y portadas que nunca se confirmaron (§5)         |
| `backup:monitor`                       | 08:00         | aviso si el último respaldo tiene más de un día             |
| `model:prune`                          | diario        | enlaces para entrar sin contraseña ya vencidos              |

- [ ] Crear la cuenta de admin: `php artisan app:make-admin correo@dominio` (la cuenta se registra antes en la web).

## 3. Variables de entorno

```dotenv
APP_NAME=PhotoSpeed
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<dominio>

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=info

DB_CONNECTION=pgsql
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis
REDIS_CLIENT=phpredis

# Fotos y portadas
PHOTOSPEED_MEDIA_DISK=spaces
DO_SPACES_KEY=
DO_SPACES_SECRET=
DO_SPACES_REGION=nyc3
DO_SPACES_BUCKET=
DO_SPACES_ENDPOINT=https://nyc3.digitaloceanspaces.com
DO_SPACES_URL=https://<bucket>.nyc3.cdn.digitaloceanspaces.com

# Solo Rekognition
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=us-east-1
AWS_REKOGNITION_COLLECTION=photo-speed

# Correo (Resend por SMTP)
MAIL_MAILER=smtp
MAIL_HOST=smtp.resend.com
MAIL_PORT=587
MAIL_USERNAME=resend
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=hola@<dominio>
MAIL_FROM_NAME="${APP_NAME}"

# Pagos
PHOTOSPEED_PAYMENT_GATEWAY=wompi
WOMPI_PUBLIC_KEY=
WOMPI_PRIVATE_KEY=
WOMPI_EVENTS_SECRET=
WOMPI_INTEGRITY_SECRET=

# Protección contra bots (Cloudflare Turnstile, sección 11)
TURNSTILE_SITE_KEY=
TURNSTILE_SECRET_KEY=

# Responsable de los datos (páginas legales)
PHOTOSPEED_LEGAL_NAME=
PHOTOSPEED_LEGAL_DOCUMENT=
PHOTOSPEED_LEGAL_ADDRESS=
PHOTOSPEED_LEGAL_EMAIL=
PHOTOSPEED_LEGAL_PHONE=

# Avisos y respaldos
PHOTOSPEED_ALERTS_EMAIL=
BACKUP_SPACES_BUCKET=
BACKUP_SPACES_KEY=
BACKUP_SPACES_SECRET=
BACKUP_ARCHIVE_PASSWORD=

HORIZON_IMAGES_PROCESSES=4
```

`APP_KEY` lo genera Forge. No se cambia nunca después de abrir: con él se cifran las cuentas de pago de los fotógrafos
y los organizadores.

## 4. Spaces

- [ ] Bucket de **fotos** (`DO_SPACES_BUCKET`), privado, con la **CDN** activada. `DO_SPACES_URL` es la URL de la CDN.
      Los originales son privados y se sirven con URLs firmadas. Las versiones públicas se suben públicas, y la CDN las
      sirve.
- [ ] **CORS** del bucket de fotos: origen `https://<dominio>`, métodos `GET`, `PUT` y `HEAD`, cabeceras `*`. El navegador
      sube las fotos y las portadas directo con URLs prefirmadas.
- [ ] Bucket de **respaldos** (`BACKUP_SPACES_BUCKET`): privado, sin CDN.
- [ ] Dos llaves de acceso con **acceso limitado**, una por bucket. La de respaldos va en `BACKUP_SPACES_KEY` y
      `BACKUP_SPACES_SECRET`. Sin ellas, el respaldo usa la llave de las fotos.

Los originales subidos que nunca se confirman (el fotógrafo cerró la pestaña o se quedó sin cupo) los borra
`uploads:prune` después de un día. Una regla de ciclo de vida de Spaces no sirve: filtra por prefijo, y los
confirmados comparten el suyo.

## 5. Correo (Resend)

Los correos (verificación de la cuenta, enlaces para entrar a «Mis compras», compras listas, devoluciones, avisos al
admin) salen por SMTP con el mailer `smtp` de Laravel, sin paquetes extra. Cambiar de proveedor es cambiar el `.env`.

Resend envía a cualquier dirección desde que el dominio queda verificado: no hay sandbox ni revisión manual. El plan
gratis tiene un tope de 100 correos al día (3.000 al mes); el día de un evento lo pasan los enlaces de «Mis compras» y
las compras. **Antes de abrir las ventas, pasar al plan Pro** (USD 20 al mes, 50.000 correos, sin tope diario). Revisar
los valores en resend.com/pricing.

- [ ] **Verificar el dominio**: Resend → **Domains** → **Add Domain**, con el dominio. Resend muestra los registros
      para el DNS: un **MX** y un **TXT** (SPF) en el subdominio `send`, y un **TXT** de DKIM en `resend._domainkey`.
      Agregarlos y pulsar **Verify DNS Records**. El dominio pasa a **Verified** cuando el DNS se propaga (minutos u
      horas).
- [ ] **DMARC**: en el DNS, un registro TXT `_dmarc` con `v=DMARC1; p=none; rua=mailto:<PHOTOSPEED_ALERTS_EMAIL>`.
- [ ] **Llave**: Resend → **API Keys** → **Create API Key**, con permiso **Sending access** y solo para el dominio. Se
      muestra **una sola vez**: va en `MAIL_PASSWORD`. El usuario es siempre `resend`.
- [ ] Probar: registrar una cuenta en el sitio y revisar que llegue el correo de verificación. En Resend → **Emails**
      se ve cada correo enviado, si se entregó o rebotó: sirve cuando un comprador dice que no le llegó el enlace.

## 6. Respaldos

La base se respalda cada noche desde la aplicación (spatie/laravel-backup, `config/backup.php`). Los respaldos de
Forge no vienen en el plan de USD 19.

- Se guarda solo la base: un `pg_dump` comprimido, dentro de un zip cifrado con AES-256 con `BACKUP_ARCHIVE_PASSWORD`. El
  código está en GitHub y las fotos en Spaces, que guarda varias copias.
- Se guardan:
    - los de las últimas 2 semanas;
    - uno por semana durante 2 meses;
    - uno por mes durante 6 meses.
- Los datos borrados (una cuenta, un pago) siguen en los respaldos hasta que estos vencen. Hay que confirmarlo con el
  abogado al revisar la política de datos.
- Si un respaldo falla, o el último tiene más de un día, llega un correo a `PHOTOSPEED_ALERTS_EMAIL`. Un respaldo que
  sale bien no avisa.
- **La contraseña se guarda también fuera del servidor**, en un gestor de contraseñas: sin ella el respaldo no se abre.

- [ ] Correr el primer respaldo a mano: `php artisan backup:run --only-db`, y verlo con `php artisan backup:list`.
- [ ] **Probar una restauración**. Un respaldo que nunca se restauró no es garantía:

```bash
# 1. Descargar el zip más reciente del bucket de respaldos (panel de DigitalOcean) al servidor.
# 2. Abrirlo. unzip no abre zips con AES: se usa 7z (sudo apt install p7zip-full).
7z x 2026-10-20-02-00-00.zip          # pide la contraseña; el dump se llama postgresql-{DB_DATABASE}.sql.gz
# 3. Restaurarlo en una base nueva, sin tocar la de producción.
createdb -h 127.0.0.1 -U forge photo_speed_restore
gunzip -c db-dumps/postgresql-photo_speed.sql.gz | psql -h 127.0.0.1 -U forge photo_speed_restore
# 4. Revisar que estén las tablas y los datos, y borrarla.
psql -h 127.0.0.1 -U forge photo_speed_restore -c 'select count(*) from orders'
dropdb -h 127.0.0.1 -U forge photo_speed_restore
```

En una restauración real se para el sitio (`php artisan down`), se restaura en `photo_speed` vacía y se vuelve a
abrir (`php artisan up`).

Opcional: los **backups del droplet** de DigitalOcean (semanales, el 20% del precio del droplet: unos USD 4,80) levantan
el servidor completo más rápido. No son necesarios, porque el servidor se puede rehacer con esta guía, pero conviene
activarlos cuando empiecen las ventas.

## 7. Avisos y monitoreo

- [ ] `PHOTOSPEED_ALERTS_EMAIL` recibe:
    - cada `critical` del log (un pago que hay que devolver a mano, un retracto que falló, un paquete repartido sin
      fotos), como mucho uno igual cada 10 minutos. Todos quedan en `storage/logs`;
    - las colas de Horizon que esperan de más: más de 60 s la cola `default` y más de 10 minutos la de imágenes;
    - los respaldos que fallan.
- [ ] Un monitor externo de disponibilidad que revise `https://<dominio>/up` cada 5 minutos y avise por correo, por
      ejemplo UptimeRobot (gratis). `/up` responde 200 si la aplicación arranca.
- [ ] `/horizon` (solo admins): colas, jobs fallidos y métricas.

## 8. Wompi

- [ ] Abrir la cuenta de comercio y confirmar la tarifa del contrato (`photospeed.gateway_fee`).
- [ ] Empezar con las llaves de **prueba** (`pub_test_`, `prv_test_`). `app:preflight` las muestra como aviso.
- [ ] En el dashboard de Wompi, registrar la URL de eventos `https://<dominio>/webhooks/pagos`, una por ambiente (prueba
      y producción).
- [ ] Prueba del pago doble: pagar la misma orden en dos pestañas. El segundo pago aparece en **Finanzas →
      Devoluciones** y llega el correo de aviso. Al registrar la referencia de la devolución le llega el correo al
      comprador.
- [ ] Mientras se prueba, usar `AWS_REKOGNITION_COLLECTION=photo-speed-prueba`. Al borrar la base, los ids de los
      eventos vuelven a empezar, y un evento nuevo no puede caer en la colección de caras de uno de prueba.
- [ ] Antes de abrir, borrar los datos de prueba. `migrate:fresh` está bloqueado en producción
      (`DB::prohibitDestructiveCommands`), así que se hace a mano:
    1. `php artisan down`.
    2. En Forge, borrar la base y crearla de nuevo con el mismo nombre y usuario, y correr `php artisan migrate --force`.
    3. `php artisan horizon:clear` y `php artisan cache:clear`.
    4. Borrar la carpeta `events/` del bucket de fotos y los respaldos de prueba.
    5. Borrar las colecciones de prueba, desde un computador con la CLI de AWS: `aws rekognition list-collections`, y después
       `aws rekognition delete-collection --collection-id <id>` para cada una que empiece por `photo-speed-prueba`.
    6. Poner `AWS_REKOGNITION_COLLECTION=photo-speed` y las llaves de producción de Wompi.
    7. `php artisan app:preflight --connect`, `php artisan up` y crear de nuevo el admin.
- [ ] Un pago real con Nequi, otro con PSE y otro con tarjeta, y su devolución a mano.

## 9. AWS

- [ ] Un usuario IAM propio para producción, distinto del de local, con una política solo de Rekognition:
    - lectura de texto: `DetectText`;
    - caras: `DetectFaces`, `IndexFaces`, `SearchFaces`, `SearchFacesByImage`, `ListFaces` y `DeleteFaces`;
    - colecciones: `CreateCollection`, `DeleteCollection` y `ListCollections`.

    Sus claves van en `AWS_ACCESS_KEY_ID` y `AWS_SECRET_ACCESS_KEY`. Cada evento tiene su colección,
    `{prefijo}-{APP_ENV}-event-{id}`, así que local y producción no se mezclan aunque usen la misma cuenta.

- [ ] **Exclusión de los servicios de IA**. Sin ella, AWS puede guardar las imágenes que recibe Rekognition para
      mejorar sus servicios, y los textos legales dicen que no guarda ni usa los selfies. Es gratis y se hace una vez,
      entrando con el usuario raíz de la cuenta (el correo con que se creó):
    1. Buscar **AWS Organizations** en la consola → **Create an organization**. La cuenta queda como cuenta de
       administración; no cambia nada más. Si AWS pide verificar el correo, llega un enlace.
    2. En el menú de la izquierda, **Policies** → **AI services opt-out policies** → **Enable AI services opt-out
       policies**.
    3. **Create policy**. Nombre: `optout-todos`. En el editor JSON, reemplazar todo por:

        ```json
        {
            "services": {
                "default": {
                    "opt_out_policy": {
                        "@@assign": "optOut"
                    }
                }
            }
        }
        ```

        y **Create policy**.

    4. Abrir la política → pestaña **Targets** → **Attach** → marcar **Root** → **Attach policy**.
    5. Comprobar: **AWS accounts** → la cuenta → pestaña **Policies** → **AI services opt-out policies** → **View
       effective policy**. Tiene que decir `"default": {"opt_out_policy": "optOut"}`.
- [ ] En **Service Quotas → Amazon Rekognition**, revisar las llamadas por segundo de `DetectText`, `IndexFaces`,
      `SearchFaces` y `SearchFacesByImage`. Pedir más si las mediciones lo piden.
- [ ] Una alerta de presupuesto en AWS Budgets. Referencia: unos USD 0,004 por foto, con dorsales y caras.

Rekognition no lee de Spaces: las imágenes se mandan como bytes, de 5 MB como máximo, reducidas antes. Los vectores
faciales los guarda Rekognition, así que no hace falta `pgvector` en el servidor.

## 10. Workers de imágenes y mediciones

Cada foto pasa por `ProcessPhotoJob`, `DetectBibsJob` e `IndexFacesJob` en la cola `images`. Se estima 1 s de
procesador por foto. La meta es que el procesamiento vaya al ritmo de las subidas, con cada foto lista minutos después
de subirla.

- [ ] **Medir** con fotos reales (unos 3.000 px de lado largo, de 3 a 5 MB). Subir unas 200 fotos y mirar
      `/horizon` → **Metrics**: el tiempo de cada job y cuántos por minuto. Las fotos por hora que aguanta el servidor son unas
      3.600 × `HORIZON_IMAGES_PROCESSES` ÷ (segundos de los tres jobs).
- [ ] Medir «borrar mis datos» con muchos eventos con caras: tiene que terminar en menos de 60 s. Si no, bajar
      `EraseFaceData::CONCURRENCY` o pedir más llamadas por segundo a Rekognition.
- [ ] Medir la identificación por cara (`IdentifyBibsByFaceJob`) con un evento grande: la memoria del worker (en
      Horizon) y el tiempo.

**Para un evento grande**, de menos a más:

1. **Más procesos en el mismo servidor**: subir `HORIZON_IMAGES_PROCESSES` y desplegar. El procesamiento usa la CPU,
   así que más procesos que vCPU no ayuda mucho. Con 2 vCPU, el tope útil es de unos 3 o 4.
2. **Agrandar el droplet** para el evento: en DigitalOcean, _Resize_ solo de CPU y RAM. Se puede deshacer, y el sitio
   se apaga uno o dos minutos. Por ejemplo, 4 vCPU (unos USD 48 al mes, cobrados por hora), con
   `HORIZON_IMAGES_PROCESSES=6`.
3. **Un servidor de workers**: en Forge, un _Worker Server_ en la misma región. Se conecta a la base y a Redis del
   servidor principal por la red privada:
    - en el principal, abrir los puertos 5432 y 6379 solo para la IP privada del worker, en **Network**;
    - en el worker, crear el mismo sitio con su script de despliegue, sin `npm` ni `migrate`;
    - su `.env` es el mismo, con `DB_HOST` y `REDIS_HOST` en la IP privada del principal y su propio
      `HORIZON_IMAGES_PROCESSES`;
    - correr solo el daemon de Horizon, sin scheduler.

    Para apagarlo, se borra el servidor en Forge.

Si la cola de imágenes espera más de 10 minutos, llega el aviso de Horizon: es la señal para el paso 1 o el 2.

## 11. Cloudflare con proxy (protección contra bots)

Hasta la 1.22 el DNS iba en Cloudflare con la nube gris (solo DNS): los visitantes llegan directo al droplet, porque la
aplicación no confiaba en los proxies. Con el proxy (nube naranja) pasan antes por Cloudflare, que frena ataques y bots.
La aplicación ya está lista (tarea 1.22):

- Lee la IP del visitante de `X-Forwarded-For` y el esquema de `X-Forwarded-Proto`, solo si la conexión viene de los
  rangos de Cloudflare (`config/cloudflare.php`). Así los límites por IP ven a cada comprador, y nadie que entre directo
  al servidor puede hacerse pasar por otra IP.
- Pide **Turnstile** en el registro, la búsqueda por selfie, «borrar mis datos» y «entrar con correo» (no en el pago).
  Casi nadie lo ve: Cloudflare solo muestra la casilla si duda. Sin las dos llaves no se pide. Si Cloudflare no
  responde, el formulario pasa y queda un aviso en el log: una caída suya no frena las ventas.
- Los límites por IP aguantan un festival, con cientos de corredores detrás de la misma IP:

| Formulario          | Límite por hora                      |
| ------------------- | ------------------------------------ |
| Búsqueda por selfie | 100 por IP                           |
| «Borrar mis datos»  | 30 por IP                            |
| «Entrar con correo» | 5 por correo y 100 por IP            |
| Confirmar la orden  | 10 por cuenta; sin sesión, 60 por IP |
| Pagar               | 20 por cuenta; sin sesión, 60 por IP |

Se hace en este orden. Los pasos 2 a 4 van seguidos, en el mismo rato.

- [ ] **1. Turnstile**: Cloudflare → **Turnstile** → **Add widget**. Nombre `PhotoSpeed`, hostnames `photospeed.com.co`
      y `www.photospeed.com.co`, modo **Managed**. Copiar la **Site Key** en `TURNSTILE_SITE_KEY` y la **Secret Key**
      en `TURNSTILE_SECRET_KEY` (Forge → sitio → **Environment**), **Deploy now** (la configuración queda en caché)
      y correr `php artisan app:preflight --connect`. Probar a crear una cuenta y a buscar con un selfie. Funciona
      también con la nube gris.
- [ ] **2. Certificado de origen**: Cloudflare → **SSL/TLS** → **Origin Server** → **Create Certificate**: RSA, hostnames
      `*.photospeed.com.co` y `photospeed.com.co`, 15 años. La llave privada se muestra **una sola vez**. En Forge →
      sitio → **SSL**, instalarlo como certificado existente (el certificado y la llave privada), **sin activarlo
      todavía**: solo Cloudflare lo reconoce, y un navegador que llegue directo al servidor vería un error. No borrar
      el de Let's Encrypt: es el de la vuelta atrás (paso 8).
- [ ] **3. SSL/TLS**: modo **Full (strict)**: Cloudflare se conecta al servidor por HTTPS y revisa el certificado (el
      de Let's Encrypt también le sirve). **SSL/TLS → Edge Certificates**: **Always Use HTTPS** encendido.
- [ ] **4. El proxy**: Cloudflare → **DNS**, la nube naranja (**Proxied**) solo en `@` y `www`. Los MX y TXT (Resend,
      DKIM, DMARC, Email Routing) siguen en DNS only: el correo no pasa por el proxy. Enseguida, en Forge → sitio →
      **SSL**, activar el certificado de origen.
- [ ] **5. Seguridad** en Cloudflare:
    - **Bot Fight Mode apagado** (**Security → Bots**). En el plan gratis no se le puede quitar ninguna ruta, y puede
      bloquear los avisos de Wompi a `/webhooks/pagos`, que llegan de servidor a servidor, sin navegador. Turnstile ya
      cuida los formularios.
    - **Security Level**: Medium.
    - Una **regla personalizada del WAF** (**Security → WAF → Custom rules**), la primera de la lista, que nunca desafíe
      a Wompi ni al monitor de disponibilidad. Acción **Skip**, con todo lo que ofrezca saltar (las demás reglas, el
      Security Level, la revisión del navegador). Expresión:

        ```text
        (http.request.uri.path eq "/webhooks/pagos") or (http.request.uri.path eq "/up")
        ```

    - Opcional: una regla que bloquee los escáneres de WordPress y PHP, que llegan solos a cualquier sitio. La
      aplicación no tiene esas rutas. Acción **Block**:

        ```text
        (http.request.uri.path contains "/wp-") or (http.request.uri.path contains "xmlrpc") or (http.request.uri.path contains ".env")
        ```

- [ ] **6. Cerrar el servidor a todo lo que no sea Cloudflare**. La IP del droplet estuvo en el DNS público con la nube
      gris y queda en los históricos de DNS: quien la tenga puede saltarse Cloudflare y llegarle directo.
    - En Forge → servidor → **Network**, abrir los puertos 80 y 443 solo para cada rango de `config/cloudflare.php` (15
      de IPv4 y 7 de IPv6) y borrar las reglas de 80 y 443 abiertas a todos. El 22 (SSH) se deja como está: Forge
      entra por ahí.
    - Si el panel no acepta rangos, desde el servidor:

        ```bash
        for ip in $(curl -s https://www.cloudflare.com/ips-v4) $(curl -s https://www.cloudflare.com/ips-v6); do
            sudo ufw allow proto tcp from "$ip" to any port 80,443 comment cloudflare
        done
        sudo ufw status numbered   # y borrar las de 80 y 443 desde «Anywhere»: sudo ufw delete <número>
        ```

    - Para deshacerlo, si algo deja de llegar: volver a abrir el 80 y el 443 a todos (en **Network** o con
      `sudo ufw allow 80,443/tcp`). Si Cloudflare cambia sus rangos (avisa antes), se actualizan aquí y en
      `config/cloudflare.php`.

- [ ] **7. Revisar**:
    - El sitio abre y el candado muestra el certificado de Cloudflare, no el de origen.
    - `curl -sI https://photospeed.com.co | grep -iE '^(server|cf-ray)'` muestra `server: cloudflare` y un `cf-ray`.
    - Un pago en el sandbox de Wompi se confirma solo, sin esperar a `payments:reconcile`: el aviso llegó. En
      **Security → Events** no hay nada bloqueado en `/webhooks/pagos`.
    - UptimeRobot sigue en verde.
    - Los límites ven la IP real: buscar con un selfie desde el celular, con los datos móviles, y en el servidor
      `php artisan tinker --execute="echo App\Models\FaceConsent::latest('id')->value('ip');"`. Tiene que ser la IP
      del celular (la que muestra «cuál es mi IP» en el navegador), no una de Cloudflare (`104.16…`, `172.64…`,
      `162.158…`). El log de nginx sí muestra las de Cloudflare: nginx no lee esas cabeceras, la aplicación sí.
    - **Turnstile** → el widget: las visitas y los desafíos resueltos aparecen en sus estadísticas.
- **8. Emergencias**:
    - **Un ataque**: Cloudflare → **Overview** de la zona → **Under Attack Mode**. Desafía a cada visitante unos
      segundos antes de entrar. La regla del paso 5 deja pasar a Wompi; si aun así un aviso no llega,
      `payments:reconcile` confirma el pago en 10 minutos. Apagarlo cuando pase.
    - **Volver a la nube gris**, si el proxy rompe algo, en este orden: abrir de nuevo el 80 y el 443 a todos (paso 6),
      activar en Forge el certificado de Let's Encrypt (si venció, sacar uno nuevo después del último paso) y poner la
      nube gris en `@` y `www`. Turnstile sigue funcionando sin el proxy.
