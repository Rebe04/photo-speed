# CLAUDE.md — Plataforma de fotos deportivas

Marketplace de fotos de eventos deportivos locales (Colombia). Organizadores crean eventos y fijan reglas, fotógrafos suben fotos, competidores encuentran sus fotos por número de dorsal (y opcionalmente por selfie) y las compran sueltas o en paquete.

**Especificación completa:** `docs/ESPECIFICACION.md`. Léela antes de cualquier tarea que toque reglas de negocio, modelo de datos o pagos.

## Stack

- Laravel (última versión estable) + PHP 8.3+
- Inertia.js + React + TypeScript
- Tailwind CSS 4
- PostgreSQL
- Redis + Laravel Horizon para colas
- DigitalOcean Spaces (disco `spaces`, driver `s3`) para archivos. Las credenciales `AWS_*` son solo para Rekognition
- Despliegue: Laravel Forge en DigitalOcean
- Tests: Pest
- Imágenes: Intervention Image
- Roles y permisos: spatie/laravel-permission
- Reconocimiento (MVP): AWS Rekognition vía `aws/aws-sdk-php`, para dorsales (DetectText) y caras (una colección por evento, sin `pgvector`)

## Convenciones

- **Idioma:** el código (clases, variables, tablas, columnas) va en inglés. Todo el texto visible para el usuario va en español:
    - Los textos del backend (validación, correos, notificaciones, mensajes flash) van en `lang/es` (`lang/es/*.php` y `lang/es.json`).
    - Los textos de los componentes React se escriben directamente en español, sin librería de i18n. Si algún día se necesita otro idioma, se agrega i18n en ese momento.
- **Zona horaria:** la aplicación trabaja en `America/Bogota`.
- **Dinero:** siempre `integer` en pesos colombianos (COP), sin decimales. Nunca usar `float` para dinero.
- **Porcentajes:** se guardan en puntos básicos (`int`, 1250 = 12,50%).
- **Lógica de negocio:** va en clases Action (`app/Actions/...`), una acción por caso de uso. Los controladores deben ser delgados.
- **Validación:** con Form Requests. **Autorización:** con Policies.
- **Estados:** como PHP Enums (`app/Enums`), con un cast en el modelo.
- **Trabajo pesado:** todo procesamiento de imágenes y llamadas a IA va en Jobs encolados, nunca en el request. La única excepción es el selfie («borrar mis datos» y la búsqueda por selfie): se procesa en el request y en memoria, porque no se puede guardar ni encolar (especificación, sección 6).
- **Subidas:** las fotos se suben del navegador directo a Spaces con URL prefirmada. El servidor solo recibe la confirmación.
- **Privacidad de archivos:** los originales son privados. Solo se sirven con URLs temporales firmadas y únicamente a quien los compró.
- **Datos biométricos:** el selfie y los vectores faciales se tratan como datos sensibles. Requieren consentimiento explícito, se pueden borrar y tienen expiración (ver la especificación, sección 6).
- **Componentes React:** van en `resources/js/components` (los de shadcn en `components/ui`); las páginas en `resources/js/pages/{role}/...`. Carpetas en minúsculas, como en el starter kit.
- **Diseño:** mobile-first. El comprador usa celular casi siempre.

## Diseño y datos de demostración

- `docs/BRAND.md` es la fuente de verdad de la identidad visual. Cualquier cambio de colores, tipografía, logo o movimiento se refleja ahí en la misma tarea.
- Las pantallas en `/styleguide` son el diseño de referencia. Al implementar la tarea que corresponde (1.4, 1.11, 1.12, 1.13, 1.16, 1.17), reutiliza ese componente de página y reemplaza los datos de ejemplo por props reales del controlador. Nunca dejes datos ficticios en rutas reales.
- Cuando una tarea reemplace una pantalla de demo (`/styleguide/inicio`, `/styleguide/eventos/...`, `/styleguide/fotografo...`), elimina en la misma tarea esa ruta y su página de demo.
- La página principal `/styleguide` (tokens, colores, tipografía, componentes y movimientos de marca) es permanente, solo en local. Cada componente nuevo de la interfaz se agrega ahí.
- Los datos de demostración solo se crean con `DemoSeeder` (solo en local), que se irá ampliando a medida que existan las tablas: eventos, fotos, órdenes y ventas.

## Forma de trabajar

1. Antes de escribir código en una tarea nueva, propón un plan corto y espera confirmación.
2. Una tarea a la vez. Cada tarea termina con tests en Pest pasando.
3. Ninguna migración modifica una tabla ya desplegada: se crean migraciones nuevas.
4. Si una regla de negocio no está clara en la especificación, pregunta. No la inventes.
5. Al terminar una tarea, actualiza la casilla correspondiente en `docs/ESPECIFICACION.md` (sección 11).

## Comandos

```bash
docker compose up -d --wait    # PostgreSQL (pgvector) + Redis
composer run dev               # servidor + vite + Horizon + logs
php artisan test               # tests (contra photo_speed_testing en PostgreSQL)
php artisan db:seed            # en local: cuentas de prueba por rol (DemoSeeder, contraseña «password»)
php artisan demo:build         # en local: fotos de /styleguide y public/demo/home.json (contenido provisional del inicio)
php artisan horizon            # colas en local, si no usas composer run dev
./vendor/bin/pint              # formato PHP
./vendor/bin/phpstan analyse   # análisis estático PHP
npm run check                  # lint + formato TS/React (npm run check:fix para corregir)
npm run types:check            # TypeScript
```
