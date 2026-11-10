# PhotoSpeed — Marca, sistema visual y movimiento

> Dirección «Visor». Este documento manda sobre cualquier decisión visual. Si algo no está aquí, se pregunta antes de inventarlo.
> Código: tokens en `resources/css/app.css`, movimiento en `resources/js/lib/motion.ts`, componentes en `resources/js/components/{brand,motion}`.

## 1. Concepto

**El instante exacto.** «Speed» es la velocidad de obturación: el instante en que la cámara congela el movimiento. PhotoSpeed vende ese instante a quien lo vivió.

- **La interfaz es un visor de cámara:** limpia, neutra, técnica. Está al servicio de las fotos; nunca compite con ellas.
- **Las fotos son las protagonistas.** La calidez la ponen las fotos y la voz de los textos, no la interfaz.
- **Ninguna disciplina en particular.** Carreras, ciclismo, natación, triatlón, fútbol, patinaje… La marca no usa íconos ni siluetas de deportes.

Recursos gráficos propios: esquinas de encuadre, corchetes de enfoque, el punto REC, el contraste entre desenfoque de movimiento y nitidez, y los datos de exposición (`f/2.8 · 1/2000 s · ISO 400`) como textura tipográfica.

## 2. Voz y tono

Español colombiano neutro, cercano, con energía pero sin exagerar. Tuteamos.

| Sí                                               | No                                      |
| ------------------------------------------------ | --------------------------------------- |
| Encontramos 12 fotos con tu dorsal.              | ¡¡Increíble!! 🔥 ¡Mira todas tus fotos! |
| Tus fotos ya están listas para descargar.        | Tu orden fue procesada exitosamente.    |
| No pudimos leer el dorsal de 3 fotos. Revísalas. | Error 422: bib_number inválido.         |
| Te quedan 2 días para subir fotos a este evento. | ATENCIÓN: plazo próximo a vencer.       |
| Vende tus fotos                                  | Monetiza tu contenido                   |

- **Frases cortas y concretas.** Primero lo que pasó y luego qué hacer.
- **Sin jerga** (ni técnica ni regional: nada de «parce» ni «bacano»), sin mayúsculas sostenidas en frases y sin más de un signo de exclamación.
- **Los errores no culpan:** «No pudimos…», nunca «Ingresaste mal…».
- **Formatos:** precios `$45.000` (pesos enteros, punto de miles y sin espacio tras el signo, que en las cifras mono ocupa lo que un dígito; usa `formatFigure(valor, 'cop')`); fechas «domingo 12 de octubre»; horas «7:30 a. m.».
- Los textos del backend van en `lang/es`; los de React, directamente en español (ver CLAUDE.md).

## 3. Principios de interfaz

1. **Mobile-first.** El comprador usa celular casi siempre. Se diseña a 360–390 px y luego se amplía.
2. **Un solo acento.** El rojo REC es la marca y la acción principal. Nada más es rojo REC.
3. **Grafito, papel y grises neutros.** Sin gradientes decorativos, glassmorphism ni sombras infladas. La profundidad se da con bordes de 1 px y cambios de superficie.
4. **Las galerías son oscuras; los paneles son claros** (con modo oscuro opcional).
5. **Las cifras son datos:** dorsales, precios y contadores van siempre en mono con dígitos de ancho fijo.

## 4. Color

### 4.1 Paleta base

| Token Tailwind          | Hex       | Uso                                       |
| ----------------------- | --------- | ----------------------------------------- |
| `graphite-950`          | `#0F1012` | Fondo de galerías (cuarto oscuro)         |
| `graphite-900`          | `#1A1B1E` | Tarjetas y hojas en oscuro                |
| `graphite-850`          | `#26272B` | Superficie secundaria en oscuro           |
| `graphite-800`          | `#2E2F33` | Bordes en oscuro                          |
| `graphite-700`          | `#5D5C58` | Texto secundario en claro                 |
| `graphite-600`          | `#6F6E6A` | Bordes de inputs en oscuro, foco en claro |
| `graphite-500`          | `#8E8C87` | Bordes de inputs en claro                 |
| `graphite-400`          | `#9D9C97` | Texto secundario en oscuro                |
| `graphite-300`          | `#BDBBB6` | Reservado (ilustración, gráficos)         |
| `graphite-200`          | `#DCDAD5` | Bordes en claro                           |
| `graphite-100`          | `#EAE9E5` | Superficie secundaria en claro            |
| `graphite-50` / `paper` | `#F5F4F1` | Papel: fondo de paneles, texto en oscuro  |
| `rec`                   | `#FF3B30` | Rojo REC sobre fondos oscuros             |
| `rec-deep`              | `#CC2A1E` | Rojo REC sobre fondos claros              |

En la interfaz **no se usan estos tokens directamente**: se usan los semánticos (`bg-background`, `text-muted-foreground`, `bg-primary`…). La paleta base es para piezas de marca (logo, loader, hero, obturador).

