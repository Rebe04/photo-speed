<?php

/*
|--------------------------------------------------------------------------
| Cloudflare (tarea 1.22)
|--------------------------------------------------------------------------
|
| Los rangos de IP desde los que Cloudflare se conecta al servidor cuando el
| proxy está encendido (nube naranja). bootstrap/app.php confía solo en ellos
| para leer la IP del visitante de X-Forwarded-For: quien entre directo al
| servidor no puede hacerse pasar por otra IP. Con el proxy apagado no
| cambia nada, porque los visitantes no se conectan desde estos rangos.
|
| Son también los que se abren en el firewall de Forge para los puertos 80 y
| 443 (docs/deploy-forge.md, sección 11).
|
| Fuente: https://www.cloudflare.com/ips-v4 y https://www.cloudflare.com/ips-v6
| (revisadas el 2026-11-09). Cloudflare avisa con tiempo antes de cambiarlas.
|
*/

return [

    'ipv4' => [
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
    ],

    'ipv6' => [
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ],

];
