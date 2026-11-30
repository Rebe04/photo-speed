<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Disco de medios
    |--------------------------------------------------------------------------
    |
    | Donde viven las portadas de los eventos y, desde la 1.7, las fotos. El
    | navegador sube directo a este disco con URL prefirmada. En producción
    | es `spaces`. En local, sin credenciales de Spaces, `media_local`
    | (config/filesystems.php) acepta las mismas subidas firmadas.
    |
    */

    'media_disk' => env('PHOTOSPEED_MEDIA_DISK', 'spaces'),

    /*
    |--------------------------------------------------------------------------
    | Contenido de la página de inicio (provisional)
    |--------------------------------------------------------------------------
    |
    | Archivo JSON con las fotos del hero, «Así de rápido» e «Instantes». Es
    | provisional: lo reemplaza el gestor de contenidos. La ruta es relativa a
    | public/ o absoluta. En local, `php artisan demo:build` genera
    | public/demo/home.json con las fotos de la demo.
    |
    | Sin archivo, o con una sección incompleta, esa sección usa su respaldo
    | del repositorio: el hero queda como visor sobre grafito sin foto, «Así de
    | rápido» muestra solo los pasos e «Instantes» se oculta.
    |
    | Forma (la misma de las props de welcome.tsx; cada foto con src, srcSet,
    | width, height, alt y credit.author obligatorios):
    |
    |   {
    |     "hero": {"image": {...}, "exposure": "f/3.5 · 1/320 s", "focal": [0.5, 0.5], "caption": "..."},
    |     "how": {"image": {...}, "bib": "2381", "bibBox": [left, top, width, height]},
    |     "moments": [{...}, {...}]
    |   }
    |
    | `bibBox` ubica los corchetes sobre el dorsal, en fracciones de la foto.
    |
    */

    'home_content' => env('PHOTOSPEED_HOME_CONTENT'),

    /*
    |--------------------------------------------------------------------------
    | Contador del inicio
    |--------------------------------------------------------------------------
    |
    | Muestra en el hero las fotos publicadas y los eventos (NumberRoll). Se
    | deja apagado hasta que las cifras sean lo bastante grandes para sumar
    | confianza. Aunque esté encendido, no se muestra mientras las cifras
    | estén en cero.
    |
    */

    'show_home_stats' => (bool) env('PHOTOSPEED_SHOW_HOME_STATS', false),

    /*
    |--------------------------------------------------------------------------
    | Retención de los datos faciales
    |--------------------------------------------------------------------------
    |
    | Días que se guardan la colección de Rekognition de un evento y sus
    | `face_detections`, contados desde el fin de ventas o, si el evento no
    | tiene fin de ventas, desde el cierre de la subida (§6, tarea 1.11d).
    | Pasado el plazo, `faces:delete-expired` los borra.
    |
    */

    'face_data_retention_days' => (int) env('PHOTOSPEED_FACE_DATA_RETENTION_DAYS', 90),

    /*
    |--------------------------------------------------------------------------
    | Retención de las fotos
    |--------------------------------------------------------------------------
    |
    | Años que se guardan las fotos de un evento, contados desde su fecha:
    | quien las compró las descarga durante ese plazo y después se pueden
    | borrar (§12, decisión 6). Lo dicen los textos legales; el borrado es la
    | tarea 2.12.
    |
    */

    'photo_retention_years' => 2,

    /*
    |--------------------------------------------------------------------------
    | Versión de los documentos legales
    |--------------------------------------------------------------------------
    |
    | Una sola versión para los cuatro documentos de /terminos, /privacidad,
    | /terminos/fotografos y /terminos/organizadores (§6, tarea 1.19): es la
    | fecha desde la que rigen. Queda en `face_consents` con cada selfie, en
    | `users` al crear la cuenta (y al pedir el rol de fotógrafo, 1.3b) y en
    | `organizer_profiles` al pedir el rol de organizador.
    | Cámbiela con cualquier cambio de los textos.
    |
    */

    'terms_version' => '2026-11-09',

    /*
    |--------------------------------------------------------------------------
    | Responsable del tratamiento de datos
    |--------------------------------------------------------------------------
    |
    | Quién opera la plataforma, como lo exige la política de tratamiento de
    | datos (Ley 1581 de 2012). Se muestra en las páginas legales. Antes de
    | vender se llenan todos (tarea 1.20); el que falte no se muestra.
    |
    */

    'legal' => [
        'name' => env('PHOTOSPEED_LEGAL_NAME'),
        'document' => env('PHOTOSPEED_LEGAL_DOCUMENT'),
        'address' => env('PHOTOSPEED_LEGAL_ADDRESS'),
        'email' => env('PHOTOSPEED_LEGAL_EMAIL'),
        'phone' => env('PHOTOSPEED_LEGAL_PHONE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Avisos de operación
    |--------------------------------------------------------------------------
    |
    | Correo que recibe los avisos de producción (tarea 1.20): cada `critical`
    | del log (un pago que hay que devolver a mano, un retracto que falló),
    | como mucho uno igual cada `alert_throttle_minutes`, y las colas de
    | Horizon que esperan de más (config/horizon.php, `waits`). Va a una
    | dirección y no a los admins de la base: el aviso tiene que salir aunque
    | la base sea la que falla. Vacío, no se avisa.
    |
    */

    'alerts_email' => env('PHOTOSPEED_ALERTS_EMAIL'),

    'alert_throttle_minutes' => 10,

    /*
    |--------------------------------------------------------------------------
    | Superadmins
    |--------------------------------------------------------------------------
    |
    | Correos de los admins que pueden saltarse «nadie revisa lo suyo»
    | (docs/ESPECIFICACION.md §2.2): aprobar su propia solicitud de
    | organizador o fotógrafo, manejar su propia liquidación y deshabilitar a
    | otros admins. Separados por coma. Solo se cambia en el .env del
    | servidor, nunca desde la app, y la cuenta además necesita el rol admin.
    |
    */

    'super_admins' => array_values(array_filter(array_map(
        static fn (string $email): string => mb_strtolower(trim($email)),
        explode(',', (string) env('PHOTOSPEED_SUPER_ADMINS', '')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Pasarela de pagos
    |--------------------------------------------------------------------------
    |
    | `wompi` cobra de verdad, con las llaves de services.wompi (§9, tarea
    | 1.14). `fake` es solo para local y los tests: una página de la app
    | aprueba o rechaza el pago, sin credenciales. En producción no arranca.
    |
    | Una orden sin pagar vence a las `order_expiry_hours` de creada, y cada
    | intento se puede empezar en la página de la pasarela hasta
    | `checkout_minutes` después de pulsar «Pagar».
    |
    */

    'payment_gateway' => env('PHOTOSPEED_PAYMENT_GATEWAY', 'wompi'),

    'order_expiry_hours' => 24,

    'checkout_minutes' => 30,

    /*
    |--------------------------------------------------------------------------
    | Retracto
    |--------------------------------------------------------------------------
    |
    | El comprador deshace una orden pagada hasta el final del último de
    | estos días hábiles después del pago (de lunes a viernes, sin festivos de
    | Colombia), si no descargó ninguna de sus fotos. Se le devuelve todo lo
    | pagado (§9, decisión 23, tarea 1.19c). La parte del fotógrafo y del
    | organizador no queda disponible antes de que venza.
    |
    */

    'withdrawal_business_days' => 5,

    /*
    |--------------------------------------------------------------------------
    | Comisión de la pasarela y retención de los saldos
    |--------------------------------------------------------------------------
    |
    | Wompi no informa su comisión en la transacción, así que se calcula con
    | la tarifa del contrato: un porcentaje del total (en puntos básicos) más
    | un fijo por orden, y el IVA sobre los dos (§12, decisión 2). Se
    | descuenta antes del reparto (§3.2). Con la pasarela de prueba se usa la
    | misma, para que el libro se vea como en producción.
    |
    | Los días de retención de cada parte (§3.4) los fija el admin en
    | Comisiones (`platform_settings.balance_hold_days`).
    |
    */

    'gateway_fee' => [
        'rate_bps' => 265,
        'fixed' => 700,
        'vat_bps' => 1900,
    ],

    /*
    |--------------------------------------------------------------------------
    | Enlaces para entrar sin contraseña
    |--------------------------------------------------------------------------
    |
    | Las cuentas creadas en el checkout no tienen contraseña: entran a «Mis
    | compras» con un enlace al correo (1.16). Cada enlace sirve una vez. El
    | que se pide en /entrar-con-correo vence en `login_link_minutes`; el del
    | correo de compra, en `purchase_link_days`.
    |
    | Las descargas son URLs temporales del original que vencen en
    | `download_minutes`.
    |
    */

    'login_link_minutes' => 30,

    'purchase_link_days' => 7,

    'download_minutes' => 5,

    // Horas que el ZIP con todas las fotos compradas de un evento queda en
    // Spaces (2.11). Después se borra y se puede pedir otra vez.
    'archive_hours' => 24,

    /*
    |--------------------------------------------------------------------------
    | Órdenes sin cuenta
    |--------------------------------------------------------------------------
    |
    | Quien compra sin sesión vuelve a su orden desde el mismo navegador
    | (GuestOrders, 1.26): una cookie cifrada la recuerda por estos días,
    | aunque la sesión venza o el pago lo devuelva más tarde.
    |
    */

    'guest_orders_days' => 30,

    /*
    | Desde el navegador de Facebook o Instagram, la orden pagada se abre en
    | Chrome o Safari con un enlace firmado (OrderHandoff, 1.29) que vence en
    | estos minutos y la deja recordada en ese navegador, sin iniciar sesión.
    */

    'order_handoff_minutes' => 15,

    /*
    |--------------------------------------------------------------------------
    | Lo mínimo que se cobra con un cupón (§3.5, 1.27)
    |--------------------------------------------------------------------------
    |
    | Un cupón no deja por pagar entre $1 y este mínimo: la pasarela cobra
    | una comisión fija (más que lo cobrado) y puede rechazar montos tan
    | pequeños. Con un cupón de la plataforma la orden queda gratis; con el
    | compartido, se paga este mínimo.
    |
    */

    'min_charge' => 2000,

    /*
    |--------------------------------------------------------------------------
    | Bancos para liquidaciones por transferencia
    |--------------------------------------------------------------------------
    |
    | Clave estable (lo que se guarda, cifrado, en payout_accounts.details) y
    | nombre visible. Para agregar un banco basta con sumarlo aquí; no
    | cambie una clave existente: dejaría cuentas guardadas sin nombre.
    |
    */

    'banks' => [
        'bancolombia' => 'Bancolombia',
        'banco_de_bogota' => 'Banco de Bogotá',
        'davivienda' => 'Davivienda',
        'bbva' => 'BBVA Colombia',
        'banco_de_occidente' => 'Banco de Occidente',
        'banco_popular' => 'Banco Popular',
        'av_villas' => 'Banco AV Villas',
        'caja_social' => 'Banco Caja Social',
        'scotiabank_colpatria' => 'Scotiabank Colpatria',
        'banco_agrario' => 'Banco Agrario',
        'itau' => 'Banco Itaú',
        'gnb_sudameris' => 'Banco GNB Sudameris',
        'banco_falabella' => 'Banco Falabella',
        'banco_pichincha' => 'Banco Pichincha',
        'bancoomeva' => 'Bancoomeva',
        'banco_finandina' => 'Banco Finandina',
        'banco_serfinanza' => 'Banco Serfinanza',
        'lulo_bank' => 'Lulo Bank',
        'nu' => 'Nu Colombia',
        'banco_w' => 'Banco W',
        'bancamia' => 'Bancamía',
        'banco_mundo_mujer' => 'Banco Mundo Mujer',
    ],

];