### 4.2 Tokens semánticos

Son compatibles con shadcn. Ojo: `accent` es el gris de hover de shadcn, **no** el acento de marca; el acento de marca es `primary`.

| Token                            | Claro     | Oscuro    |
| -------------------------------- | --------- | --------- |
| `background`                     | `#F5F4F1` | `#0F1012` |
| `foreground`                     | `#0F1012` | `#F5F4F1` |
| `card` / `popover`               | `#FFFFFF` | `#1A1B1E` |
| `primary`                        | `#CC2A1E` | `#FF3B30` |
| `primary-foreground`             | `#FFFFFF` | `#0F1012` |
| `secondary` / `muted` / `accent` | `#EAE9E5` | `#26272B` |
| `muted-foreground`               | `#5D5C58` | `#9D9C97` |
| `border`                         | `#DCDAD5` | `#2E2F33` |
| `input`                          | `#8E8C87` | `#6F6E6A` |
| `ring`                           | `#6F6E6A` | `#9D9C97` |

**El rojo REC (`primary`) solo se usa para:** la acción principal de cada pantalla (un botón por vista), el punto REC del logo y del indicador de grabación, los corchetes de «te encontramos» y la barra de carga de Inertia. No se usa para errores, para destacar texto ni como decoración.

### 4.3 Estados: éxito, advertencia y error

Están separados del acento. El error es carmín, no bermellón, para no confundirse con el REC.

| Estado      | Relleno (`bg-*`, texto blanco) | Texto o ícono en claro (`text-*-foreground`) | Texto o ícono en oscuro |
| ----------- | ------------------------------ | -------------------------------------------- | ----------------------- |
| Éxito       | `success` `#1D7A45`            | `#1D7A45`                                    | `#5FD49A`               |
| Advertencia | `warning` `#8A5700`            | `#8A5700`                                    | `#F2B544`               |
| Error       | `destructive` `#B0173C`        | `#B0173C`                                    | `#FF8597`               |

- **Convención del starter kit:** en los estados, `*-foreground` es el color del texto o del ícono **sobre el fondo de la página**, no sobre el relleno. Así lo usa el `Alert` de shadcn del proyecto. Sobre el relleno el texto es siempre blanco.
- **Un estado nunca se comunica solo con color.** Siempre lleva ícono + texto: `CircleCheck` (éxito), `TriangleAlert` (advertencia), `CircleAlert` (error).

### 4.4 Modo oscuro y galerías

- Las **galerías públicas y el hero son siempre oscuros:** su contenedor lleva la clase `dark` (por ejemplo `<section className="dark bg-background text-foreground">`), sin importar la preferencia del usuario.
- Los **paneles** (fotógrafo, organizador, admin) y las **páginas de autenticación** siguen la preferencia del usuario: claro por defecto (también para quien nunca eligió, aunque su sistema esté en oscuro), con el botón de luna/sol del encabezado del panel (`ThemeToggle`) o «Sistema» en Ajustes → Apariencia (`use-appearance`).
- En escritorio, la autenticación tiene a la izquierda el visor sobre grafito (siempre `dark`) con el titular de marca, y a la derecha el formulario. En el celular solo va el formulario, con el logo arriba.
- Esto funciona porque el mapeo semántico está en `@theme inline`: las utilidades leen `var(--background)` en cada elemento, así que una sección `dark` dentro de una página clara recibe los colores oscuros. No vuelvas a declarar el mapeo en un `@theme` sin `inline`.

### 4.5 Contraste verificado (WCAG 2.2 AA)

Todos los pares se calcularon con la fórmula de luminancia relativa de WCAG.

| Par                                         | Claro | Oscuro | Mínimo |
| ------------------------------------------- | ----- | ------ | ------ |
| `foreground` / `background`                 | 17,31 | 17,31  | 4,5    |
| `foreground` / `card`                       | 19,04 | 15,66  | 4,5    |
| `muted-foreground` / `background`           | 6,09  | 6,92   | 4,5    |
| `muted-foreground` / `card`                 | 6,69  | 6,26   | 4,5    |
| `muted-foreground` / `muted`                | 5,51  | 5,43   | 4,5    |
| `primary-foreground` / `primary` (botón)    | 5,36  | 5,37   | 4,5    |
| `primary` / `background` (elemento gráfico) | 4,87  | 5,37   | 3      |
| `input` / `background` (borde de campo)     | 3,05  | 3,73   | 3      |
| `input` / `card`                            | 3,36  | 3,37   | 3      |
| `ring` / `background` (foco)                | 4,71  | 6,92   | 3      |
| Blanco / relleno de éxito                   | 5,35  | 5,35   | 4,5    |
| Blanco / relleno de advertencia             | 6,10  | 6,10   | 4,5    |
| Blanco / relleno de error                   | 6,92  | 6,92   | 4,5    |
| Texto de éxito / `background`               | 4,87  | 10,31  | 4,5    |
| Texto de advertencia / `background`         | 5,54  | 10,40  | 4,5    |
| Texto de error / `background`               | 6,29  | 8,21   | 4,5    |

El texto sobre fotos siempre va sobre un velo (`from-background via-background/70`). Nunca pongas texto directo sobre una foto sin velo.

## 5. Tipografía

| Rol     | Familia                                           | Utilidad       | Carga                                                                                    |
| ------- | ------------------------------------------------- | -------------- | ---------------------------------------------------------------------------------------- |
| Display | **Archivo** (ancho variable 62–125, peso 100–900) | `font-display` | Alojada en el proyecto (`@fontsource-variable/archivo/wdth.css`, importada en `app.tsx`) |
| Cuerpo  | **Instrument Sans**                               | `font-sans`    | Bunny Fonts (`vite.config.ts`)                                                           |
| Cifras  | **JetBrains Mono**                                | `font-mono`    | Bunny Fonts (`vite.config.ts`)                                                           |

**Por qué Archivo no viene de Bunny:** Bunny solo entrega instancias estáticas de Archivo (`font-stretch: 100%`) y rechaza la petición con el eje `wdth`. Sin ese eje, la fuente pierde lo que la hace display. Por eso se aloja el archivo variable de Fontsource, que incluye `wdth`.

Stacks de respaldo: `'Archivo Variable', 'Archivo', 'Arial Narrow', ui-sans-serif, system-ui, sans-serif` · `'Instrument Sans', ui-sans-serif, system-ui, sans-serif` · `'JetBrains Mono', ui-monospace, 'SFMono-Regular', Menlo, Consolas, monospace`.

**Uso del ancho (sensación de velocidad):**

- Titular del hero: `font-display font-extrabold uppercase`, `font-stretch-semi-expanded` en el celular y `sm:font-stretch-expanded` desde tablet.
- Títulos de sección: `font-display font-bold font-stretch-semi-expanded`.
- En espacios estrechos (tarjetas, chips con nombre de evento): `font-stretch-condensed` o `font-stretch-semi-condensed`.
- El cuerpo nunca va en Archivo.

**Escala** (Tailwind por defecto): titular del hero `text-5xl` (móvil) → `text-7xl` → `text-8xl`; títulos de sección `text-2xl`–`text-4xl`; cuerpo `text-base` (16 px mínimo en el celular); metadatos `text-sm`.

**Utilidades propias** (`app.css`):

- `text-figure`: mono con `tabular-nums slashed-zero`. Va en dorsales, precios, contadores y cifras de paneles.
- `text-exif`: mono, 11 px y espaciado amplio, sin mayúsculas forzadas (las unidades se escriben como son: «1/320 s», «85 mm»). Va en datos de exposición, rótulos técnicos («Tu dorsal», «Ventas del mes») y el crédito de la foto. Siempre con `text-muted-foreground`.

## 6. Espaciado, radios e iconografía

**Espaciado:** la escala de Tailwind (unidad de 4 px).

- Margen lateral: `px-4` en paneles móviles y `px-6` en el hero y las galerías; `sm:px-10` desde tablet.
- Entre bloques: `gap-6` / `gap-8`; dentro de un bloque: `gap-2` / `gap-3`.
- **Zonas táctiles de 44 px como mínimo.** Las acciones principales en el celular van con `h-12` y a todo el ancho.

**Radios:** `--radius: 0.375rem` (6 px). `rounded-lg` 6 px (tarjetas), `rounded-md` 4 px (botones e inputs), `rounded-sm` 2 px (chips). Las fotos llevan como máximo `rounded-sm` (el visor es rectangular). Prohibido `rounded-2xl` o más.

**Sombras:** ninguna, salvo la `shadow-xs` que trae shadcn. La elevación se marca con borde + superficie.

**Estados vacíos** (`EmptyState`): el ícono dentro de un encuadre (`FrameCorners`), un título que dice qué falta, una frase que dice cuándo se va a llenar y un llamado a la acción con el siguiente paso real. En el celular, si una pantalla está vacía, el estado vacío va antes que las cifras en cero. Nunca se rellena un vacío con datos de ejemplo: esos viven solo en `/styleguide` y en `DemoSeeder`.

**Iconografía:** [Lucide](https://lucide.dev) (`lucide-react`), con el trazo por defecto.

- Tamaños: 16 px (`size-4`) en línea con texto y 20 px (`size-5`) en navegación. Los íconos solos van en botones de 44 px.
- Los íconos acompañan, no reemplazan. Un botón solo con ícono lleva `aria-label`.
- Nunca se usan íconos de deportes como elemento de marca. Dentro de la interfaz, solo si informan algo (por ejemplo, la disciplina de un evento en un filtro).
- No uses `Scan`, `Focus` ni `ScanQrCode` de Lucide cerca del logo: se parecen a los corchetes.

## 7. Logo

**Símbolo:** dos corchetes de enfoque en diagonal (arriba a la izquierda y abajo a la derecha) y el **punto REC** en la esquina que falta. Encuadre, enfoque y «grabando» en una sola forma.

**Wordmark:** `PHOTOSPEED` en Archivo con ancho 125, «PHOTO» en peso 500 y «SPEED» en peso 800. El texto está convertido en trazos (no depende de la fuente).

**Prueba a 16 y 32 px** (`docs/brand/prueba-simbolo-16-32.png`): la primera propuesta, con cuatro corchetes y el punto, era casi idéntica a los íconos `scan` y `focus` de Lucide a 16 y 24 px, y se descartó. La versión diagonal tiene una silueta asimétrica que no se confunde con `scan`, `focus`, `scan-qr-code`, `qr-code` ni `crop`, y el punto REC se sigue leyendo a 16 px.

| Archivo                                             | Uso                                                        |
| --------------------------------------------------- | ---------------------------------------------------------- |
| `public/brand/photospeed-logo-on-dark.svg`          | Logo completo sobre fondos oscuros (papel + `#FF3B30`)     |
| `public/brand/photospeed-logo-on-light.svg`         | Logo completo sobre fondos claros (grafito + `#CC2A1E`)    |
| `public/brand/photospeed-symbol-on-*.svg`           | Solo el símbolo                                            |
| `public/brand/photospeed-loader.svg`                | Versión animada para la carga inicial (CSS dentro del SVG) |
| `public/favicon.svg`                                | Favicon; cambia de color con `prefers-color-scheme`        |
| `public/favicon.ico`, `public/apple-touch-icon.png` | Respaldo para navegadores sin SVG; ícono de iOS            |

En React: `<Logo />`, `<LogoSymbol />` y `<Wordmark />` (`components/brand/logo.tsx`) usan `currentColor` para los corchetes y el texto, y `fill-primary` para el punto REC, así que se adaptan al tema solos. `<BrandLoader />` es la versión animada dentro de la app.

**Reglas**

- Área de respeto: ¼ de la altura del símbolo por todos los lados.
- Tamaño mínimo: símbolo de 16 px; logo completo de 20 px de alto (por debajo, usa solo el símbolo).
- El punto REC siempre es rojo REC. Los corchetes y el wordmark son grafito o papel; nunca rojos.
- No girar, inclinar, deformar, cambiar la tipografía, agregar sombras ni poner el logo sobre una foto sin velo. La única excepción es la marca de agua de las vistas previas (§8), que lleva el logo sobre la foto con borde oscuro; aun así, nunca girado.

**Animación del logo** (carga inicial): los corchetes se cierran desde fuera (200 ms, `ease-focus`), el punto REC aparece (120 ms) y después parpadea como una cámara grabando (1,2 s, por pasos). Con `prefers-reduced-motion` no hay desplazamiento: solo el punto se funde lentamente. Úsala solo en cargas largas (más de 1 s); para esperas cortas, `Skeleton`.

**Regenerar el wordmark** (si cambia el texto o la fuente): se extraen los contornos de Archivo variable (TTF descomprimido del woff2 de Fontsource) con `fontkit`, en `wdth 125`, PHOTO en `wght 500` y SPEED en `wght 800`, tracking de 24 unidades, altura de mayúscula 13 y línea base en y = 22,5, empezando en x = 42 del viewBox `0 0 218 32`. Los trazos van en `resources/js/components/brand/logo-paths.ts` y en los SVG de `public/brand/`.

## 8. Fotografía

- **Fotos reales de fotógrafos locales, con crédito visible** («Foto: Nombre», en `text-exif`). Nada de stock, y menos de atletas sonriendo a cámara.
- **Variedad de disciplinas.** Ninguna pieza de marca debe hacer parecer que PhotoSpeed es solo de running.
- **Preferimos el instante:** acción, tensión, el cruce de meta, el agua en el aire. El desenfoque de movimiento es bienvenido si el sujeto está nítido.
- **Sin filtros ni duotonos de marca** sobre las fotos. El único tratamiento permitido es el velo grafito para que el texto se lea.
- **No se recortan caras ni dorsales.** En grillas se usa `object-cover` con proporción fija (3:2 o 1:1) y fondo `bg-muted` mientras cargan.
- **Las vistas previas llevan marca de agua** (regla del backend). La interfaz nunca muestra un original sin pagar.
- **Marca de agua** (`App\Support\Watermark`, la graban `ProcessPhotoJob` y `demo:build`). Está pensada para que no sea fácil de quitar con IA, como pasaba con las vistas previas de Fotop, sin impedir que el competidor se reconozca:
    - **Mosaico** del texto del evento (`watermark_text`, o «PhotoSpeed» si está vacío), en mayúsculas, en Archivo Expanded ExtraBold (`resources/brand/fonts/`, TTF estático generado del variable de Fontsource en `wdth 125`, `wght 800`; licencia OFL), cubriendo toda la foto en filas diagonales desfasadas. Alto del texto: 3,6% del lado corto.
    - **Logo grande** (hasta el 82% del ancho) cerca del centro, donde suele estar el competidor, horizontal y con el punto REC rojo. Se dibuja con los trazos de `public/brand/photospeed-logo-on-dark.svg`.
    - **Dos tonos:** relleno papel con borde grafito (mosaico 34% y 20% de opacidad; logo 62% y 40%). Se ve sobre el cielo y sobre la sombra, y no se separa de la foto por brillo.
    - **Varía en cada foto:** el ángulo (20° a 34°), el desfase de las filas y la posición del logo salen de una semilla por foto. Una marca idéntica en miles de fotos se puede estimar promediándolas y luego restar; una que varía, no. Con la misma semilla sale siempre igual, así que reprocesar una foto no cambia su vista previa.
    - La marca se graba una sola vez, en la vista previa mayor (1200 px de lado largo, nunca más), y las otras salen de esa.
- **Hero de la página de inicio:** las fotos son verticales y el atleta ocupa casi todo el alto, así que el titular **nunca va encima de la foto**. En móvil, la foto va arriba dentro del visor (4:5, con punto focal) y el titular debajo, sobre grafito. En escritorio son dos columnas: el titular a la izquierda y la foto vertical completa (2:3) a la derecha, dentro del mismo visor (esquinas, línea REC con el EXIF real y crédito). Las fotos del hero, «Así de rápido» (con el recuadro del dorsal, `bibBox`) e «Instantes» del inicio real se manejan en el gestor de contenidos (Admin → Inicio, tarea 1.24): el hero se recorta en 2:3 (el celular lo muestra en 4:5 desde el centro), «Así de rápido» en 1:1, y cada foto lleva su descripción y su autor. Un bloque sin fotos en el gestor sale del JSON que apunta `PHOTOSPEED_HOME_CONTENT` (`config/photospeed.php`); en local, `demo:build` lo genera en `public/demo/home.json` con las fotos de la demo. Sin gestor ni archivo, o con una sección incompleta, cada sección usa su respaldo del repositorio: el hero queda como visor sobre grafito, sin foto ni crédito, con un recuadro de autoenfoque al centro y una proporción más baja en el celular (4:3); «Así de rápido» muestra solo los pasos, e «Instantes» se oculta. Ninguna foto se muestra sin autor.
- **Datos de exposición reales:** la línea del visor (`f/3.5 · 1/320 s · ISO 500 · 85 mm`) y la de la vista ampliada salen del EXIF de cada foto, leído al procesarla. Nunca se inventan.
- **Calidad:** WebP con calidad 86 en tamaños grandes y 80 en miniaturas, `srcset` de 360 a 2000 px y perfil sRGB conservado (se quitan EXIF y XMP de los derivados públicos, pero no el ICC). La nitidez es el producto: no se comprime de más.
- **Demo (`/styleguide`, solo en local):** las fotos viven en `public/demo/originales/`, que no se versiona. `php artisan demo:build` genera los derivados (con la misma marca de agua que graba `ProcessPhotoJob`), el manifiesto y `public/demo/README.md` con la fuente, el autor y el enlace de cada foto. Las de stock vienen de Unsplash, se enlazan desde su CDN y muestran «Foto: Autor en Unsplash» con enlaces, como piden sus condiciones.

## 9. Movimiento

### 9.1 Principios

El movimiento imita a la cámara: **rápido y preciso como un obturador, nunca decorativo ni lento.** Cada animación tiene uno de estos tres propósitos; si no tiene ninguno, no se anima:

1. **Guiar la mirada** (las fotos encontradas, el titular).
2. **Confirmar una acción** (compra, dorsal leído).
3. **Conectar dos pantallas** (de la grilla a la foto ampliada).

**Reglas técnicas**

- Solo se anima `transform`, `opacity` y `filter`. Nunca `width`, `height`, `top`, `left`, `margin` ni `clip-path`.
- Librería: `motion` (`import … from 'motion/react'`). **No instalar `framer-motion`** (`motion` lo trae como dependencia interna).
- `LazyMotion` con `domAnimation` y `strict` en `MotionProvider` (`app.tsx`): dentro de la app se usa `m.div`, nunca `motion.div` (con `strict`, `motion.*` lanza un error).
- **Reduced motion:** con `prefers-reduced-motion` solo hay fundidos. Las variantes son las mismas y solo cambia la transición (`adaptTransition`): transform y filter saltan a su valor final y la opacidad se funde. Los elementos decorativos (hojas del obturador) se ocultan con `motion-reduce:hidden`.
- **SSR:** el HTML del servidor no conoce la preferencia de movimiento. Nunca elijas variantes ni `initial` según `useReducedMotion()`: el HTML no coincidiría al hidratar y el elemento podría quedar inclinado o desenfocado para siempre. Lo mismo vale para `style`: React no corrige atributos al hidratar. Si algo debe cambiar según la preferencia (como el parallax del hero), se decide después de montar y se remonta el elemento con otra `key`.
- **No esperes a JavaScript para mostrar contenido crítico.** El titular del hero se anima con CSS (arranca en el primer pintado). `FocusReveal` deja la foto visible si ya cargó al hidratar.
- **Simular reduced motion:** `MotionConfig reducedMotion="always"` para Motion y el atributo `data-reduce-motion` en un ancestro para el CSS (la variante `motion-reduce:` de `app.css` responde a los dos). Así funciona el interruptor de `/styleguide`. Los componentes leen la preferencia con `useReducedMotionConfig()`, que respeta las dos.
- **60 fps en un Android de gama media.** En grillas grandes solo se animan los primeros `MAX_ANIMATED_ITEMS` (12) elementos; el resto aparece sin animación. `filter: blur()` solo en esos 12 y en el hero.

### 9.2 Tokens

**Duraciones** (`duration` en `lib/motion.ts`; `--motion-*` en CSS para transiciones sin JS, como `duration-(--motion-fast)`):

| Token     | Valor  | Uso                                                  |
| --------- | ------ | ---------------------------------------------------- |
| `instant` | 120 ms | Hover, press, cierre del obturador                   |
| `fast`    | 200 ms | Cambios de estado, entradas pequeñas, fundidos       |
| `normal`  | 320 ms | Entradas de contenido: enfoque de una foto, títulos  |
| `reveal`  | 600 ms | Solo momentos de marca: foto del hero, foto ampliada |

**Curvas** (`ease` en TS; `ease-shutter`, `ease-focus` y `ease-exit` en Tailwind):

| Nombre    | Curva                           | Uso                                                  |
| --------- | ------------------------------- | ---------------------------------------------------- |
| `shutter` | `cubic-bezier(0.7, 0, 0.3, 1)`  | Abrir o cerrar el obturador (in-out marcado)         |
| `focus`   | `cubic-bezier(0.16, 1, 0.3, 1)` | Entradas: llega rápido y asienta suave (por defecto) |
| `exit`    | `cubic-bezier(0.4, 0, 1, 1)`    | Salidas: acelera al irse                             |

**Springs** (`spring` en TS, definidos con `visualDuration` y `bounce`):

| Nombre    | Configuración          | Uso                                         |
| --------- | ---------------------- | ------------------------------------------- |
| `precise` | 200 ms, `bounce: 0`    | Corchetes, controles, elementos que encajan |
| `smooth`  | 320 ms, `bounce: 0`    | Hojas, paneles, elementos grandes           |
| `settle`  | 320 ms, `bounce: 0.12` | Cifras que ruedan, confirmaciones           |

El rebote nunca pasa de `0.15`. Ninguna entrada dura más de 600 ms, y un escalonado completo no pasa de unos 0,6 s.

**Variantes compartidas:** `fade`, `focusIn`, `speedIn` y `shutterBlade`. **Transiciones:** `transition.focus`, `.reveal`, `.fade` y `.exit`. **Ayudas:** `adaptTransition(reduced, transición, delay)`, `shouldAnimateItem(index)` y `staggerDelay(index)`.

### 9.3 Movimientos de marca

| Movimiento                                                                                                                                  | Componente                          | Dónde se usa                                                                                                               | Dónde NO                                                                                                              |
| ------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------- | -------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| **Enfoque**: la foto pasa de desenfocada (10 px) y ampliada (1,04) a nítida, 320 ms                                                         | `FocusReveal`                       | Fotos de la grilla de resultados (los 12 primeros), la foto ampliada y el hero (`emphasis="reveal"`, 600 ms)               | Avatares, logos de organizadores, miniaturas del subidor, fotos que ya estaban en pantalla                            |
| **Obturador**: dos hojas grafito se abren desde el centro (entrada 240 ms) o cierran y abren (disparo, 320 ms)                              | `ShutterTransition`, `ShutterFlash` | Abrir una foto en vista ampliada; confirmar una compra (`ShutterFlash` sobre la tarjeta de pago)                           | Diálogos comunes, menús, cambios de página, cualquier error                                                           |
| **Corchetes de enfoque**: cuatro esquinas que llegan desde 10 px y se cierran, spring `precise`                                             | `FocusBrackets`                     | «Te encontramos»: las fotos que coinciden con el dorsal o la selfie (`tone="brand"`); el marco del hero (`tone="neutral"`) | Para marcar selección o foco de teclado (para eso, `ring`); en más de 12 elementos a la vez                           |
| **Tablero de tiempos**: cada dígito rueda hasta su valor, spring `settle`                                                                   | `NumberRoll`                        | Campo de dorsal, precios (al cambiar de foto suelta a paquete), contador de fotos encontradas y cifras de los paneles      | Texto corrido, fechas, tablas largas (cada dígito es un nodo animado), números que cambian más de 2 veces por segundo |
| **Barrido de velocidad**: las palabras entran desde la izquierda con inclinación de −10° y desenfoque de 6 px, 320 ms, 50 ms entre palabras | `SpeedReveal`                       | Solo el titular del hero (`trigger="mount"`, en CSS) y títulos de sección destacados (`trigger="inView"`, con Motion)      | Títulos normales, títulos de paneles, botones, cualquier texto que se lea varias veces en la misma visita             |

Notas de uso:

- `NumberRoll` sirve tanto para números (`format="cop"`, `"thousands"`) como para texto con dígitos (dorsales: `value="0042"` conserva los ceros). Pasa `label` cuando la cifra sola no se entiende («Dorsal 1234»).
- El contador del hero (fotos y eventos) está listo pero apagado: `showStats` en `resources/js/config/hero.ts`. Se activa cuando las cifras sumen confianza.
- Los corchetes y el obturador son decorativos: el mensaje («Encontramos 12 fotos con tu dorsal», «Pago confirmado») siempre va en texto.

### 9.4 Cuándo no animar

- Paneles de fotógrafo y organizador: solo `NumberRoll` en las cifras y transiciones de estado de 120–200 ms. Ni barridos ni enfoques.
- Formularios, tablas, navegación entre páginas de un panel y mensajes de error: sin movimiento (un error que entra con animación se siente como un adorno).
- Donde la marca necesita esquinas de visor sin moverse (la opción elegida en el registro, el ícono de un estado vacío), se usa `FrameCorners`, la versión quieta y en CSS de `FocusBrackets`. Las esquinas van en grafito o papel, nunca en rojo REC: marcan una selección, no la acción principal.
- **Recuadro del dorsal en los paneles** (identificación de dorsales, `PhotoBibCard`, y «Mis fotos» del fotógrafo, `MyPhotoCard`, solo con los confirmados): `FrameCorners` en papel sobre el `bbox` de cada lectura, con el número debajo en `text-exif` sobre un velo grafito (`bg-graphite-950/80`). Una lectura sugerida lleva además el ícono `CircleHelp`, para no marcar el estado solo con el color. Las descartadas no se marcan. La foto se muestra entera (`object-contain` en una caja 4:3), porque el dorsal puede quedar en una orilla.
- Nada se anima en bucle, salvo el punto REC del loader de carga.
- Si una animación hace esperar al usuario antes de poder actuar, sobra.

### 9.5 Movimientos de interfaz

No son movimientos de marca: son respuestas de la interfaz, y usan los mismos tokens (sin curvas ni duraciones nuevas).

| Movimiento                   | Dónde                                                                      | Cómo                                                                                                                                                                                                                                                                                                                                        |
| ---------------------------- | -------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Transición entre páginas** | Toda navegación de Inertia                                                 | Fundido de 200 ms con 4 px de subida, en CSS (`animate-page-in`, `PageTransition`). Sin salida animada: nunca bloquea la navegación ni retrasa el contenido. Con reduced motion, solo fundido.                                                                                                                                              |
| **Entrada escalonada**       | Tarjetas de eventos, «Instantes»                                           | Variante `rise` (12 px y opacidad) con `whileInView`, una sola vez; 50 ms entre elementos y como máximo 6 escalones.                                                                                                                                                                                                                        |
| **Parallax**                 | Foto del hero                                                              | `useScroll` + `useTransform`: la foto, ampliada un 4 % (`PARALLAX_SHIFT`), recorre ±2 % mientras el visor sale de la pantalla. Desactivado con reduced motion.                                                                                                                                                                              |
| **Elemento compartido**      | Miniatura → vista ampliada                                                 | FLIP explícito sobre `transform` (x, y, scale) con `spring.smooth`; el obturador dispara al llegar (retraso de 200 ms). Al cerrar con la X o con Escape, la foto vuelve a su miniatura.                                                                                                                                                     |
| **Deslizar**                 | Vista ampliada en móvil                                                    | Drag con bloqueo de dirección: a los lados cambia de foto (umbral del 20 % del ancho o 500 px/s, `SWIPE`) y hacia abajo cierra (120 px o 600 px/s).                                                                                                                                                                                         |
| **Pulso**                    | Contador del carrito al agregar                                            | `pulse`: escala 1 → 1,15 → 1 en 320 ms. Va con una confirmación en texto.                                                                                                                                                                                                                                                                   |
| **Barras de progreso**       | Subidor, cupo                                                              | `scaleX` con origen a la izquierda (nunca `width`), 200 ms lineal por paso.                                                                                                                                                                                                                                                                 |
| **Lupa**                     | Vista ampliada de la identificación de dorsales (solo organizador y admin) | `BibPhotoZoom`: `translate` + `scale` con origen arriba a la izquierda, de 1× a 4×. Rueda, pellizco y arrastre siguen al dedo sin transición; botones, teclado y doble toque, 200 ms con `ease-focus`. Los recuadros compensan la escala para no engordar. Sin `will-change`: rasteriza la capa a 1× y la foto se ve en bloques al acercar. |

Notas de implementación:

- **El contenido crítico se anima en CSS, no en Motion:** el titular del hero (`animate-speed-in`), la foto del hero (`animate-focus-in`, que cambia blur y escala pero no la opacidad, así la foto cuenta para el LCP desde el primer cuadro), la entrada de los resultados y la transición entre páginas. Con SSR, una animación en JS dejaría el contenido oculto hasta que cargue JavaScript.
- **Por qué FLIP y no `layoutId`:** en esta estructura (visor `fixed`, pista arrastrable, portal de Radix y doble montaje de `StrictMode`), el árbol de proyección de Motion 14 terminaba con la instantánea equivocada y solo hacía un fundido cruzado. El FLIP explícito hace lo mismo que `layoutId` (medir las dos cajas y animar `transform`), pero es determinista. Para que funcione, la foto ampliada necesita una caja desde el primer cuadro: lleva `aspect-ratio` del original.
- **`domMax` solo donde hace falta:** el arrastre necesita `domMax`, que se carga con `<LazyMotion features={domMax}>` solo en la página de resultados (Inertia separa cada página en su propio chunk). El resto de la app usa `domAnimation`.

## 10. Mapa de archivos

| Qué                                            | Dónde                                                                                                                                                                                                                                                                                                                  |
| ---------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tokens de color, tipografía, curvas, keyframes | `resources/css/app.css`                                                                                                                                                                                                                                                                                                |
| Tokens y variantes de movimiento               | `resources/js/lib/motion.ts`                                                                                                                                                                                                                                                                                           |
| `MotionProvider`                               | `resources/js/components/motion/motion-provider.tsx` (montado en `app.tsx`)                                                                                                                                                                                                                                            |
| Movimientos de marca                           | `resources/js/components/motion/{focus-reveal,shutter-transition,focus-brackets,number-roll,speed-reveal}.tsx`                                                                                                                                                                                                         |
| Logo y loader                                  | `resources/js/components/brand/`, `public/brand/`, `public/favicon.*`                                                                                                                                                                                                                                                  |
| Hero de inicio                                 | `resources/js/components/marketing/viewfinder-hero.tsx`, `config/photospeed.php`, `HomeController`, `GetHomePageData`                                                                                                                                                                                                  |
| Estados vacíos y esquinas quietas              | `resources/js/components/empty-state.tsx`, `resources/js/components/brand/frame-corners.tsx`                                                                                                                                                                                                                           |
| Estados de verificación                        | `resources/js/components/status-notice.tsx` (ícono + título + texto, según §4.3)                                                                                                                                                                                                                                       |
| Estado y portada del evento                    | `resources/js/components/{event-status-badge,cover-uploader}.tsx` (estado con ícono + texto; portada con crédito, subida y procesamiento)                                                                                                                                                                              |
| Identificación de dorsales                     | `resources/js/components/{bib-review,bib-photo-zoom}.tsx` (tarjeta con el recuadro de cada dorsal, apartados, paginación y lupa)                                                                                                                                                                                       |
| Autenticación y paneles                        | `resources/js/layouts/auth/auth-brand-layout.tsx`, `resources/js/components/{app-sidebar,app-sidebar-header,theme-toggle}.tsx`                                                                                                                                                                                         |
| Fuentes                                        | `vite.config.ts` (Bunny), `app.tsx` (Archivo de Fontsource)                                                                                                                                                                                                                                                            |
| Marca de agua                                  | `app/Support/Watermark.php`, `resources/brand/fonts/` (Archivo Expanded ExtraBold, OFL)                                                                                                                                                                                                                                |
| Componentes de foto y públicos                 | `resources/js/components/photo/` (visor, imagen responsiva, crédito, foto del fotógrafo en «Mis fotos»), `resources/js/components/public/` (carrito y su confirmación, buscador por dorsal, búsqueda por selfie, grilla de fotos, precio y oferta del paquete, resumen de la orden, vista ampliada, selfie y su aviso) |
| Documentos legales                             | `resources/js/components/legal/` (documento con menú, índice y secciones; datos del responsable; casilla para aceptar los términos)                                                                                                                                                                                    |
| Paneles de ventas                              | `resources/js/components/sales/` (foto vendida con sus veces; fotógrafos de un evento con sus cifras, para el ranking y el organizador)                                                                                                                                                                                |
| Guía de estilo                                 | `/styleguide` (solo en local): `StyleguideController`, `app/Support/Demo/`, `resources/js/pages/styleguide/`                                                                                                                                                                                                           |
| Fotos de la demo                               | `public/demo/` (no se versiona), `php artisan demo:build`                                                                                                                                                                                                                                                              |
