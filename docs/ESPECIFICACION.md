# Especificación — Plataforma de fotos deportivas

> Documento vivo. Las decisiones pendientes están en la sección 12. Si algo no está aquí, se pregunta antes de implementar.

## 1. Visión

Plataforma para vender fotos de eventos deportivos locales (carreras, ciclismo, triatlón, etc.) en Colombia, inspirada en el modelo de Fotop pero con dos diferencias:

1. **Mejor ganancia para el fotógrafo:** comisión de plataforma baja y transparente.
2. **Eventos abiertos a fotógrafos locales:** el organizador decide el cupo y las reglas, no un acuerdo de exclusividad con la plataforma.

## 2. Roles

Un mismo usuario puede tener varios roles.

| Rol            | Qué hace                                                                                                                                                              |
| -------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `admin`        | Administra la plataforma, aprueba organizadores, identifica los dorsales que el OCR no leyó, ve finanzas globales, ejecuta liquidaciones.                             |
| `organizer`    | Crea eventos, define reglas y precios, aprueba fotógrafos (si el evento es cerrado), identifica los dorsales que el OCR no leyó en sus eventos, ve ventas del evento. |
| `photographer` | Se inscribe a eventos, sube fotos, ve sus ventas y saldo. No identifica dorsales: de eso se encargan el organizador y el admin.                                       |
| `athlete`      | Busca sus fotos por dorsal o selfie, compra, descarga. Puede comprar con solo su correo: la cuenta se crea o vincula en el checkout.                                  |
| `superadmin`   | (Planeado, tarea 2.10.) Control total sobre todo lo que el sistema contiene, con cada cambio guardado en un registro de auditoría.                                    |

### 2.1 Registro

- El registro pregunta "¿Cómo vas a usar PhotoSpeed?" con dos opciones: "Busco mis fotos" (competidor) o "Soy fotógrafo".
- Todo usuario recibe el rol `athlete`. Si elige fotógrafo, recibe además `photographer` (un fotógrafo también puede competir y comprar).
- La opción se puede preseleccionar con un parámetro en la URL (`/register?como=fotografo`), para los enlaces de "Vende tus fotos".
- El rol `organizer` nunca se asigna al registrarse. Se pide desde Ajustes → «Organizar eventos» y el admin lo aprueba (ver 2.2).
- Al registrarse solo se asigna el rol. El perfil, la verificación y los datos de pago del fotógrafo se completan después (ver 2.2).
- Crear una cuenta, al registrarse o en el checkout, exige aceptar los términos de uso, que incluyen el uso del selfie, y la política de tratamiento de datos (§6, tarea 1.19). Se guarda qué versión y cuándo (`users.terms_version`, `terms_accepted_at`). Quien se registra como fotógrafo acepta también los términos para fotógrafos (la casilla es la misma), y se guardan aparte (`users.photographer_terms_version`, `photographer_terms_accepted_at`).
- La casilla declara que quien crea la cuenta es mayor de edad o es el padre, la madre o el acudiente del menor; la de fotógrafo y la de organizador, que es mayor de 18 años (§6, «Páginas legales», tarea 1.19b).
- Una cuenta que ya existe pide el rol `photographer` en Ajustes → «Vender mis fotos» (también en el menú lateral), aceptando los términos para fotógrafos: recibe el rol de inmediato, como al registrarse, y sigue la postulación (2.2). Tarea 1.3b.
- Los compradores no necesitan registrarse antes de comprar: el checkout crea o vincula su cuenta por correo (ver §12, decisión 7). Por eso `users.password` es nullable.

### 2.2 Perfiles, verificación y datos de pago

- **Identidad:** el fotógrafo y el organizador registran celular y documento (CC, CE, PPT o pasaporte) en su perfil. Se guardan en `users`.
- **Solicitud de organizador:** cualquier usuario la envía con el nombre de la organización, el NIT (opcional, con dígito de verificación) y su identidad, y acepta los términos para organizadores (1.19): cada envío, mientras no esté aprobada, guarda la versión y la fecha (`organizer_profiles.terms_version`, `terms_accepted_at`). Queda `pending` y se avisa por correo a los admins. El admin la aprueba (se asigna el rol `organizer`) o la rechaza con un motivo que le llega al usuario, quien puede corregirla y enviarla de nuevo.
- **Verificación del fotógrafo (postulación):** con perfil, documento y cuenta de pago registrados, el fotógrafo envía su postulación a revisión desde su perfil (`photographer_profiles.submitted_at`) y se avisa por correo a los admins. No se sube ningún archivo: el admin revisa los datos. En Admin → Verificaciones la verifica, y le llega un correo, o la rechaza con un motivo que le llega al correo (`rejection_reason`); corrige sus datos y la envía de nuevo. Rechazado conserva el rol, pero sin verificar no se inscribe. Solo los fotógrafos verificados se inscriben a eventos (1.6). Sin verificar tampoco se le liquida: su saldo espera hasta que lo verifiquen (1.18). Tarea 1.3b.
- **Nadie revisa su propia solicitud ni se verifica a sí mismo,** tampoco un admin. La excepción es el **superadmin** (los correos de `PHOTOSPEED_SUPER_ADMINS`, que además tienen el rol admin y el correo verificado): PhotoSpeed también organiza eventos, y con un solo admin nadie más podría aprobarlo. El superadmin aprueba su propia solicitud de organizador o de fotógrafo, maneja su propia liquidación (§3.4) y puede deshabilitar a otros admins, menos a otro superadmin. Solo se nombra en el `.env` del servidor, nunca desde la app, y cada vez que se aprueba o se paga a sí mismo queda en el log.
- **Identidad fija:** una vez verificado el fotógrafo o aprobado el organizador, el documento y el NIT ya no se pueden cambiar desde la app. Para cambiarlos hay que escribir a soporte.
- **Cuenta de pago:** una por usuario, compartida entre sus roles. Puede ser por transferencia (banco, tipo y número de cuenta) o por Nequi (celular). Las registran el fotógrafo y el organizador aprobado.
    - El titular es siempre el propio usuario: su nombre y documento se copian a la cuenta. No se aceptan cuentas de terceros, tampoco a nombre de la organización (aunque tenga NIT): el organizador cobra en una cuenta a su nombre.
    - La copia del titular se toma al guardar la cuenta. Si el usuario cambia su nombre después, la cuenta conserva el anterior hasta que la vuelva a guardar.
    - Los datos van cifrados en la base de datos y la interfaz solo los muestra enmascarados (últimos 4 dígitos).
    - Ver o cambiar la cuenta pide confirmar la contraseña, y cada cambio envía un correo de aviso al usuario.

## 3. Reglas de negocio

### 3.1 Reglas configurables por evento

| Regla                    | Campo                              | Notas                                                                |
| ------------------------ | ---------------------------------- | -------------------------------------------------------------------- |
| Precio foto individual   | `photo_price`                      | COP entero                                                           |
| Precio paquete           | `package_price`                    | Todas las fotos del competidor en el evento                          |
| Precio paquete preventa  | `presale_package_price`            | Opcional. Menor que el paquete y no menos que una foto suelta        |
| Cierre de la preventa    | `presale_ends_at`                  | Opcional. Abre con la primera foto lista; `null` = con la subida     |
| Paquete desde            | `package_min_photos`               | Fotos para ofrecer el paquete, de 1 a 20; 4 por defecto (1.40)       |
| Comisión plataforma      | `platform_fee_bps`                 | La fija el admin (global). El organizador no la puede cambiar        |
| Comisión organizador     | `organizer_fee_bps`                | La fija el organizador, de 0% hasta el tope que define el admin      |
| Cupo de fotógrafos       | `max_photographers`                | `null` = sin límite                                                  |
| Máx. fotos por fotógrafo | `max_photos_per_photographer`      | `null` = sin límite                                                  |
| Tipo de inscripción      | `enrollment_mode`                  | `open` (aprobación automática) / `approval` (el organizador aprueba) |
| Cierre de inscripciones  | `enrollment_deadline`              | `null` = el día antes del evento, hasta la medianoche                |
| Fecha límite de subida   | `upload_deadline`                  | Día y hora opcional (1.32); sin hora, hasta la medianoche            |
| Fin de ventas            | `sales_end_at`                     | `null` = indefinido. Día y hora opcional (1.32)                      |
| Apertura de ventas       | `sales_opening`, `sales_start_at`  | `immediate` (como siempre) / `scheduled` / `manual` (1.33)           |
| Rango de dorsales        | `bib_min`, `bib_max`, `bib_digits` | Filtra lecturas OCR erróneas. Ceros a la izquierda (1.34)            |
| Texto de marca de agua   | `watermark_text`                   | Default: nombre de la plataforma                                     |
| Instrucciones            | `guidelines`                       | Texto libre del organizador para los fotógrafos (ver abajo)          |

Detalles (tarea 1.5):

- **Comisiones globales:** viven en `platform_settings` (una fila) y el admin las edita en Admin → Comisiones. Valores iniciales: plataforma 15% y tope del organizador 8% (ver §12, decisión 1). Juntas tienen que dejar algo para los fotógrafos.
- **Precio mínimo (§12, decisión 21):** el admin fija en Admin → Comisiones una comisión mínima en pesos por foto (`min_photo_fee`, $1.500) y por paquete (`min_package_fee`, $4.500). El precio mínimo de un evento es esa comisión ÷ la comisión de la plataforma del evento, redondeado hacia arriba a la centena: con 15%, $10.000 la foto y $30.000 el paquete. El precio de preventa también es de paquete. Nunca baja de $1.000.
    - Un cambio del admin aplica a los borradores y a los eventos nuevos. Un evento publicado conserva sus precios aunque queden por debajo del mínimo nuevo, pero no los puede bajar más.
    - Para publicar, los precios de un borrador tienen que estar sobre el mínimo vigente.
- **La comisión de la plataforma se copia al evento:** mientras es borrador sigue a la global y queda fija al publicar. Si el admin la cambia después, aplica solo a borradores y eventos nuevos.
- **Tope del organizador:** se valida al guardar las reglas. Si el admin baja el tope, un evento publicado conserva la comisión del organizador que ya tenía (no puede subirla por encima del tope nuevo).
- **Obligatorias para publicar:** precio de la foto, precio del paquete, comisión del organizador (puede ser 0%), tipo de inscripción y fecha límite de subida. Lo demás es opcional: `null` es sin límite, sin fecha de cierre o sin filtro de dorsales.
- **Validaciones:** precios entre el precio mínimo (ver arriba) y $5.000.000, y el paquete más caro que una foto suelta; el cierre de inscripciones es antes del día del evento; la fecha límite de subida no es antes del evento y, con hora, la subida cierra después de la hora de inicio; el fin de ventas no es antes del cierre de la subida (con sus horas, si las tienen) y una hora de fin de ventas pide su día; el rango de dorsales va vacío o con el último (`0 ≤ bib_min ≤ bib_max`, hasta 6 cifras; sin el primero, empieza en 0) y, con ceros a la izquierda, el último cabe en sus cifras; el cupo de fotógrafos no baja de los ya aprobados (1.6).
- **Ceros a la izquierda (`bib_digits`, tarea 1.34):** algunos eventos imprimen sus dorsales con cifras fijas (006, 0001). El organizador escribe el primer dorsal como sale impreso: «0001» dice que todos tienen 4 cifras y se guarda `bib_digits` = 4 (con `bib_min` = 1). Sin ceros («1»), o sin el primero, no hay cifras fijas. Los ceros del último no cuentan («0999» es 999). Con cifras fijas, el último cabe en ellas (con «001», hasta el 999). El formulario vuelve a mostrar el primero con sus ceros. Sirven para que el OCR no tome el «6» de una pantaloneta o del «2026» como el dorsal 006 (§5). La búsqueda y el dorsal a mano no cambian: «6», «06» y «006» son el mismo dorsal. Donde se muestra un dorsal del evento, sale con sus ceros («Dorsal 005»): resultados y buscador, selfie, carrito, orden y checkout, «Mis compras», la revisión de dorsales y sus mensajes, «Mis fotos» del fotógrafo y la orden en el admin. Se guarda, se compara y viaja sin ceros; solo se rellena al mostrarlo (`BibNumber::pad`, `formatBib` en `resources/js/lib/bib.ts`).
- **Fechas:** `enrollment_deadline`, `upload_deadline` y `sales_end_at` se eligen como día y cubren el día entero (hasta las 23:59:59, hora de Colombia).
    - **Hora opcional (1.32):** la subida y el fin de ventas pueden cerrar a una hora exacta, en hora de Colombia, al minuto (por ejemplo, la subida a las 6:00 p. m.). El formulario trae el día y, al lado, la hora; sin hora cubren el día entero, como antes. Todo lo que depende del cierre de la subida (la ventana de subida, el cierre de la preventa, el reparto de los paquetes, la liquidación y los 90 días del borrado de caras) usa la hora exacta. Las páginas y el correo de compra muestran la hora solo si se fijó.
- **Instrucciones (`guidelines`):** texto libre de hasta 5.000 caracteres, sin formato, con lo que el fotógrafo debe saber y cumplir en el evento (chaleco, zonas permitidas, subir solo fotos propias…). Se muestran al inscribirse (1.6). Los pagos los define la plataforma (§3.4), así que el formulario pide no incluirlos ahí.
- **Después de publicar** las reglas se siguen editando, menos la comisión de la plataforma. El cupo de fotógrafos no puede bajar de los ya aprobados.
- **Preventa del paquete (tareas 1.6b, 1.15c y 1.21):** opcional. El organizador decide si hay preventa, su precio y, si quiere, cuándo cierra; no elige cuándo empieza. Abre sola cuando el evento tiene su primera foto lista (`ready`): mientras los fotógrafos siguen subiendo, el paquete está incompleto y por eso es más barato. Después rige el precio normal. Como todo paquete, solo lo compra quien ya tiene fotos (§3.3). El precio se puede cambiar aunque esté abierta: las compras hechas conservan el precio que pagaron.
    - **Cierre (`presale_ends_at`, 1.21):** fecha y hora, en hora de Colombia, en cualquier momento entre el inicio del evento (sin hora de inicio, desde el comienzo de su día) y el cierre de la subida (el último minuto del día de `upload_deadline` o, si tiene hora, esa hora; 1.32). Vacío, la preventa cierra con la subida. Sin precio de preventa no se guarda. Si después la fecha límite de subida queda antes de esa hora, la preventa cierra con la subida: nunca dura más que ella (`Event::presaleEndsAt()`).
    - **Ejemplo:** en una media maratón la preventa cierra a las 8 p. m. del día de la carrera y después rige el precio normal del paquete, aunque los fotógrafos siguen subiendo hasta la medianoche. Las fotos que suban después se suman a los paquetes ya comprados, y el reparto se calcula al cerrar la subida, como siempre (§12, decisión 12).
- Las preventas se configuran en la 1.6b; el cobro con su precio se conecta en la 1.13 (`Event::packagePriceAt()`) y su reparto en la 1.15 (ver §12, decisión 12). La 1.15c cambió cuándo abre y cierra, y dejó de vender paquetes sin fotos (§12, decisión 15). La 1.21 le devolvió al organizador la hora de cierre, opcional.
- **Apertura de ventas (`sales_opening`, tarea 1.33):** el organizador elige cuándo empiezan a venderse las fotos, para darles tiempo a los fotógrafos de subir.
    - **Inmediata** (la de siempre, y la de los eventos que ya existían): cada foto se vende apenas está lista.
    - **Programada:** abren solas en `sales_start_at` (fecha y hora de Colombia, al minuto). Tiene que ser en el futuro, desde el inicio del evento y antes del fin de ventas; puede ser después del cierre de la subida.
    - **Manual:** abren cuando el organizador de su evento o el admin toca «Abrir ventas» (en Reglas, o en Admin → Ventas → el evento) y confirma; `sales_start_at` guarda ese momento. En la programada el mismo botón las abre antes.
    - **Antes de abrir:** sin preventa, la página del evento no ofrece buscar (ni por dorsal ni por selfie, que no se procesa) y solo dice «Estamos preparando tus fotos», con la hora de apertura si está programada. Con preventa, la preventa abre con la primera foto, como siempre: el competidor busca y ve sus fotos, pero solo se vende el paquete en preventa; las sueltas esperan a la apertura. El evento patrocinado, que no tiene preventa, también espera.
    - **Al abrir** termina la preventa (aunque sea después del cierre de la subida) y se vende todo a su precio normal. En estos modos no hay hora de cierre de la preventa propia (`presale_ends_at` se ignora). Abrir no cierra la subida, que sigue su fecha límite, y no se deshace: abiertas, no se cambia cómo abren. En la inmediata tampoco, desde la primera orden pagada.
    - **Aplica a todo:** el carrito quita lo que todavía no se vende, con el motivo, y la orden lo rechaza, también la orden manual del admin (`CreateOrder`).
    - **Si nadie las abre:** `sales:remind-opening` (cada hora) le escribe al organizador una vez cuando la subida cerró con las ventas manuales sin abrir (`sales_opening_reminded_at`). En Reglas, la tarjeta «Apertura de ventas» muestra el estado. Queda en el log quién abrió las ventas.
- **Reconocimiento facial:** no es una regla. Todos los eventos usan las caras para identificar (§5.1) y para la búsqueda por selfie, y el organizador no lo puede apagar: es quien recoge la autorización de los participantes (§6, §12, decisión 18). La columna `face_search_enabled` que existía para esto se elimina en la 1.11b con una migración nueva.

### 3.2 Reparto del dinero (por venta)

```
precio_venta
 − comisión_pasarela   (la tarifa del contrato, §12 decisión 2)
 = neto
 − plataforma  = neto × platform_fee_bps / 10000
 − organizador = neto × organizer_fee_bps / 10000
 = fotógrafo(s): el resto
```

- **Foto individual:** el resto va al fotógrafo dueño de la foto.
- **Paquete:** el resto se reparte entre los fotógrafos en proporción al número de fotos que cada uno aportó al paquete. Cuentan todas las fotos de ese dorsal subidas antes de la fecha límite de subida, sin importar si se subieron antes o después de la compra (§3.3).
- **Redondeo:** se trabaja en enteros. El organizador y cada fotógrafo se redondean hacia abajo y el residuo va a la plataforma, para que la suma cuadre exacta.
- Cada parte genera una fila en `ledger_entries` (un organizador con 0% no tiene fila).

Detalles (tarea 1.15):

- **La comisión de la pasarela:** Wompi no la informa en la transacción, así que se calcula con la tarifa del contrato al pagarse la orden (`orders.gateway_fee`): 2,65% del total más $700, y el IVA sobre los dos, al peso más cercano (`photospeed.gateway_fee`). Es por orden: se reparte entre sus ítems según su precio y lo que sobra del redondeo va al ítem más caro. La pasarela de prueba usa la misma tarifa.
- **Al pagarse la orden** (`OrderPaid`, en la cola): cada ítem recibe su derecho de descarga (`entitlements`) y sus partes en el libro, con las comisiones del evento al registrar la venta, segundos después del pago: quedan fijas aunque el organizador cambie la suya después. Si el job se pierde, `sales:settle` lo hace (cada 10 minutos).

**Ejemplo** (valores ilustrativos): paquete de $45.000. La pasarela cobra $1.300, así que el neto es $43.700. Plataforma 12% = $5.244, organizador 8% = $3.496, quedan $34.960 para fotógrafos. El fotógrafo A aportó 6 fotos y el B aportó 2: A recibe $26.220 y B recibe $8.740.

### 3.3 El paquete

- Un paquete es un derecho de acceso: (evento + dorsal + comprador). Da acceso a todas las fotos asociadas a ese dorsal.
- **La cara manda, el dorsal solo busca (tarea 1.36):** si el dorsal tiene caras (personas con ese número leído sobre su cara, o asignado a mano, 1.35), el comprador elige la suya y su paquete es el de su persona: (evento + persona + dorsal + comprador), con las fotos donde sale su cara y las de su dorsal leído sin ninguna cara (de espalda, de lejos). Las fotos de su número unido a la cara de otra persona no entran: en una foto de grupo el OCR pudo unirlo a la cara equivocada, y la cara le repartía ese número a todas las fotos de la otra persona. Se venden sueltas, aparte. Elegir solo cambia lo que compra esa sesión, nunca el dorsal de nadie. Sin caras (el evento no las tiene o ya las borró), el paquete es el del dorsal, como siempre.
- **Paquete por cara (§12, decisión 19):** si el selfie encuentra a una persona, puede llevarse el paquete completo de su persona: (evento + persona + comprador), con todas las fotos donde sale su cara. Si su persona tiene dorsal (o después aparece), incluye también las fotos de ese dorsal leído sin cara, como el paquete de la 1.36. Hasta la 1.36, el selfie de una persona con dorsal vendía el paquete del dorsal. Su reparto entre fotógrafos sigue la misma regla (§3.2).
- Las fotos asociadas después de la compra (por corrección manual o por la cara, 1.11c) también quedan incluidas, sin costo extra.
- **El reparto entre fotógrafos se calcula al cerrar la subida** (`upload_deadline`), con todas las fotos de ese dorsal que existan en ese momento, sin importar la hora de compra ni la hora de subida. Si el paquete se compra después del cierre de la subida, se calcula al confirmar el pago. Así, todo fotógrafo que aporte fotos gana del paquete. Hasta entonces, la parte de los fotógrafos queda pendiente de asignar (una fila sin beneficiario).
    - **Cuándo (1.15):** `sales:settle` (cada 10 minutos) reparte los paquetes de los eventos con la subida cerrada cuando ya no tienen fotos a medio procesar (en `uploaded` o `processed`, listas sin sus caras registradas, o la identificación por cara pendiente), para que una foto subida justo antes del cierre no quede fuera. A las 24 horas del cierre reparte de todas formas.
    - **Qué fotos:** las que cubre el paquete con la fórmula de acceso (§7), listas. Quedan en `package_snapshots` y la fila sin asignar se cambia por una por fotógrafo, con la misma fecha de disponibilidad. Las que se sumen después siguen en el paquete, pero no cambian el reparto.
- **No hay paquetes sin fotos (tarea 1.15c, §12 decisión 15):** un paquete solo se vende si su dorsal, o su persona en la búsqueda por selfie, ya tiene al menos una foto lista, en preventa o no. Así no hay paquetes vacíos, ni devoluciones, ni reclamos por ellos.
- **Mínimo de fotos del paquete (tarea 1.40):** fuera de la preventa, el paquete solo se ofrece y se vende si cubre al menos `package_min_photos` fotos (4 por defecto, como Fotop; el organizador lo cambia en las reglas, de 1 a 20). Con menos, sus fotos sueltas salen más baratas que el paquete: los resultados por dorsal, por cara y por selfie no muestran la oferta, sino «El paquete se ofrece desde N fotos. Las tuyas se compran sueltas.», y el carrito lo quita con ese motivo. Si al confirmar la orden el paquete ya no llega al mínimo (se ocultó una foto), vuelve al resumen. No aplica en la preventa, que es a propósito un paquete incompleto y antes de abrir no tiene sueltas, ni en el evento patrocinado, donde no hay sueltas y el paquete es gratis: ahí basta una foto. Las compras hechas no cambian. Los eventos que ya existían quedaron con 4 (`Event::packageMinPhotosAt()`).
    - **Lo que vio es suyo:** al confirmar la orden, cada paquete guarda las fotos que cubría en ese momento (`order_item_photos`), y al pagarse pasan a sus `entitlement_photos`. Si después se corrige un dorsal, o la identificación por cara lo cambia, el comprador conserva esas fotos y sigue sumando las nuevas de su dorsal o de su persona. El reparto también las cuenta.
    - Por lo mismo, el paquete por cara que se paga después de «borrar mis datos» (la orden quedó pendiente mientras tanto) conserva las fotos que tenía al confirmarla.
    - Si aun así un paquete llegara al reparto sin fotos (no debería pasar), la parte de los fotógrafos va a la plataforma y queda en el log (`critical`) para revisarlo.
- **Upgrade (Fase 2):** si el competidor ya compró fotos sueltas del evento, el paquete le cuesta `package_price − lo ya pagado`, con un mínimo de $0.

### 3.4 Liquidaciones

- **Cortes (1.42):** se liquida dos veces al mes, el 15 y el último día de cada mes (28 o 29 en febrero), a las 8:00 a. m. en hora de Colombia (`payouts:settle`, con los valores de `SettlementSchedule`). Cada corte crea de una vez la liquidación de cada fotógrafo y organizador con lo que se le debe de los eventos cuya subida ya cerró, y queda por transferir. El pago llega dentro de los 5 días hábiles siguientes al corte: Wompi le paga a la plataforma el día hábil siguiente a cada venta (lo del viernes, el lunes), y a veces tarde.
    - **Qué entra:** las partes de órdenes pagadas de los eventos cuya subida cerró hasta el corte, sin liquidación. Un evento con la subida abierta no entra, ni siquiera sus fotos sueltas: los paquetes se reparten al cerrarla. Cada fila del libro guarda desde cuándo entra a un corte (`available_at`): el cierre de la subida, o el pago si ya había cerrado. Si el organizador cambia el cierre, se recalcula lo que no está liquidado (`LedgerAvailability`). `ledger:release` (cada hora) le cambia el estado a `available`, solo para mostrarlo.
    - **Sin retención ni espera del retracto:** no hay días de retención (`platform_settings.balance_hold_days` quedó sin uso). Si después un comprador deshace una orden ya liquidada, por transferir o pagada, el retracto se hace igual: esas partes se quedan en la liquidación y la plataforma asume la devolución. Cualquier otra devolución, la plataforma decide si la hace.
    - **Antes del corte** se registran las ventas y se reparten los paquetes que `sales:settle` todavía no alcanzó; los que no se puedan (fotos a medio procesar) esperan al siguiente.
    - **Quién espera:** quien no está verificado en cada rol o no tiene cuenta de pago; su saldo pasa al siguiente corte. No hay monto mínimo.
    - **Resumen:** cada liquidación guarda, por evento y rol, las fotos y los paquetes vendidos y el monto (`payout_lines`). Cada corte guarda su tipo, quién lo hizo, el momento del corte, el monto, las liquidaciones y cuántas personas esperaron (`settlement_runs`).
    - **Pantallas (1.43):** «Liquidar ahora» muestra antes una vista previa por persona (sus eventos, el monto, el costo de transferencia y lo que recibe; quién espera y por qué), con la misma lógica del corte. No cuenta los paquetes que el corte reparte justo antes de liquidar: dice cuántos quedan. El historial de cortes (Finanzas → Cortes) tiene cada corte con su resumen por persona y por evento; de quienes esperaron se guarda solo cuántos fueron. El fotógrafo y el organizador ven la fecha del próximo corte en su panel y, aparte de lo disponible, lo que está «En liquidación» (ya entró a un corte y falta la transferencia) con la fecha en que llega a más tardar: 5 días hábiles después del corte.
    - **Correo del corte (1.44):** a cada persona liquidada, en cualquier corte (automático, general o de un evento), le llega un correo con lo que ganó, el costo de transferencia, lo que recibe, la cuenta de pago enmascarada y la fecha en que llega a más tardar (5 días hábiles después del corte), con el resumen en PDF: sus eventos, el rol, las fotos sueltas, los paquetes y el monto de cada uno. Quien espera no recibe nada. El PDF no se guarda: se arma con `payout_lines`, que no cambian, así que siempre sale igual. El admin lo abre desde el detalle del corte (Finanzas → Cortes); el fotógrafo y el organizador lo tienen solo en el correo. Si se cancela una liquidación de un corte, le llega un aviso corto: el saldo entra al próximo corte. Cuando se registra la transferencia sigue llegando el correo del pago (`PayoutPaid`), con la referencia.
- Todo se cobra en la cuenta de la plataforma (§12, decisión 3) y el admin les paga a fotógrafos y organizadores con lo que dice el libro contable (1.15). Se registra el `payout`, el método (transferencia o Nequi) y la referencia.
- **MVP:** el pago al fotógrafo es manual (transferencia) y se registra en el sistema. Luego se puede automatizar.
- **Detalles (1.18):**
    - **Por persona:** se liquida a un usuario con todos sus roles (fotógrafo y organizador), porque tiene una sola cuenta de pago.
    - **Por transferir y pagada:** el corte crea la liquidación por transferir con sus partes (`payout_id`), el monto y una copia cifrada de la cuenta de pago. Así el monto no cambia mientras el admin hace la transferencia; lo que entre después espera al siguiente corte. Después registra la referencia y el día de la transferencia (hoy o antes): las partes quedan `paid` y al beneficiario le llega un correo con el monto, la cuenta enmascarada y la referencia. Una liquidación por transferir se puede cancelar, con confirmación porque si ya se transfirió se pagaría dos veces, y sus partes vuelven al siguiente corte; una pagada no. El día de la transferencia va entre el día del corte y hoy.
    - **Varias por transferir:** una persona puede tener varias, de cortes distintos (por ejemplo, un «Liquidar ahora» de un evento y después el corte automático).
    - **Nadie maneja la suya:** un admin que además fotografía u organiza no registra ni cancela su propia liquidación; lo hace otro admin, como en las verificaciones (§2.2). El superadmin sí maneja la suya. El corte sí se la crea, como a cualquiera.
    - **Liquidar ahora (solo el superadmin):** hace un corte en el momento, fuera del calendario. En Finanzas, de todos los eventos cuya subida cerró, como el automático. En Ventas → el evento, solo lo de ese evento: no toca lo que la misma persona tenga en otros eventos. El de un evento exige la subida cerrada y sus ventas registradas, y antes reparte los paquetes que falten si las fotos terminaron de procesarse. Si no hay nada que liquidar o nadie se puede liquidar, lo dice y no crea nada. Cada corte queda en el log.
    - **Solo a verificados:** en cada rol del que tiene partes, fotógrafo verificado u organizador aprobado, porque la verificación comprueba que la cuenta de pago es suya (§2.2). Mientras tanto su saldo espera, y Finanzas lo marca «Sin verificar».
- **Costo de transferencia (1.39):** de cada liquidación se descuenta un costo de transferencia y gestión del pago, que queda para la plataforma: cubre la transferencia y a la persona que hace los pagos.
    - **Fórmula:** el 2% del monto de la liquidación, redondeado hacia abajo, hasta $8.000 (unos US$2) por liquidación. Por liquidación y no por venta, porque el costo es por transferencia. Con un fijo, quien gana poco pagaría proporcionalmente mucho (un fijo de $8.000 sobre $50.000 sería el 16%). El tope evita cobrar de más a quien más vende. Ejemplos: $50.000 → $1.000; $150.000 → $3.000; $400.000 o más → $8.000.
    - **Sobre la liquidación entera:** como fotógrafo y como organizador, porque es una sola transferencia.
    - **Configurable** en Comisiones (`platform_settings.transfer_fee_bps` y `transfer_fee_cap`), hasta el 5% y $20.000. Queda fijo en la liquidación al crearla (`payouts.transfer_fee`): cambiarlo después no toca las que están por transferir. Las liquidaciones anteriores, sin descuento.
    - **No cambia el libro contable ni las condiciones de los eventos:** las comisiones, el reparto y las partes de cada venta siguen iguales. `payouts.amount` sigue siendo la suma de sus partes, y se transfiere `amount − transfer_fee`.
    - **Dónde se ve:** la liquidación por transferir muestra el saldo, el costo y lo que hay que transferir. Finanzas, lo retenido de las liquidaciones pagadas. El panel del fotógrafo y del organizador no lo muestra: siguen con lo que ganaron. Solo el correo del pago lo cuenta: «Tu saldo disponible era de $150.000; descontamos $3.000 por costos de transferencia y gestión del pago».
    - **Términos:** los de fotógrafos y organizadores lo dicen, con los valores de Comisiones (versión 2026-12-01). Se acordó con ellos por fuera: no se les avisa por correo ni vuelven a aceptar los términos.

### 3.5 Cupones de descuento (tareas 1.27 y 1.27b)

Un código que el comprador escribe al pagar y baja el precio de su orden. Lo central es **quién pone el descuento**, porque cada venta se reparte (§3.2): depende de quién crea el cupón.

| Cupón                     | Lo crea                                                   | Lo paga                                                                                                                                | Tope                        |
| ------------------------- | --------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- | --------------------------- |
| De la plataforma          | Solo el superadmin                                        | La plataforma: fotógrafos y organizador cobran como a precio completo; la parte de la plataforma puede quedar en negativo en esa venta | Menos del 100%              |
| Gratis (100%)             | Solo el superadmin                                        | La plataforma                                                                                                                          | —                           |
| Compartido especial       | Solo el superadmin, acordado por fuera con los fotógrafos | Todos en proporción a lo que ganan: el reparto de siempre (§3.2) sobre el precio con descuento                                         | —                           |
| Del organizador (1.27b)   | El organizador, para su evento                            | Solo el organizador, de su parte: la plataforma y los fotógrafos cobran como a precio completo                                         | Lo que él gana en esa orden |
| Compartido normal (1.27b) | El organizador, para su evento, con una regla del evento  | El organizador y los fotógrafos, en proporción a lo que ganan: la plataforma cobra como a precio completo                              | El máximo que fija la regla |

- **Proporción justa (compartido):** cada parte pone según lo que gana, no partes iguales. Ejemplo: foto de $15.000 con 5% → se cobran $14.250, la pasarela cobra sobre $14.250 y el resto se reparte con las comisiones del evento. Quien más gana (el fotógrafo) es quien más pone.
- **Sobre el total de la orden:** el cupón descuenta del total del carrito (fotos y paquetes juntos), no de una foto o un paquete en particular.
- **Tipos:** porcentaje (en puntos básicos) o monto fijo (COP entero). El descuento nunca deja el total por debajo de $0.
- **Reglas de cada código:** un evento o todos; vigencia (desde, hasta, hora de Colombia); usos totales (opcional: cuántos se regalan) y usos por cuenta (1 por defecto); un correo opcional para un **código personal**, que solo sirve si la compra es de ese correo (se crean de a uno; para un grupo, un código público con 1 uso por cuenta); y una **campaña** opcional (por ejemplo, «Patrocinador X») para ver cuánto costó cada una. Un código por orden; no se acumulan.
- **Usos:** cuenta cuando la orden se paga; una orden pendiente lo aparta mientras no vence, para que no se cuelen más usos de los que hay.
- **Topes:** el 100% solo existe en los cupones de la plataforma; el compartido llega hasta el 99%. Las órdenes manuales no llevan cupón (1.27).
- **En el libro,** el descuento del total se reparte entre los ítems según su precio, como la comisión de la pasarela (§3.2), para que cada ítem registre su reparto. El comprador solo ve un descuento sobre el total.
- **Orden de $0** (cupón gratis): queda pagada sin pasar por la pasarela, como la orden manual (§4.3), sin comisión de pasarela.
- **Retracto:** se devuelve lo pagado, con el descuento ya aplicado.
- **Los cupones del organizador nunca tocan la parte de la plataforma** (1.27b): los paga él solo, o él y los fotógrafos. Solo el superadmin crea cupones para todos los eventos o que pone la plataforma.
- **Fotógrafos y el compartido normal (1.27b):** el organizador fija en las reglas del evento el descuento compartido máximo; el fotógrafo lo ve y lo acepta al inscribirse. Si se activa o se sube con fotógrafos ya inscritos, deben aceptarlo de nuevo, y mientras no lo acepten no pueden subir fotos.

### 3.6 Evento patrocinado (tarea 1.28)

El organizador paga por adelantado y los competidores se llevan sus fotos gratis. Por ejemplo, en la MM San Martín el organizador les pagó por fuera a los fotógrafos y le pagó a la plataforma: los fotógrafos solo usaron la plataforma para subir las fotos, y los corredores las encontraron y se las llevaron sin pagar.

- **Es un modo del evento, no un cupón.** Un cupón gratis de la plataforma (1.27) le pagaría a los fotógrafos y al organizador su parte como si hubieran vendido a precio completo; aquí los fotógrafos ya cobraron por fuera, y se les pagaría dos veces.
- **Se decide en borrador y al publicar queda fijo.** Los fotógrafos se inscriben con unas condiciones: cambiarlas después de publicar no asegura que todos estén de acuerdo, ni que se enteren. Por eso el modo se pacta con el organizador y los fotógrafos antes, lo activa el superadmin con el evento en borrador, y el evento sale publicado así. Un evento publicado no pasa a patrocinado ni deja de serlo.
- **La excepción, solo del superadmin:** para un caso raro, el superadmin puede cambiar el modo de un evento ya publicado, mientras no haya fotos subidas y antes del día y la hora del evento. Los fotógrafos inscritos (aprobados o pendientes) reciben un correo y no suben fotos hasta aceptar las condiciones nuevas; la inscripción del organizador en su propio evento no acepta nada.
- **Los fotógrafos lo aceptan al inscribirse:** la página del evento y el listado de eventos lo marcan («Evento patrocinado: los competidores descargan gratis y tú cobras por fuera, con el organizador»), y se inscriben con una casilla, como el compartido del evento. Queda guardado qué modo aceptó cada uno y cuándo.
- **Cómo cobra la plataforma:** por foto subida, con un paquete prepagado. El organizador compra un paquete de N fotos antes de que se suban, y el superadmin registra el pago (fotos, monto, método y referencia), como la orden manual (§4.3). No hay un precio por foto configurado: el monto es el del trato con cada organizador. Se pueden registrar paquetes en cualquier momento, también con el evento publicado: agrandar el cupo no cambia las condiciones de los fotógrafos.
- **El paquete es el cupo del evento:** el evento no recibe más de N fotos en total, sumando las de todos sus fotógrafos. Así no hay cobros sorpresa después de terminar el evento. Al llegar al tope, la subida se cierra para todos; para seguir subiendo, el organizador compra otro paquete y el cupo crece. Cuentan las fotos confirmadas, como el cupo por fotógrafo (§4.2): una duplicada que el pipeline descarta libera su lugar.
- **Las fotos que no se usan se pierden:** no pasan a otro evento.
- **El competidor no compra:** encuentra sus fotos por dorsal o con selfie, como siempre, y se lleva gratis el paquete de su dorsal o de su persona (lo que el organizador regala): no hay fotos sueltas. En lugar de comprar ve «Descargar gratis». Deja su correo y acepta los términos, como en el checkout, y recibe el enlace a «Mis compras». Por dentro es una orden de $0 sin cupón ni pasarela (como la orden de $0 de la 1.27), con sus derechos de descarga y su correo. Cualquier correo puede descargar el paquete de cualquier dorsal, solo con el límite de intentos del pago: las vistas previas ya son públicas y el organizador pagó por todas.
- **Sin cupones ni orden manual:** no hay nada que descontar ni que cobrar.
- **En el libro no entra nada por cada descarga,** porque nadie paga. El ingreso de la plataforma es el pago de cada paquete, registrado una vez.
- **Los fotógrafos** suben sus fotos como en cualquier evento y en su panel ven las descargas, sin plata: cobran siempre por fuera, con el organizador.

**El organizador compra sus paquetes (tarea 1.28b)**

- **Precios, en Admin → Comisiones:** un precio base por foto ($700), unos paquetes predefinidos con su descuento (1.000 fotos con 5%, 2.500 con 10% y 5.000 con 15%) y «Arma tu cupo», desde un mínimo de fotos (200) al precio base. El precio incluye la comisión de la pasarela: el organizador ve un solo valor.
- **El mínimo de la plataforma se respeta al final:** después del descuento y de la comisión de la pasarela, la plataforma nunca se queda con menos del mínimo por foto ($580, lo que da el 12% del paquete mínimo de $30.000 si cada competidor se lleva el suyo). Si un descuento lo baja, el precio se corta en ese mínimo.
- **El organizador activa el modo él mismo,** en borrador, al comprar su primer paquete:
    - **En línea:** con la pasarela del checkout. El paquete se suma al cupo y el evento queda patrocinado cuando la pasarela aprueba el pago.
    - **Por transferencia,** mientras se resuelve la facturación: sube el comprobante (imagen o PDF, privado) y el paquete queda «En revisión». El superadmin lo aprueba (se suma al cupo y el evento queda patrocinado) o lo rechaza con un motivo; el organizador recibe un correo en los dos casos. Un interruptor en Comisiones, «Aceptar transferencias», la apaga: desde ahí solo se paga en línea.
    - Mientras haya un paquete en revisión, el evento no se publica.
- **Publicar:** un evento patrocinado no se publica sin al menos un paquete aprobado, para que ningún fotógrafo se inscriba en un evento que nunca va a tener cupo.
- **Después de publicar:** el organizador compra más paquetes, en línea o con comprobante, para agrandar el cupo. Cambiar el modo sigue siendo solo del superadmin (arriba).
- **El superadmin** sigue activando el modo y dando paquetes a su criterio, con el monto acordado por fuera o sin pago («Acordado con el organizador»).
- **Sin devolución:** al comprar, el organizador acepta que las fotos que no se usen se pierden.
- **Facturación, por fuera de la plataforma:** Finanzas lista los paquetes pagados con el organizador y su NIT, para facturarlos.

## 4. Flujos principales

### 4.1 Organizador crea evento

1. Crea el evento en borrador: nombre, deporte, fecha, hora de inicio, ciudad, lugar y portada.
2. Configura las reglas (3.1).
3. Publica el evento. Desde ese momento los fotógrafos pueden inscribirse.
4. Cuando la primera foto del evento queda lista (en `ready`, con sus dorsales leídos), el evento pasa a `selling` (tarea 1.10).

Detalles:

- Solo crea eventos quien tiene el rol `organizer` (organizador aprobado). Cada organizador ve y edita solo los suyos.
- **Deporte:** se elige de una lista que administra el admin (tabla `sports`). El admin puede crear deportes, renombrarlos y desactivarlos. Un deporte desactivado no aparece al crear eventos, pero los eventos que ya lo usan lo conservan.
- **Fecha:** de mañana en adelante, al crear el evento o al cambiarle la fecha. Las inscripciones de fotógrafos cierran a más tardar el día antes, así que un evento de hoy o pasado no tendría quién lo fotografíe. Un evento que ya pasó conserva su fecha mientras no la cambien. Si el organizador fijó un cierre de inscripciones, el evento no puede moverse a ese día o antes. **Excepción:** el superadmin (§2.2) crea eventos de hoy en adelante. Un evento de hoy no recibe inscripciones (ya cerraron), pero el superadmin invita a los fotógrafos (§4.2).
- **Portada:** se sube del navegador directo a Spaces con URL prefirmada, como las fotos. Un job encolado (cola `images`) genera las versiones WebP públicas en varios anchos. Lleva crédito obligatorio («Foto: Nombre», ver `docs/BRAND.md` §8).
- **Slug:** sale del nombre más el año de la fecha (`media-maraton-del-meta-2026`), con sufijo si ya existe. Se recalcula mientras el evento está en borrador y queda fijo al publicar, para no romper los enlaces. La página pública vive en `/eventos/{slug}` (tarea 1.12).
- **Hora de inicio** (`start_time`, hora de Colombia): obligatoria: desde esa hora se suben las fotos (§4.2). Los eventos creados antes de pedirla la completan al editarlos o para publicar.
- **Dorsales (tarea 1.23, §12 decisión 24):** la casilla «Este evento usa dorsales» (`events.uses_bibs`) viene marcada. Si el evento no tiene dorsales (un festival), el organizador la desmarca: no se leen dorsales (§5), no hay búsqueda por dorsal, pestaña «Dorsales» ni rango de dorsales en las reglas, y el competidor encuentra sus fotos con un selfie y compra fotos sueltas o el paquete de su cara (§3.3). Se puede cambiar en cualquier momento: la lectura de dorsales sigue el valor al procesar cada foto, y las páginas lo siguen de inmediato. Los dorsales y el rango ya guardados se conservan.
- **Publicar** exige nombre, deporte, fecha, hora de inicio, ciudad, lugar, portada procesada y su crédito, y las reglas configuradas (§3.1).
- **Después de publicar** se puede editar todo menos el slug. Un evento publicado no se despublica ni se borra; el organizador solo borra sus borradores.
- **Cancelar un evento publicado (1.41), solo el superadmin:** para el evento que el organizador canceló después de publicarlo. En Eventos (`/admin/events`, solo en el menú del superadmin) busca el evento por su nombre y lo cancela con un motivo, escribiendo el nombre del evento para confirmar. El diálogo dice de antemano qué va a pasar:
    - **Sin fotos, órdenes (de ningún estado) ni paquetes patrocinados, se borra del todo:** con sus reglas, sus inscripciones, sus cupones (nadie los usó) y su portada. Sin fotos no tiene caras ni colección de Rekognition.
    - **Si tiene alguno, queda oculto** (`EventStatus::Cancelled`, con `cancelled_at`, `cancelled_by` y `cancellation_reason`), porque borrarlo se llevaría las compras y el libro: no tiene página pública, no sale en el inicio, en la página de enlaces ni en las búsquedas, no vende (tampoco una orden pendiente: «El evento se canceló»; un pago que ya estaba en la pasarela se entrega) y no recibe inscripciones ni fotos. Quien compró conserva sus fotos en Mis compras y lo vendido sigue contando en el libro. El organizador lo ve en Mis eventos como «Cancelado», en solo lectura: solo su pestaña de Ventas. En Dorsales del admin ya no aparece.
    - **En los dos casos**, a cada fotógrafo inscrito (aprobado o pendiente, no el organizador) le llega un correo de que el evento se canceló, y queda en el log quién lo hizo, el motivo y cuántas fotos, órdenes y fotógrafos tenía. No tiene vuelta atrás.
- El paso a `closed` está pendiente (ver §12).

### 4.2 Fotógrafo sube fotos

1. Se inscribe al evento. Si el evento es `approval`, espera aprobación.
2. Abre el subidor, que muestra el cupo restante.
3. El navegador pide al backend un lote de URLs prefirmadas.
4. El navegador sube los archivos directo a Spaces (en paralelo, con reintentos).
5. El backend confirma cada archivo y crea `photos` en estado `uploaded`, lo que dispara el pipeline (sección 5).
6. El fotógrafo no tiene que hacer nada más: solo sube y cobra. Las caras resuelven buena parte de lo que el OCR no leyó o leyó mal (1.11c), y lo que queda dudoso lo identifican el organizador del evento o el admin (tarea 1.11).

Detalles de la inscripción (tarea 1.6):

- **Solo fotógrafos verificados** (§2.2), también en eventos `open`. Al que no lo está, la página del evento le muestra qué le falta: perfil con documento, cuenta de pago y la revisión del admin.
- **Ventana:** el evento tiene que estar `published` o `selling` y no haber pasado el cierre de inscripciones (`enrollment_deadline`, o el día antes del evento hasta la medianoche si no se fijó). Después del cierre no hay inscripciones nuevas, ni aprobaciones, rechazos ni retiros.
- **Invitar (solo el superadmin, en sus eventos):** desde «Fotógrafos» escribe el correo de un fotógrafo verificado y queda aprobado de una vez, también después del cierre, si hay cupo y el evento está `published` o `selling`. Una solicitud pendiente o rechazada pasa a aprobada. Le llega el correo de aprobado y queda en el log. Las inscripciones siguen cerradas, así que el invitado no se retira por su cuenta.
- **Retirar después del cierre (solo el superadmin, en sus eventos):** puede retirar a un fotógrafo aprobado, también si ya subió fotos. El motivo es obligatorio: se guarda en la inscripción, le llega por correo y queda en el log con quién lo retiró y cuántas fotos tenía. Las fotos que ya subió siguen a la venta y sus ventas le cuentan como siempre; no sube más. Si alguna foto no debe venderse, el admin la oculta (Fotos ocultas).
- **Instrucciones:** si el evento tiene `guidelines`, se muestran antes de inscribirse y el fotógrafo tiene que aceptarlas. Se guarda cuándo las aceptó.
- **Modos:** en `open` la inscripción queda aprobada al instante si hay cupo. En `approval` queda pendiente y se avisa por correo al organizador, que aprueba o rechaza; al fotógrafo le llega un correo con la decisión.
- **Cupo:** solo los aprobados ocupan cupo. En `approval` puede haber más solicitudes pendientes que cupos, pero aprobar exige un cupo libre. Inscribirse y aprobar bloquean el evento para que dos fotógrafos no tomen el mismo cupo.
- **Rechazo y retiro:** el motivo es opcional y le llega al fotógrafo. El organizador también puede retirar a un fotógrafo aprobado, mientras las inscripciones sigan abiertas, y eso libera el cupo. Quien fue rechazado o retirado no vuelve a pedir cupo en ese evento, pero el organizador puede aprobarlo después.
- **El fotógrafo se retira** (cancela su solicitud o deja su cupo) mientras las inscripciones sigan abiertas y no haya subido fotos. Puede volver a inscribirse antes del cierre.
- **El organizador en su propio evento:** si también es fotógrafo verificado, su inscripción se aprueba sola (nadie revisa su propia solicitud) y ocupa cupo como las demás.
- Si el modo cambia de `approval` a `open`, las solicitudes pendientes siguen pendientes hasta que el organizador las resuelva.

Detalles de la subida (tarea 1.7):

- **Quién:** solo los fotógrafos aprobados en el evento, también el organizador inscrito en su propio evento.
- **Ventana:** el evento tiene que estar `published` o `selling`. La subida abre a la hora de inicio del evento (antes no hay fotos de la carrera) y cierra al terminar el día límite de subida (`upload_deadline`, 23:59:59) o a la hora que fijó el organizador (1.32). Como las inscripciones cierran a más tardar el día antes, nadie se retira ni es retirado después de subir fotos (§12, decisión 13).
- **Archivos:** solo JPEG, hasta 40 MB por foto. El navegador pide URLs prefirmadas en lotes de hasta 50 fotos, válidas 15 minutos, y sube cada original a `events/{evento}/photos/{fotógrafo}/originals/{uuid}.jpg`, privado.
- **Confirmación:** una por foto. Se comprueba que el archivo exista y no pese de más, y cuenta la hora en que terminó de subir, no la de la confirmación: una foto que llegó antes del cierre no se pierde porque la confirmación tardó. Confirmar dos veces la misma foto no la duplica. Un archivo que no se acepta se borra.
- **Cupo** (`max_photos_per_photographer`): cuenta las fotos confirmadas (`event_photographers.photos_count`). Pedir URLs no reserva cupo: se rechaza el lote que no cabe en lo que queda, y la confirmación vuelve a validar el cupo con la inscripción bloqueada. Si el pipeline descarta una foto duplicada (1.9), libera su cupo.
- Se guardan el nombre del archivo en la cámara (para que el subidor no lo vuelva a subir y para la revisión de dorsales) y su peso.
- Los archivos que se suben y nunca se confirman los borra `uploads:prune` (1.20), cada día, después de un día sin foto. Una regla de ciclo de vida de Spaces no sirve: filtra por prefijo, y los confirmados comparten el suyo.
- **Subida a nombre de un fotógrafo (1.38), solo el superadmin:** para el caso raro de unas fotos que el fotógrafo no subió (por ejemplo, un comprador que no compra el paquete hasta que aparezcan). En Ventas → el evento, «Subir fotos por un fotógrafo» (`/admin/events/{evento}/photos/upload`): elige uno de los fotógrafos aprobados del evento y sube con el mismo subidor. Solo con el evento publicado o en venta.
    - **Se salta** la ventana de subida: sirve también con la subida cerrada.
    - **No se salta** el cupo por fotógrafo, el cupo del evento patrocinado (lo paga el organizador) ni lo que el fotógrafo tiene que aceptar (el compartido del evento y el modo patrocinado): aceptarlo es del fotógrafo.
    - **Las fotos son del fotógrafo:** cuentan en su cupo y en el ranking, salen en sus fotos y gana por sus ventas. La foto guarda quién la subió (`photos.uploaded_by`) y queda en el log.
    - **Con la subida cerrada,** los paquetes que ya se repartieron no cambian su reparto (§3.3): si la foto les llega, el comprador la recibe y el fotógrafo no cobra por ella en ese paquete. Un paquete que se compra después, con la foto ya lista, sí la cuenta al repartirse. Por eso se le avisa al comprador cuando ya ve las fotos, no antes.

Detalles del subidor (tarea 1.8):

- **Dónde:** en la página del evento del fotógrafo aprobado, botón «Subir fotos» (`/photographer/events/{slug}/photos/upload`). Con la subida cerrada la página dice cuándo abre o que ya cerró.
- **Elegir:** en el computador se arrastra la carpeta del evento (con sus subcarpetas) o se elige con «Elegir carpeta»; en el celular se eligen las fotos de la galería.
- **Lo que se salta,** con un resumen para el fotógrafo: lo que no es JPEG (RAW, vídeo, archivos de la cámara), lo que pesa más de 40 MB y lo que ya subió. Una foto ya subida se reconoce por **nombre en la cámara y peso**: con el nombre solo, dos cámaras con `IMG_0001.JPG` chocarían.
- **Cupo:** si la selección no cabe, se suben las primeras en orden de nombre (como las numera la cámara) y el resto queda como «no caben en tu cupo».
- **Cola:** 3 subidas en paralelo. Las URLs prefirmadas se piden por lotes pequeños a medida que avanza la cola, para que no venzan esperando turno, y se renuevan si vencen.
- **Reintentos:** los errores de red y del servidor se reintentan solos hasta 3 veces (1 s, 3 s, 9 s). Lo que el servidor rechaza (cupo lleno, subida cerrada) no se reintenta: la foto queda con el motivo y un botón para reintentarla, y «Reintentar todas» si son varias.
- Si quedan fotos subiendo, el navegador avisa antes de salir de la página. Al volver, se arrastra la misma carpeta y el subidor salta las que ya están.
- Sin miniaturas en la lista: decodificar cientos de JPEG grandes en el celular haría lento el subidor.

### 4.3 Competidor compra

1. Entra al evento y escribe su dorsal, o sube un selfie (1.12b).
2. Ve la galería de sus fotos con marca de agua y la oferta de paquete arriba.
3. Agrega fotos sueltas o el paquete al carrito y paga.
4. El webhook de la pasarela confirma el pago. Se crean los derechos de acceso y los movimientos en el libro contable.
5. Recibe un correo con el enlace a "Mis compras". Las descargas usan URLs temporales firmadas. En Fase 2 también llegan por WhatsApp.

**Orden manual (solo el superadmin):** si un comprador no puede pagar en la plataforma y le paga directo al superadmin (transferencia, Nequi o efectivo), el superadmin busca sus fotos como lo haría el comprador (por dorsal o con su selfie), arma el carrito y en el resumen usa «Registrar pago manual»: el correo del comprador, cómo pagó, la referencia (opcional), el monto recibido (tiene que ser el total) y que el comprador aceptó los términos. La orden queda pagada a nombre de ese correo (la cuenta se crea o se vincula como en el checkout), con un pago `manual` aprobado y sin comisión de pasarela, y sigue el camino de siempre: derechos de descarga, reparto en el libro (la plataforma cobró, así que los fotógrafos reciben su parte en la liquidación) y el correo al comprador con sus fotos. El retracto y Devoluciones funcionan igual. Queda en el log. Los fotógrafos no hacen órdenes manuales: el dinero quedaría de su lado, con saldos negativos y paquetes de otros fotógrafos que cruzar.

Cuándo se ve y se vende qué (§12, decisión 14):

- **Las fotos se ven y se venden sueltas apenas existen:** desde que algún fotógrafo sube fotos y la búsqueda del competidor (por dorsal o por selfie) tiene resultados. No importa si la preventa está abierta. Salvo que el organizador programe la apertura de ventas o la haga manual (§3.1, 1.33): antes de abrir solo se vende el paquete en preventa y, sin preventa, no se muestran fotos.
- **La preventa abre con la primera foto del evento y cierra a la hora que fije el organizador o, si no fija ninguna, con la subida** (§3.1). Con apertura de ventas programada o manual, cierra al abrir las ventas (1.33). Mientras tanto el competidor que ya tiene fotos elige entre las sueltas, a su precio normal, o el paquete al precio de preventa. El paquete incluye también las fotos que los demás fotógrafos suban después.
- **El paquete se vende solo a quien ya tiene fotos** (§3.3), en preventa o no: un dorsal sin fotos espera a que aparezca la primera suya.
- **El precio de preventa aplica solo al paquete,** nunca a las fotos sueltas. Al cerrar la preventa el paquete vuelve a su precio normal.
- **Una foto, varios competidores:** si en la foto salen varios competidores con su dorsal confirmado (dos amigos abrazados), aparece al buscar cada dorsal y se vende a cada uno por su lado: cada comprador paga su foto suelta o la recibe en su paquete.
    - Solo cuenta el dorsal confirmado. Si el de uno está confirmado y el del otro solo sugerido, la foto se muestra y se vende al primero, y al segundo no le aparece hasta que el organizador o el admin confirmen su dorsal (1.11). Mientras tanto la foto tampoco está en el apartado de no identificadas, porque ya tiene un dorsal confirmado. Si su cara ya tiene ese dorsal en otras fotos, la identificación por cara lo confirma sola (1.11c), y la búsqueda por selfie lo encuentra aunque su dorsal siga sin confirmar (1.12b).
- **Fotos no identificadas:** son las fotos en `ready` sin ningún dorsal confirmado (el OCR no lo leyó, o solo lo sugirió y todavía nadie lo confirma). La página del evento tiene un apartado para verlas, donde el competidor revisa si sale en alguna, y se venden sueltas a su precio normal (1.12).
- **Ejemplo:** la subida cierra el lunes. Los del 5K terminan a las 9 a. m. y a las 11 a. m. el fotógrafo A ya subió sus fotos: con la primera abrió la preventa. Juanita busca su dorsal y ve las fotos de A: puede comprar una suelta o el paquete en preventa. Las fotos que suba B por la tarde se suman a su paquete, y lo que pagó se reparte entre A y B (ver §12, decisión 12). Pedro todavía no tiene fotos: no puede comprar el paquete hasta que aparezca la primera suya. Si la compra el martes, ya paga el precio normal.

Detalles de la página pública (tarea 1.12):

- **Rutas,** con cuenta o sin ella: `/eventos/{slug}` (el evento con su buscador), `/eventos/{slug}/resultados?dorsal=` y `/eventos/{slug}/sin-identificar`. Se ven los eventos publicados, en venta o cerrados; un borrador no existe para el público.
- **Búsqueda por dorsal:** el número se normaliza como lo guarda el OCR (`BibNumber`: «#0612» es 612). Si el evento tiene rango, el buscador avisa antes de buscar un dorsal fuera de él. Lo que no es un número vuelve a la página del evento con el error.
- **Resultados:** las fotos en `ready` con ese dorsal confirmado, lo haya leído el OCR, puesto el organizador o el admin, o dado la cara. En el orden en que se tomaron y sin paginar, porque el paquete las cubre todas.
- **«¿Cuál eres tú?» (1.36):** si el dorsal tiene caras (§3.3), primero se muestran sus caras (hasta 6, de la que más veces tiene el número leído encima a la que menos; no cuenta quien tiene otro dorsal asignado a mano, porque ya se confirmó que no lleva este: el «026» leído sobre la cara del 319 en una foto de grupo), recortadas de la vista previa con marca de agua y con cuántas fotos tiene cada una. De cada persona se muestra la cara más grande de las que tienen ese dorsal leído encima, y si no tiene ninguna, su cara más grande (1.37): si la cara juntó a dos personas parecidas, su cara más grande puede ser la de la otra. Con una sola: «¿Eres tú?» y «Sí, soy yo». Debajo, «¿No eres ninguna de estas personas?» lleva al selfie. La cara elegida queda en la sesión (`POST /eventos/{slug}/resultados/cara`, nunca en la URL ni con el id de la persona), una por dorsal (`BibFaceChoices`, las de los últimos 20 dorsales): así quien compra los paquetes de varios competidores (sus hijos, su equipo) los lleva en una sola orden, y elegir otra cara para el mismo dorsal reemplaza la anterior. La página muestra «Tus fotos»: su cara, «No soy yo» (vuelve a preguntar en ese dorsal; las caras de los otros dorsales siguen elegidas), la oferta del paquete con sus fotos y, aparte, «Más fotos donde podrías salir», las demás con su dorsal confirmado, que se compran sueltas.
- **El paquete** se ofrece arriba con su precio vigente (`Event::packagePriceAt()`). Durante la preventa muestra el precio normal tachado y hasta cuándo dura, con fecha y hora. Un dorsal sin fotos no ve la oferta: la página dice que todavía no hay fotos (§3.3).
- **Fin de ventas:** después de `sales_end_at` la página, la búsqueda y las fotos siguen a la vista, pero ya no se ofrece comprar y se avisa que las ventas cerraron.
- **Fotos no identificadas** (§4.3): 24 por página, en el orden en que se tomaron, también las revisadas sin dorsal visible. Se compran sueltas.
- **Lo que llega al navegador:** solo las vistas previas con marca de agua, con el crédito del fotógrafo (su nombre público). Nunca el thumb (no lleva marca), la versión para OCR ni el original.
- **Página del evento:** fotos listas, fotógrafos con fotos, fotos sin identificar con enlace a su apartado, y 12 fotos de muestra. La búsqueda por selfie se agrega en la 1.12b.
- **Evento sin dorsales (1.23, §4.1):** no hay buscador por dorsal ni la cifra de fotos sin identificar. «Buscar con un selfie» es la acción principal (botón lleno, con el mismo aviso y Turnstile), y el enlace «Ver todas las fotos del evento» lleva al apartado de no identificadas, que muestra todas las fotos listas del evento, con el título «Todas las fotos del evento», 24 por página como siempre. `/eventos/{slug}/resultados` vuelve a la página del evento.
- **Inicio:** los 24 eventos públicos de fecha más reciente, con enlace a su página; el contador suma las fotos listas y los eventos públicos, y «Así de rápido» toma el precio de foto más bajo.
- **Carrito:** hasta la 1.13 vive en el navegador y es de un solo evento, porque cada orden es de un evento: agregar algo de otro evento empieza un carrito nuevo, y se avisa. El botón de pagar queda desactivado.

Detalles de la búsqueda por selfie (tarea 1.12b):

- **Dónde:** en la página del evento, debajo del buscador por dorsal, un botón «Buscar con un selfie» con el aviso corto y el enlace a los términos (§6). Al elegir la foto se busca de una vez. También aparece en los resultados por dorsal sin fotos (quizás su dorsal no se leyó) y en los del selfie sin resultados. Solo se ofrece si el evento tiene fotos listas y todavía conserva sus caras (sin `faces_deleted_at`).
- **Rutas,** con cuenta o sin ella: `POST /eventos/{slug}/selfie` busca y `GET /eventos/{slug}/selfie` muestra el resultado. Sin una búsqueda en la sesión, vuelve a la página del evento.
- **La búsqueda:** el selfie se reduce como en «borrar mis datos» y se busca solo en la colección del evento, con el umbral que une las caras de una persona (95%) y sin el filtro de calidad. Deja su registro en `face_consents` (`purpose = search`, con el evento). Si el evento todavía no tiene colección, no encuentra nada. Máximo 100 búsquedas por hora desde la misma IP (1.22: en un festival muchos corredores comparten la IP del wifi o del operador móvil), y pide Turnstile.
- **El resultado** (las personas encontradas, de la más parecida a la menos, y las caras borrosas sin persona) se guarda en la sesión, nunca en la URL: con el id de una persona en un enlace, cualquiera podría recorrerlos y ver agrupadas por cara las fotos de un desconocido. Las fotos se calculan al mostrarlo, así entran las que se registren después.
- **Qué fotos:** las fotos en `ready` donde sale la cara de las personas encontradas o una de sus caras borrosas, también las que no tienen su dorsal legible. Si su persona tiene dorsal, también las de ese dorsal confirmado.
- **Su persona y su paquete:** su persona es la de la coincidencia más parecida, y el paquete es el de su cara: sus fotos y, si tiene dorsal (`face_people.bib_number`), las de ese dorsal leído sin cara (§3.3, 1.36). Las de su dorsal unido a la cara de otra persona van aparte. Las fotos que el paquete no cubre (las de otra persona que se le parece, como el mismo corredor que la cara no unió entre dos puntos, o una cara borrosa sin persona) y sus fotos donde todavía no está confirmado su dorsal, se muestran aparte, en «Más fotos donde podrías salir», y se compran sueltas. Al agregar el paquete, salen del carrito las fotos sueltas que cubre, también las que se agregaron desde otra página. Si solo encontró caras borrosas sin persona, o el paquete no cubre ninguna foto, no hay paquete.
- **Calibración:** con 40 personas del evento de la prueba, usando de selfie un recorte de su cara (también en espejo, como lo guarda la cámara frontal), la persona más parecida fue siempre la suya y no apareció nadie más. Lo único extra fue la misma persona partida en dos y una cara borrosa suya. Falta probarlo con selfies reales de celular.

Detalles del carrito y la orden (tarea 1.13):

- **Flujo:** «Ir a pagar» envía el carrito del navegador (`POST /eventos/{slug}/carrito`), que queda en la sesión. El resumen (`GET /eventos/{slug}/pagar`) lo valida y le pone los precios del servidor. «Confirmar orden» (`POST /eventos/{slug}/pagar`) crea la orden pendiente y lleva a su página (`/ordenes/{id}`). Con cuenta o sin ella.
- **Las fotos de cada paquete:** al confirmar la orden quedan guardadas las que cubre en ese momento (`order_item_photos`, §3.3).
- **Precios:** los pone el servidor, nunca el carrito. La foto suelta va siempre a su precio normal y el paquete al de `Event::packagePriceAt()`. Si al confirmar el total ya no es el del resumen (cerró la preventa, se ocultó una foto), vuelve al resumen con un aviso en vez de cobrar otra cosa. La orden guarda el precio de cada ítem.
- **Lo que se quita del carrito,** con su motivo y una sola vez:
    - la foto que ya no se vende (de otro evento o que ya no está en `ready`);
    - el paquete de un dorsal que no tiene fotos listas (§3.3);
    - lo repetido;
    - la foto suelta que un paquete del mismo carrito ya incluye, con la fórmula de acceso (§7);
    - el paquete por cara que no se puede verificar (abajo).
    - El carrito del navegador se ajusta al resumen: pierde lo quitado y toma los precios de hoy.
- **Paquete por cara:** se vende solo a una persona de la sesión: la de su búsqueda por selfie (`SelfieMatch`, la primera persona que todavía existe, no cualquiera de las parecidas) o una de las caras que eligió, una por dorsal (`BibFaceChoices`, si todavía es una de las de ese dorsal, 1.36). Varios paquetes de personas de dorsales distintos van en la misma orden. El selfie sigue recordando solo la última búsqueda del evento. Si venció, o es de otra persona, se quita y se pide buscarse otra vez. El ítem guarda la persona y su dorsal. El paquete solo del dorsal no se vende si el dorsal tiene caras: se pide elegir la suya. Una persona que está en una orden no se borra aunque se quede sin caras (1.11b): solo queda su id y su dorsal, sin datos faciales. Cuenta también una orden pendiente o vencida, porque todavía se puede pagar (§9).
- **Comprador (§12, decisión 7):** con sesión compra su cuenta. Sin sesión da su correo y acepta los términos: si el correo ya tiene cuenta, la orden queda en ella, sin iniciar sesión ni decir que existía; si no, se crea una cuenta sin contraseña, con el rol `athlete`, el nombre provisional de la parte del correo antes de la @ y la versión de los términos que aceptó (`users.terms_version`, `terms_accepted_at`).
- **La orden** es de un solo evento, nace `pending` y no se crea después del fin de ventas. Su página la ve la cuenta que compró o, sin sesión, quien la creó en ese navegador (lo recuerdan la sesión y, si compró sin cuenta, una cookie cifrada de 30 días, aunque la sesión venza: 1.26); para los demás no existe. Muestra lo comprado, el total y el estado, y el pago (§9, 1.14).
- **Límite:** sin sesión, 60 confirmaciones por hora desde la misma IP, porque cada una puede crear una cuenta con cualquier correo (eran 10 hasta la 1.22, que lo subió para los festivales); con sesión, 10 por cuenta, para no frenar a los demás compradores de la misma red.
- **Cuentas con compras:** no se borran desde la app (Ajustes → eliminar cuenta), tampoco las de fotógrafos con fotos: las órdenes y las fotos se conservan (§12, decisión 10).

Detalles de «Mis compras» (tarea 1.16):

- **Entrar sin contraseña:** `/entrar-con-correo` pide el correo y envía un enlace. La página responde lo mismo, y tarda lo mismo, exista o no la cuenta (la búsqueda y el envío van en la cola), y acepta 5 pedidos por hora por correo y 100 por IP (1.22), con Turnstile. Sirve para todas las cuentas: una con doble factor pasa después por el paso del código. («Olvidé mi contraseña» ya da la cuenta a quien controla el correo, así que el enlace no agrega riesgo.)
- **El enlace** (`LoginLink`) va firmado, con el hash del correo (deja de servir si la cuenta cambia de correo), y sirve una sola vez: los usados quedan en `login_link_uses`, en la base y no en la caché, hasta que vencen (`model:prune`). Todo lo que se revisa sale de la URL firmada, nunca del cuerpo del POST, y la cuenta se busca después de revisar la firma. Abrirlo muestra un botón «Entrar», y es el botón el que inicia sesión: los antivirus del correo abren los enlaces y no deben gastarlos. Al entrar, el correo queda verificado. El que se pide vence en 30 minutos (`login_link_minutes`); el del correo de compra, en 7 días (`purchase_link_days`). Gastado o vencido, la página ofrece pedir otro.
- **El correo de compra** (paso 5): sale una vez por orden, cuando la cola crea sus derechos (`RecordSale`). El botón entra a las fotos del evento en «Mis compras». Si compró un paquete y la subida no ha cerrado, dice que siguen llegando fotos hasta el cierre. Si no le llegó, desde Ventas el admin lo reenvía y el superadmin corrige un correo mal escrito (1.26); si el correo correcto ya tiene cuenta, le pasa la compra a esa cuenta (1.45).
- **`/mis-compras`:** los eventos donde la cuenta compró, del más reciente al más antiguo, con cuántas fotos puede descargar. `/mis-compras/{slug}` muestra cómo va cada paquete (le siguen llegando fotos o completo) y todas sus fotos con «Descargar». Solo cuentan las órdenes pagadas. El panel del competidor (`/dashboard`) lleva aquí, y «Mis compras» está en el menú de todos los roles. El encabezado público tiene, con sesión, el menú de la cuenta (Mis compras, Mi panel si vende, organiza o administra, Ajustes y Cerrar sesión): es la salida del competidor, que no pasa por el panel. «Vende tus fotos» solo se muestra sin sesión, porque lleva al registro y el rol de fotógrafo se elige al registrarse (§2.1).
- **Las miniaturas** son el thumb sin marca de agua. **La descarga** pasa por el servidor, que aplica la fórmula de acceso (§7, `PhotoAccess`; a los demás les responde que no existe) y redirige a una URL temporal del original, de 5 minutos (`download_minutes`), que se baja como `{slug}-{id}.jpg`. Una foto suelta pagada se descarga siempre; un paquete, solo sus fotos listas (`ready`). Desde la 2.11 también se pueden bajar todas en un ZIP (ver «Descargar todas»). En iPhone, el botón es «Guardar en Fotos» (1.26). Al tocar una foto se ve en grande con su vista previa con marca de agua, con el botón debajo; verla no cuenta como descarga (1.30).
- **Descargar todas (2.11):** con dos fotos o más, `/mis-compras/{slug}` ofrece «Descargar todas (N fotos)». El ZIP lleva las mismas fotos que se bajan una a una (la fórmula de acceso, en todas las órdenes pagadas de la cuenta en el evento), sin comprimir y con el nombre de siempre, `{slug}-{id}.jpg`. Se arma en la cola `zips` (`BuildPhotoArchiveJob`, hasta 30 minutos): mientras tanto la página dice «Preparando tu ZIP…» y se actualiza sola, y al terminar llega un correo con el enlace a «Mis compras». Si ya hay un ZIP listo o armándose con las mismas fotos, se entrega ese; si cambiaron (llegaron fotos al paquete, se deshizo una orden), se arma otro. El ZIP queda en Spaces `archive_hours` (24 horas) y después se borra (`model:prune`). La descarga pasa por el servidor y redirige a una URL temporal de 5 minutos, `{slug}-fotos.zip`; **cuenta como descargar cada foto que lleva**, en cada orden pagada que la cubre, así que esas órdenes pierden el retracto. Si una orden se deshizo después de armarlo, ese ZIP ya no se entrega. Solo está en «Mis compras», con sesión: no en la página de la orden pagada. En iPhone el ZIP se guarda en Archivos; para la galería sigue «Guardar en Fotos».
- **La orden pagada** muestra sus fotos para descargar en el navegador que la creó, también sin sesión: solo lo que se pagó en ella. Mientras la cola crea sus derechos, dice «Preparando tus fotos» y se actualiza sola. En esa página nunca se inicia sesión: el correo pudo darlo cualquiera.
- **Contraseña:** quien no tiene la crea en Ajustes → Seguridad, sin la actual y sin confirmar contraseña para entrar a la página. La verificación en dos pasos y las llaves de acceso aparecen cuando ya la tiene. El nombre provisional se cambia en Ajustes → Perfil.

## 5. Pipeline de procesamiento de fotos

Todos los pasos son Jobs encolados, idempotentes y con reintentos.

```
uploaded
  └─ ProcessPhotoJob
       ├─ leer EXIF (taken_at, cámara, exposición)
       ├─ hash perceptual → descartar duplicados del mismo fotógrafo (status = duplicate)
       ├─ thumb 400px (sin marca)                  → público
       ├─ previews hasta 1200px + marca de agua    → públicos
       ├─ versión para OCR 1920px (sin marca)      → privada
       └─ status = processed
  └─ DetectBibsJob
       ├─ Rekognition DetectText sobre el preview (sin marca de agua*)
       ├─ quedarse con tokens numéricos dentro de [bib_min, bib_max]
       ├─ guardar en bib_detections (número, confianza, bbox, source=ocr)
       └─ status = ready
  └─ IndexFacesJob (1.11b)
       ├─ Rekognition IndexFaces en la colección del evento
       ├─ guardar en face_detections (FaceId, bbox, nitidez)
       ├─ unir cada cara a su persona del evento (face_people)
       └─ asociar cada dorsal leído a la cara que está encima
  └─ IdentifyBibsByFace (1.11c)
       ├─ dorsal de cada persona; números que no son dorsales
       ├─ corregir lecturas y dar el dorsal a fotos sin dorsal legible (source=face)
       └─ lo dudoso queda suggested para la revisión de la 1.11
```

\* Para el OCR se usa una versión intermedia sin marca de agua. Las imágenes enviadas a la IA nunca son el original de alta resolución, para controlar el costo.

Detalles de `ProcessPhotoJob` (tarea 1.9):

- **Cuándo:** `ConfirmPhotoUpload` lo encola en la cola `images` al crear la foto; confirmar dos veces no lo repite. Solo trabaja fotos en `uploaded` y escribe siempre en las mismas rutas, así que un reintento no duplica nada.
- **Solo JPEG:** el archivo se decodifica únicamente como JPEG, nunca dejando que ImageMagick adivine el formato. Se decodifica a escala reducida (lo justo para la versión de OCR), así un original de 45 MP no ocupa cientos de MB.
- **EXIF:** `taken_at` sale de `DateTimeOriginal`, en hora de Colombia. En `photos.exif` se guardan diafragma, obturación, ISO, focal, cámara, lente, hora de toma y fracciones de segundo, para la línea del visor (`docs/BRAND.md` §8). Las versiones públicas no llevan EXIF ni GPS.
- **Duplicados:** se descarta una foto cuando el mismo fotógrafo ya subió en el mismo evento una que se ve igual (phash a 2 bits o menos) **y** se tomó en el mismo instante, con fracciones de segundo. Una ráfaga se parece mucho, pero cada cuadro tiene su instante, así que no se descarta. Sin EXIF, dos fotos sin hora de toma cuentan como del mismo instante. La foto descartada queda en `duplicate`: se borra su original, no se generan versiones y libera su cupo. La fila se conserva para que el subidor (1.8) no la vuelva a subir. Las fotos de otros fotógrafos o de otros eventos nunca son duplicados.
- **Versiones** (rutas en `App\Support\EventPhoto`): thumb con lado corto de 400 px, sin marca de agua (lo ve el fotógrafo al revisar sus fotos); vistas previas con lado largo de 480, 800 y 1200 px con marca de agua (una foto más pequeña tiene una sola, de su tamaño), y versión para OCR de 1920 px, sin marca y privada. Los WebP públicos usan calidad 86 desde 1080 px y 80 por debajo.
- **Marca de agua:** ver `docs/BRAND.md` §8. Usa el texto del evento (`watermark_text` o, si está vacío, el nombre de la plataforma).
- **Errores:** un archivo que no es un JPEG legible queda en `failed`, conserva el original para revisarlo y libera su cupo. Si falla la infraestructura (Spaces no responde), se reintenta 3 veces; al agotarse la foto se queda en `uploaded` con su cupo, porque es válida, y el rescate de fotos atascadas la vuelve a encolar (1.10b).

**Umbrales:** se aceptan detecciones con confianza ≥ 80%. Las que estén entre 60% y 80% quedan como `suggested` para que el organizador o el admin las revisen. Por debajo de 60% se descartan.

Detalles de `DetectBibsJob` (tarea 1.10):

- **Cuándo:** `ProcessPhotoJob` lo encola en la cola `images` al dejar la foto en `processed`; las fotos `duplicate` o `failed` no pasan por aquí. Solo trabaja fotos en `processed`.
- **Qué se manda:** la versión para OCR (1920 px, sin marca de agua, alrededor de 1 MB), como bytes, porque Rekognition no lee de Spaces. Nunca el original. Se pide a Rekognition solo palabras desde 60% de confianza.
- **Qué cuenta como dorsal:** solo las palabras (no las líneas, que las repiten) que son números, con puntuación a las orillas permitida (`#123`, `123.`). Se guardan sin ceros a la izquierda (`0042` es `42`, `App\Support\BibNumber`); la identificación a mano (1.11) y la búsqueda (1.12) normalizan igual.
- **Rango:** con `bib_min` y `bib_max` se descarta lo que cae fuera. Sin rango se aceptan números de hasta 6 cifras, para no tomar años, horas o teléfonos de los pendones.
- **Cifras fijas (1.34):** si el evento escribe sus dorsales con ceros (`bib_digits`, §3.1), se descarta la lectura con menos cifras, contando sus ceros: con 3 cifras, «6» y «06» no son el 006, y «006» o «0006» sí. Se descarta antes de elegir la lectura más confiable de cada dorsal, así que el «006» gana aunque el «6» suelto se lea con más confianza. Cada lectura guarda el texto leído (`detected_text`, hasta 30 caracteres), con sus ceros.
- **Un dorsal por foto:** si el mismo número aparece dos veces, se guarda una sola con su lectura más confiable.
- **Resultado:** la foto queda en `ready`, también si no se leyó ningún dorsal (es una foto no identificada, §4.3, hasta que el organizador o el admin la identifican en la 1.11). La confianza se guarda en puntos básicos y el recuadro (`bbox`) en proporciones de la imagen (0 a 1). La primera foto lista pasa el evento a `selling` (§4.1).
- **Evento sin dorsales (1.23):** no llama a Rekognition. La foto pasa a `ready` sin dorsales, como una donde no se leyó ninguno, y sigue a `IndexFacesJob` por el mismo camino, también desde el rescate de fotos atascadas. La identificación por cara (1.11c) corre igual y, sin lecturas, no pone dorsales: cada persona queda unida solo por su cara.
- **Reintentos:** reemplaza las lecturas `ocr` de la foto y nunca toca los dorsales puestos a mano (`manual`, por el organizador o el admin); si ya pusieron ese número, manda el suyo. Si Rekognition no responde, se reintenta 3 veces; al agotarse la foto se queda en `processed` (es válida) y el rescate de fotos atascadas la vuelve a encolar (1.10b).

Rescate de fotos atascadas (tarea 1.10b):

- **Por qué:** un job perdido (un despliegue, un reinicio de Redis) o agotado (Spaces o Rekognition no respondieron) deja la foto en `uploaded` o en `processed`, y nadie la vuelve a encolar: queda invisible para siempre. O la deja lista sin sus caras (1.11b): se vende, pero la cara no ayuda a encontrarla.
- **Cómo:** `php artisan photos:requeue-stuck {slug?}` corre cada 10 minutos. Toma las fotos que llevan 15 minutos o más sin moverse en `uploaded`, en `processed` o en `ready` sin `faces_indexed_at`, y las devuelve al job de su paso (`ProcessPhotoJob`, `DetectBibsJob` o `IndexFacesJob`). Con el slug se lanza a mano para un evento.
- **Sin jobs repetidos:** los jobs del pipeline son únicos por foto durante una hora. En un evento grande la cola puede ir horas atrasada, y una foto que solo espera turno no recibe otro job. Si un job falla del todo, el candado se suelta y la foto vuelve en la siguiente vuelta.
- **Sin tope de intentos:** una foto que falla siempre se reintenta en cada vuelta, y cada fallo queda a la vista en Horizon. Si hace falta, se agrega un contador más adelante.

Detalles de la identificación de dorsales (tarea 1.11):

- **Quién:** el organizador en sus eventos (pestaña «Dorsales» del evento, `/organizer/events/{evento}/bibs`) y el admin en cualquiera (Admin → Dorsales, `/admin/bibs`, primero los eventos con más fotos pendientes). El fotógrafo no (§12, decisión 16). Un borrador no tiene fotos, y un evento sin dorsales (1.23) no tiene pestaña ni aparece en la lista del admin: sus rutas responden 404. Solo se trabaja sobre fotos en `ready`.
- **Varios dorsales por foto:** una foto puede tener a varios competidores (dos amigos abrazados para la foto), cada uno con su dorsal confirmado. Aparece al buscar cualquiera de ellos y cada uno la puede comprar (§4.3).
- **Apartados:** «Con sugerencia» (fotos con alguna lectura `suggested` por resolver, también si ya tienen otro dorsal confirmado: el OCR pudo leer bien a un competidor y dudar con el otro), «Sin sugerencia» (no identificadas sin nada por resolver: el OCR no leyó nada o ya se descartó lo que sugirió), «Sin dorsal visible» (revisadas sin dorsal) y «Todas» (todas las fotos listas, también las identificadas, para corregir un dorsal o agregar el de otro competidor que el OCR no vio). Los dos primeros son las fotos pendientes. Sin apartado elegido abre en «Con sugerencia» y, si está vacío, en «Sin sugerencia». Las fotos van en el orden en que se tomaron, 24 por página.
- **Acciones:** confirmar una lectura sugerida (conserva su origen y su confianza), descartarla (`rejected`), agregar un dorsal a mano y corregir una lectura. Una lectura descartada se puede volver a confirmar, y un dorsal confirmado (también uno del OCR) se puede descartar. Corregir descarta la lectura y agrega el número correcto, que hereda su recuadro. El dorsal a mano se normaliza como el del OCR (`BibNumber`), queda `confirmed` con origen `manual` y sin confianza, y DetectBibsJob nunca lo reemplaza. Si el número ya estaba en la foto (sugerido o descartado), se reusa su fila; si ya estaba confirmado, se avisa.
- **Rango:** con `bib_min` y `bib_max`, el dorsal a mano tiene que caer dentro. Sin rango se acepta cualquier número de hasta 10 cifras.
- **Sin dorsal visible:** una foto sin dorsal confirmado (público, paisaje, de espalda) se puede marcar como revisada sin dorsal (`photos.bibs_reviewed_at` y `bibs_reviewed_by`). Sale de las pendientes y sus lecturas sugeridas se descartan, pero para el competidor sigue siendo no identificada (§4.3). Se puede deshacer («Volver a pendientes»). Agregar o confirmar un dorsal quita la marca.
- **Quién lo hizo:** cada dorsal confirmado, descartado o puesto a mano guarda quién lo hizo y cuándo (`reviewed_by`, `reviewed_at`).
- **Vista ampliada con lupa:** el thumb no alcanza para leer un dorsal pequeño y la vista previa lleva la marca de agua encima. Al tocar la foto se abre la versión para OCR (1920 px, sin marca, privada) con una URL temporal de 30 minutos, nunca el original. Tiene lupa para ir al detalle: acercar hasta 4× (rueda, pellizco, doble toque, botones o teclado) y arrastrar para moverse. La lupa es solo de esta revisión, para el organizador y el admin; la galería del competidor no la tiene.
- Cada cambio bloquea la foto, porque el organizador y el admin pueden estar en la misma a la vez.

### 5.1 Identificación por cara y dorsal (tareas 1.11b y 1.11c)

El OCR solo no alcanza. En la prueba con 683 fotos reales de la Media Maratón del Meta (dos puntos del recorrido) se vio:

- **Números que no son dorsales:** el «10» del «10K» en la camiseta y en el dorsal quedó confirmado en 60 fotos, y el «2026» del año en 15. Cada uno se le vendería al dueño de ese dorsal.
- **Lecturas a medias o con dígitos confundidos:** «867» por 1867, «2256» por 2258, «1385» por 1365 y, en otra foto del evento, «12» por 612 (un dedo tapa el 6).
- **Fotos sin dorsal legible:** 134 de 683 no tenían ningún número.

Cruzar la cara con el dorsal valida dos cosas a la vez y resuelve los tres casos. En una segunda prueba con 1.543 fotos de dos puntos del recorrido:

- **La misma persona en dos puntos:** de 47 corredores con su dorsal leído en los dos puntos, la cara unió a 42 (89%). Los 5 que no unió tenían la cara muy borrosa en una de las fotos. Otros 4 casos con el mismo número en los dos puntos eran personas distintas (un dorsal mal leído, uno asociado a la cara de al lado, el año de la camiseta de otra carrera), y la cara hizo bien en no unirlos.
- **Ráfagas:** unió a la misma persona en el 92% de los pares.
- **Gafas de sol:** entre puntos, la cara unió a 15 de 21 corredores con gafas en alguna foto y a 27 de 30 sin gafas. Una persona con gafas fue encontrada con su propia foto de la carrera, también con gafas, al 100% de similitud.
- **Caras diminutas:** las de menos de 30 px de ancho en la versión de 1920 px (14% de las caras) son manchas que nadie reconoce; dejarlas fuera no cambió ningún resultado.
- **Umbral para unir caras:** bajar la similitud de 95% une 1 a 3 corredores más, pero mezcla más personas distintas. Mezclar es peor que no unir: le mostraría a alguien fotos de otro.

**Cómo funciona:**

- **Caras del evento (1.11b):** cada foto en `ready` pasa por `IndexFacesJob`, que registra sus caras en la colección de Rekognition del evento (una por evento) con la versión para OCR, nunca el original. Rekognition guarda los vectores; nosotros guardamos el `FaceId`, el recuadro y la nitidez en `face_detections`. No se usa `pgvector`.
- **Personas:** cada cara nueva se busca en la colección del evento y se une a la persona de las caras iguales (`face_people`), o crea una nueva. **Las caras medio desenfocadas entran:** una persona algo blanda, lejos o en movimiento también tiene que encontrarse, así que no se usa el filtro de calidad automático de Rekognition, que en la prueba descartó caras así. Se descartan solo las que no se pueden reconocer, como el público al fondo. El corte es por tamaño, porque la nitidez que da Rekognition casi no distingue entre caras pequeñas: en la prueba, las de menos de 30 px de ancho en la versión de 1920 px no se reconocían, y desde ahí sí, aunque estuvieran borrosas. Confirmado en la 1.11b: de 265 caras de 20 a 29 px, ninguna se habría unido a nadie. Esa persona no se pierde: sale nítida en otras fotos, cuando pasa frente al fotógrafo. Dos caras se unen solo si al menos una es nítida, y una borrosa entra a la persona de la nítida que se le parece: en la prueba, las caras borrosas del público y de los fotógrafos se encadenaban entre sí en una persona falsa.
- **Dorsal ↔ cara:** cada número leído se asocia a la cara que tiene encima, en la misma vertical y a distancia de torso (el dorsal va en el pecho o la cintura). Así una foto con varias personas da a cada una su número.
- **El dorsal de cada persona (1.11c):** el número que más se repite en sus fotos. Solo es firme si no hay otro número que lo dispute.
- **Números que no son dorsales:** un número que aparece en muchas personas distintas (el «10» salió en 59, el «2026» en 14) no identifica a nadie, y sus lecturas se descartan en esas personas. Si para una persona es su único número, se queda con sus lecturas: así el competidor con el dorsal 2026 no pierde sus fotos aunque todas las camisetas digan 2026. En sus demás fotos solo se sugiere, porque puede ser el «21» del «21K» de su camiseta. No hace falta que el organizador liste esos números.
- **Correcciones:** un pedazo del dorsal de la persona («867» en la del 1867) se descarta y la foto recibe el dorsal. Un dígito confundido («2256» por 2258) no se corrige solo: va a la revisión, porque puede ser otra persona que la cara unió (ver la calibración).
- **Propagación:** las fotos donde sale la cara de una persona y no se leyó su dorsal (de lado, tapado, de espalda con la cara girada) reciben su dorsal con origen `face`.
- **Desempate:** si una persona tiene dos dorsales distintos que se repiten (en la prueba, dos corredoras parecidas, con dorsales 1224 y 1226, quedaron como una sola persona), son dos personas: no se corrige nada y el caso va a la revisión.
- **Lo dudoso va a la revisión de la 1.11:** lo que el sistema no puede afirmar queda como `suggested` y aparece en «Con sugerencia». Lo firme queda `confirmed`. Los umbrales se calibraron con las fotos de la prueba: similitud ≥ 95% para unir caras (1.11b), 2 lecturas para que un dorsal sea firme y 4 personas para que un número deje de ser dorsal (1.11c).
- **Lo manual manda:** nada de esto cambia un dorsal que confirmó, descartó o puso a mano el organizador o el admin (`reviewed_by`), ni una foto marcada sin dorsal visible.
- **La foto ya se vende antes:** la foto queda en `ready` al leer sus dorsales, como hoy. Las caras la mejoran después y pueden cambiar a quién se le muestra.
- **Calibración de la 1.11b:** con las 820 fotos del primer punto de la prueba (2.276 caras, 1.882 desde 30 px), revisadas a ojo:
    - Sin la regla de nitidez, las caras borrosas armaron una persona falsa de 227 caras.
    - Rekognition da la nitidez en niveles (…20, 26, 32, 38…). Con «nítida» desde 26, una sola cara de nitidez 26 atrajo a más de 30 caras desenfocadas de personas distintas (similitud ≥ 95%).
    - Desde 32 no hubo ninguna mezcla. Las personas más grandes, de 6 a 8 caras, son ráfagas de un mismo corredor. Las caras borrosas (nitidez 1 a 12, de cuando el corredor todavía está lejos) entraron con su persona nítida, también con gafas.
    - Subir el corte a 35 o 40 solo pierde uniones buenas. Queda en 30.
- **Calibración de la 1.11c:** con las 1.543 fotos de los dos puntos de la prueba pasadas por el pipeline (3.801 caras en 597 personas), revisadas a ojo:
    - El «10» salió en 126 personas y el «2026» en 25. Con el corte en 4 personas se descartan 337 lecturas que no son dorsales: el «10», el «2026», el «21» y el «5» de las distancias, y cifras sueltas («2», «18», «100»). Con 3 o 6 personas cambia poco.
    - Los pedazos («867» por 1867, «16» por 1606, «573» por 1573) se corrigieron bien en todos los casos revisados.
    - Los dígitos confundidos casi siempre eran del mismo corredor («1385» por 1365, «2256» por 2258), pero el «1226» era de otra corredora que la cara unió con la del 1224, leído en una sola foto y con 99,8% de confianza. Corregirlo le daba a una la foto de la otra: por eso un dígito confundido va a la revisión y deja la persona sin dorsal firme. Lo mismo un número suelto sin parecido (32 de 393 personas lo tenían).
    - Con 2 lecturas para que un dorsal sea firme, 356 de 597 personas lo tienen, 65 de ellas en los dos puntos. Con 3 lecturas bajan a 217 y la mitad de las propagaciones confirmadas pasan a sugeridas.
    - La cara dio 170 dorsales confirmados y 125 sugeridos. En una muestra de 112 propagaciones confirmadas revisadas a ojo, solo dos estaban mal: una foto de la corredora del 1226 con el 1224, y el «21» del «21K» dado como dorsal. Con las reglas de arriba las dos quedan como sugerencias. Las fotos con algún dorsal confirmado pasan de 1.385 a 1.402.
    - Dorsal ↔ cara: las lecturas unidas a una cara quedaron a lo sumo a 1,37 anchos de cara hacia el lado (p99) y 4,1 alturas hacia abajo, dentro de los márgenes de 1,5 y 6. Las que quedaron cerca pero fuera eran el dorsal de la persona de al lado. Los márgenes se quedan.
    - Una vuelta con todo el evento tarda unos 0,3 s (0,04 s sin cambios).
- **Costo:** registrar las caras y buscarlas cuesta unos USD 0,003 por foto en Rekognition (unos USD 30 para un evento de 10.000 fotos), además de la lectura de dorsales (USD 0,001).

Detalles de `IndexFacesJob` (tarea 1.11b):

- **Cuándo:** `DetectBibsJob` lo encola en la cola `images` al dejar la foto en `ready`. Solo trabaja fotos en `ready` sin `faces_indexed_at`, y al terminar marca `faces_indexed_at`, también si la foto no tiene caras. Mientras tanto la foto ya se vende.
- **La colección:** una por evento, `{AWS_REKOGNITION_COLLECTION}-{APP_ENV}-event-{id}`, así local y producción no se mezclan en la misma cuenta de AWS. La crea la primera foto del evento.
- **Qué se manda:** la versión para OCR (1920 px, sin marca de agua) como bytes, con `ExternalImageId` = id de la foto y sin el filtro de calidad de Rekognition (`QualityFilter: NONE`).
- **Corte por tamaño:** el ancho se mide en píxeles de la versión para OCR. Las caras de menos de 30 px se borran de la colección (`DeleteFaces`) y no se guardan.
- **Nítida:** una cara es nítida desde una nitidez de Rekognition de 30 (de 0 a 100). Se guarda en puntos básicos en `face_detections.sharpness`.
- **Unir a personas:** cada cara se guarda y luego se busca en la colección (`SearchFaces`, similitud ≥ 95%). Cuentan las caras parecidas de otras fotos, y solo si al menos una de las dos es nítida. La cara entra a la persona de la más parecida que ya tenga una, primero entre las nítidas: una borrosa parecida a dos corredores no hace de puente entre ellos. Si ninguna tiene, se crea una persona cuando hay una cara nítida de por medio, y las parecidas que esperaban entran con ella. Una cara borrosa que no se parece a ninguna nítida se queda sin persona (`face_person_id` vacío) hasta que llegue una nítida que se le parezca. Dos personas no se fusionan: eso es el desempate de la 1.11c.
- **A la vez:** las caras se guardan antes de buscarlas y la asignación bloquea el evento, así dos fotos de la misma persona registradas a la vez en dos workers no crean dos personas.
- **Dorsal ↔ cara:** cada lectura con recuadro se une a la cara que tiene encima: a lo sumo 1,5 anchos de cara hacia un lado y entre la barbilla y 6 alturas de cara más abajo; entre varias, la más alineada en la vertical. Las medidas son en tamaños de la cara, para que valgan de cerca y de lejos. Se calibran en la 1.11c. Corregir un dorsal (1.11) le pasa la cara al número nuevo, como el recuadro.
- **Reintentos:** si Rekognition no responde, se reintenta 3 veces; al agotarse, la foto se queda sin `faces_indexed_at` y el rescate la vuelve a encolar (1.10b). Un intento que falla después de registrar las caras las borra todas de la colección, también las diminutas, para no dejar caras sin registro (§6). Si ni eso alcanza (el worker muere), el intento nuevo borra las que quedaron guardadas en la tabla. Una persona que se queda sin caras se borra.

Detalles de la identificación por cara (tarea 1.11c):

- **Cuándo:** `IdentifyBibsByFaceJob` corre por evento, porque el dorsal de una persona depende de todas sus fotos y saber qué números no son dorsales depende del evento entero. Lo piden `IndexFacesJob` al terminar una foto y cada cambio del organizador o el admin en una foto con caras (1.11). Va en la cola `images`, cuyos workers tienen memoria para cargar un evento grande. Espera 2 minutos para juntar las fotos que van llegando: mientras espera no se le suma otro, y lo que llega mientras corre deja encolada la vuelta siguiente.
- **Rescate:** se anota cuándo se pidió (`events.bibs_identification_requested_at`) y cuándo empezó la última vuelta que terminó (`events.bibs_identified_at`). Si se pidió y no corrió en 15 minutos, `photos:requeue-stuck` la vuelve a encolar (1.10b).
- **Desde cero:** cada vuelta calcula con todo el evento cómo deben quedar los dorsales que pone el sistema y escribe solo lo que cambia, foto por foto y con la foto bloqueada. Escribe hasta 45 segundos: si no alcanza (la primera vuelta de un evento grande), pide otra vuelta, que sigue donde quedó. Repetirla no cambia nada. Si la evidencia cambia (el organizador descarta una lectura, una cara cambia de persona), se deshace lo que ya no se sostiene: la lectura del OCR vuelve al estado de su confianza y el dorsal con origen `face` se borra.
- **Evidencia:** las lecturas del OCR unidas a las caras de la persona y los dorsales que confirmó o puso el organizador o el admin. Lo que puso la cara no cuenta, para que una vuelta no se alimente de la anterior. Un dorsal confirmado por una persona es firme con una sola foto.
- **El dorsal de la persona:** el número leído en más fotos, sumando los pedazos que se corrigen con él («867» leído tres veces y «1867» dos es la persona del 1867). Es firme desde 2 lecturas en fotos distintas, si ningún otro número lo disputa: entonces corrige y se da confirmado. Si no es firme, se da como sugerencia y no corrige nada. Solo el firme queda en `face_people.bib_number`.
- **Números que no son dorsales:** los que salen en 4 personas o más. Sus lecturas se descartan en esas personas, salvo en la que es su único número.
- **Rango y cifras de ahora:** cada vuelta usa el rango y las cifras fijas (1.34) que tiene el evento en ese momento, no los de cuando se leyó la foto. Una lectura del OCR sin revisar fuera del rango, o con menos cifras que los dorsales según su `detected_text`, no es evidencia y queda descartada. Si la persona de esa cara tiene ese dorsal por sus otras fotos, la lectura corta se queda con él, como si lo hubiera puesto la cara (el «6» de la 006 con los ceros tapados). Cambiar el rango o las cifras pide otra vuelta, y quitarlos recupera las lecturas. Lo que revisó alguien no se toca.
- **Lecturas de antes de la 1.34:** se guardaban sin el texto leído, así que el planner no puede saber si un «6» era «006». `php artisan bibs:reread {slug}` (con `--dry-run` solo cuenta) vuelve a leer con DetectText las fotos listas que tienen alguna lectura del OCR sin revisar, más corta que los dorsales y sin texto; nunca las revisadas sin dorsal visible. `RereadBibsJob` solo completa `detected_text`: no crea ni borra filas, no cambia su estado ni la cara a la que están unidas, y después pide una vuelta. Cada foto cuesta una llamada a DetectText.
- **Dorsal asignado a mano (tarea 1.35):** el organizador o el admin le asignan su dorsal a una persona desde la revisión de dorsales. En cada foto, «Asignar dorsal a una persona» muestra las caras con persona, recortadas de la versión para OCR, con cuántas fotos tiene cada una y su dorsal. El campo trae el dorsal de esa persona (el asignado o el que le dio la cara) o va vacío, nunca otro dorsal de la foto: en una foto de grupo sería el de otro corredor y asignarlo por error se lo daría a todas sus fotos. El dorsal se guarda normalizado en `face_people.assigned_bib_number`, con quién y cuándo (`bib_assigned_by`, `bib_assigned_at`). Cada persona tiene un dorsal asignado, y un dorsal se puede asignar a varias personas (el 428 repetido). La identificación por cara lo toma como evidencia absoluta:
    - La persona asignada tiene ese dorsal, firme, sin importar lo que se leyó: queda confirmado en sus fotos. Las lecturas de otros números en sus caras se quedan como están, porque en una foto de grupo pueden ser el dorsal de un compañero.
    - En una foto donde su cara tiene leído otro dorsal y no el asignado, el asignado solo se sugiere y la foto va a la revisión. La cara pudo juntar a dos corredores (la persona del 201 con las fotos de la corredora del 005). No cuentan los pedazos del dorsal («20» del 201) ni los números que no son dorsales (el «10» del «10K»).
    - Una lectura sin revisar de ese dorsal unida a la cara de una persona que no lo tiene asignado no cuenta: se descarta, salvo que en esa foto salga una de las personas asignadas. Esa otra persona se calcula sin ella.
    - Lo revisado a mano, las lecturas sin cara y lo que ya se vendió (§3.3) no cambian. Asignar o deshacer pide otra vuelta.
    - El apartado «Asignados a mano» lista las personas con su dorsal, su cara más grande, cuántas fotos tiene, quién lo asignó y cuándo, y el botón «Deshacer». Sin caras (las borró el titular, 1.11d) no se asigna.
    - Si una persona junta a dos corredores (la cara los unió), asignarle un dorsal se lo da también a las fotos del otro donde no se leyó nada; donde se leyó el suyo, solo se sugiere. Por eso el panel muestra cuántas fotos tiene. Primero hay que separar esas caras (1.37).
- **Separar caras (tarea 1.37):** Rekognition a veces da por iguales a dos corredores parecidos (la misma gorra y las mismas gafas: el 172 del evento 5 juntaba 60 caras de unas tres personas, y el número solo se leyó sobre 29). El organizador o el admin lo corrigen desde la revisión de dorsales:
    - **Personas del dorsal:** «Buscar persona por dorsal» lista las personas con ese dorsal leído sobre su cara, asignado a mano o dado por la cara. Son las mismas que ve quien compra: si alguien tiene ese dorsal asignado a mano, solo esas personas; si no, de la que más veces lo tiene leído a la que menos y al final las que lo recibieron de la cara (hasta 24, ordenadas antes de cortar). Nunca las que tienen otro dorsal asignado a mano. También se llega con «Ver sus caras» desde «Asignar dorsal a una persona» y desde «Asignados a mano».
    - **Caras de la persona:** todas sus caras recortadas de la versión para OCR, en el orden en que se tomaron las fotos (las ráfagas de un mismo corredor quedan juntas), 36 por página, con los números que el OCR leyó sobre cada una. El dorsal de la persona se resalta: una cara con otro número leído encima suele ser de otra persona. Cada cara tiene «Ampliar»: la foto entera con lupa, con la cara marcada, para leer su dorsal sin ir a la página del evento.
    - **Asignar desde sus caras:** ahí mismo se le asigna o se le quita el dorsal a mano (1.35), sin buscar una de sus fotos en la revisión. Sirve cuando todas las caras son de una misma persona pero un número ajeno quedó sobre su cara en fotos de grupo: en el 171 del evento 5, la corredora tenía su número leído una vez y otras dos personas lo tenían leído encima en 3 y 2 fotos, así que salía de última en «¿Cuál eres tú?». Al asignarle el 171, solo ella es la cara del dorsal. Si se eligen todas las caras para separar, el mensaje lo explica: no hay que separar, hay que asignar.
    - **Separar:** se tocan las caras que no son y, al confirmar, pasan a una persona nueva sin dorsal, que guarda de cuál se separó, quién y cuándo (`face_people.split_from_id`, `split_by`, `split_at`). La persona tiene que quedarse con al menos una cara. No se separa en un evento que borró sus caras ni en una persona que borró las suyas (1.11d). No toca Rekognition: las caras siguen en la colección del evento y solo cambia a qué persona pertenecen.
    - **Después de separar** vuelve a correr la identificación por cara: la persona nueva pierde el dorsal que la cara le repartió y, si sobre sus caras se leyó otro número, lo recibe. Lo revisado a mano no cambia: si quedó mal, se descarta en la revisión. Lo ya vendido tampoco, porque sus fotos quedaron en `entitlement_photos` al pagar (§3.3, 1.15c).
    - **Volver a unir:** desde la persona separada, todas sus caras (también las que le llegaron después) vuelven a la de origen y la separada se borra; su dorsal asignado a mano, si tenía, se pierde. Las que se separaron de ella pasan a la de origen. No se une si alguien compró el paquete de la separada (su orden la necesita), si la de origen ya no existe o si alguna de las dos borró sus caras.
    - **Unir:** en «Personas del dorsal» se marcan dos o más personas que son la misma (separadas en varias veces, como el 660 página por página, o que Rekognition no unió) y quedan como una sola con todas sus caras. Se queda la que alguien compró en paquete o, si ninguna, la que tiene más caras; las demás se borran. Su dorsal asignado a mano pasa a la que se queda. No se unen si más de una se compró, si tienen dorsales asignados distintos o si alguna borró sus caras. Después vuelve a correr la identificación por cara.
    - **Lo elegido se mantiene al cambiar de página** en «Caras de la persona»: las caras de varias páginas se separan de una vez, como una sola persona nueva.
- **Correcciones:** solo los pedazos («867» de 1867, «12» de 612), y siempre, aunque se repitan: el mismo dedo tapa el 6 en toda la ráfaga. El dorsal correcto queda en el recuadro de la lectura descartada.
- **Otro número en la persona,** suelto (leído en una sola foto) y que no es un pedazo de su dorsal, también un dígito confundido: puede ser otra persona que la cara unió. Esa lectura pasa a `suggested` y el dorsal de la persona deja de ser firme: se sugiere en todas sus fotos sin dorsal y no corrige nada. **Salvo** si el dorsal de la persona se leyó en 5 fotos o más (`FIRM_BIB_DESPITE_STRAY_READINGS`): entonces el suelto es casi siempre el dorsal de un compañero en una foto de grupo, y el dorsal sigue firme. El suelto y el dorsal de esa foto quedan sugeridos para la revisión. Se ajustó en producción: la corredora del 336, leído en 53 fotos, perdía 41 por un 423 leído una vez, y había 164 personas así. Mientras tanto la foto no aparece al buscar ese número, aunque el OCR lo hubiera confirmado.
- **Un número que no es dorsal** (§5.1) que es el único de la persona no es firme: sus lecturas quedan como las dejó el OCR y en sus demás fotos solo se sugiere. Si el organizador o el admin lo confirmaron en esa persona, es su dorsal (el corredor del 10) y es firme.
- **Desempate:** si la persona tiene dos números que se repiten, o dos leídos una vez cada uno, no se corrige nada y los dos se sugieren en sus fotos sin dorsal leído.
- **Propagación:** cada foto donde sale la cara de la persona recibe su dorsal con origen `face`, unido a esa cara. Si la foto ya tiene ese número leído por el OCR (también lejos de la cara), se reusa su fila: se confirma si el dorsal es firme y nunca se le baja el estado.
- **En la revisión (1.11)** se ven como «Por cara», «Sugerido por cara», «Confirmado por cara» (una lectura dudosa del OCR que la cara confirmó) y «Descartado por la cara». Las fotos con solo sugerencias por cara van en su propio apartado, «Sugeridos por cara» (1.36): no frenan la venta, porque quien compra por dorsal elige su cara.

**Búsqueda por selfie (1.12b):** el competidor sube una foto suya, con su autorización (§6). Puede ser una de la misma carrera, con gafas y gorra: compara mejor que una foto de otro día. Se busca en la colección del evento y se le muestran las fotos de su persona: también las que no tienen su dorsal legible.

## 6. Privacidad y datos biométricos (obligatorio)

Base legal: Ley 1581 de 2012. Los datos biométricos son datos sensibles.

Hay dos tratamientos de rostros distintos:

1. **Las caras de las fotos del evento (1.11b):** se procesan las caras de todos los que salen en las fotos, también de quien nunca entra a la plataforma, para identificar sus fotos (§5.1).
    - **Autorización (§12, decisión 17):** el organizador informa y obtiene la autorización de los participantes en la inscripción de la carrera, y responde por ello según los términos para organizadores (1.19). La plataforma se compromete a cuidar la información (lo que dice esta sección). El texto de los términos se revisa con asesoría jurídica.
    - **Menores:** también se procesan. El organizador se encarga de que la inscripción de un menor lleve la autorización de sus padres o acudientes, que incluye el uso de su rostro solo para el reconocimiento facial de sus fotos. Queda en los términos que el organizador acepta al registrarse, y se revisa con asesoría jurídica. `events.has_minors` ya no desactiva el reconocimiento facial.
2. **El selfie del competidor (1.12b):** los términos de uso de la plataforma informan que quien sube un selfie autoriza que lo usemos para buscar sus fotos, y cómo lo usamos: qué se recolecta, para qué, que no es obligatorio, dónde se procesa (AWS, fuera de Colombia, lo que implica transferencia internacional) y por cuánto tiempo.
    - **Con cuenta:** al crear la cuenta se aceptan los términos y condiciones (1.19).
    - **Sin cuenta:** los términos dicen que subir el selfie es aceptar ese uso. Junto al botón de subirlo se muestra un aviso corto con el enlace a los términos.
    - En los dos casos, cada selfie guarda `face_consents`: versión del texto, fecha, IP y user agent.

Para los dos:

- La búsqueda por dorsal siempre está disponible. La búsqueda por selfie nunca es obligatoria.
- El selfie no se almacena. Se procesa en memoria y se descarta. Solo se guarda el resultado de la búsqueda.
- Rekognition guarda los vectores faciales en la colección del evento; nosotros no guardamos vectores ni recortes de caras.
- La colección del evento y sus `face_detections` se borran a los 90 días del fin de ventas (configurable), con un comando programado (1.11d). Un evento sin fin de ventas cuenta los 90 días desde el cierre de la subida. Los dorsales que la cara ayudó a identificar se conservan, porque las compras dependen de ellos, y también las personas (`face_people`) con su dorsal.
    - **Después del borrado** (`events.faces_deleted_at`), el evento no registra caras ni identifica dorsales por cara: sin caras, la identificación (1.11c) borraría los dorsales con origen `face`. El rescate (1.10b) tampoco las vuelve a encolar.
    - **Orden:** primero se marca el evento (`faces_deleted_at`), después se borran las filas y al final la colección, y se anota que Rekognition confirmó su borrado (`face_collection_deleted_at`). Así, un job que registró caras mientras se borraban deja filas o pierde sus vectores con la colección. El comando vuelve al día siguiente a los eventos sin la confirmación o que todavía tienen filas.
- **«Borrar mis datos»** (`/borrar-mis-datos`, enlazado desde el pie de las páginas públicas): el titular sube un selfie, con cuenta o sin ella, y se busca en las colecciones de todos los eventos que todavía tienen caras. Donde aparece, se borran de la colección y de `face_detections` todas las caras de su persona, también las que encontró sin persona. Sus fotos se siguen encontrando por dorsal.
    - **Se conservan** sus dorsales y el de su persona. La identificación por cara (1.11c) ya no toca lo que decidió con sus caras (`bib_detections.face_erased_at`, `face_people.faces_erased_at`): los dorsales unidos a ellas, de todo origen, y en sus fotos los números de la persona. Sin sus caras, borraría los que puso la cara y devolvería al estado del OCR las lecturas que corrigió: el «867» de su «1867» se le vendería al corredor del 867.
    - **La respuesta es siempre la misma**, encuentre o no la cara: cualquiera puede subir la foto de otra persona, y decir dónde la encontró revelaría a qué carreras fue.
    - El selfie se procesa en el request, en memoria (no se puede guardar ni encolar), y deja su registro en `face_consents`. El correo es opcional. Busca en 5 colecciones a la vez. Máximo 30 intentos por hora desde la misma IP (1.22): cada uno busca en todas las colecciones. Pide Turnstile.
    - **Orden:** en cada evento donde la encuentra, bloquea el evento (como al unir caras a personas, 1.11b) y vuelve a buscar, para incluir una foto suya que se estaba registrando. Después marca sus dorsales y su persona, borra las filas y al final las caras de la colección, dentro de la misma transacción: si Rekognition falla, no se borra nada de ese evento y el titular lo intenta de nuevo. Lo borrado en otros eventos queda borrado.
    - Las fotos que se registren después vuelven a registrar su cara: para reconocerlo habría que guardar su cara. La página le dice que repita el borrado.
- **Páginas legales (1.19):** públicas, con cuenta o sin ella, enlazadas desde el pie y desde cada casilla de aceptación:
    - `/terminos`: términos de uso. Cuentas, compras, la preventa (§3.1 y §3.3), la licencia del comprador y el selfie (apartado `#selfie`, al que enlaza el aviso junto al botón).
    - `/privacidad`: política de tratamiento de datos (Ley 1581 de 2012 y Decreto 1074 de 2015). Los dos tratamientos de rostros, el selfie, los encargados fuera de Colombia (AWS, DigitalOcean, la pasarela y el correo), los derechos del titular con sus plazos (consultas en 10 días hábiles y reclamos en 15), la conservación, la seguridad y las cookies.
    - `/terminos/fotografos`: verificación, inscripción, la licencia no exclusiva de venta de sus fotos, el reparto (§3.2) y las liquidaciones.
    - `/terminos/organizadores`: la autorización de los participantes y de los padres o acudientes de los menores, con un texto sugerido para la inscripción de la carrera, y su comisión.
    - **Una sola versión** para los cuatro: `config('photospeed.terms_version')`, la fecha desde la que rigen. Es la que guardan `face_consents`, `users` y `organizer_profiles`. Cualquier cambio de los textos la cambia.
    - **Lo que el texto toma del sistema:** la comisión de la plataforma y el tope del organizador, los precios mínimos, los días de retención de las caras y la duración de la sesión. Así no se desactualizan solos.
    - **El responsable** (nombre, documento, dirección, correo y teléfono) sale de `config('photospeed.legal')` (`PHOTOSPEED_LEGAL_*`). El que falte no se muestra; se llenan todos antes de vender (1.20b).
    - **Pendiente en los textos,** hasta resolver las decisiones de la §12. Hoy los textos son neutros en estos puntos; al resolver cada una se actualiza el texto y su versión:
        - si la comisión de la pasarela se descuenta antes del reparto (decisión 2; hoy lo dicen como la §3.2);
        - quién recibe el dinero, los impuestos y si los precios los incluyen (decisión 4; hoy dicen que la plataforma vende las fotos «por medio de la plataforma»). La 1.19b los pasa al modelo de intermediario, que el contador valida antes de vender;
        - el nombre de la plataforma (decisión 8).
    - **Reglas que trajeron los textos** (anotadas para las tareas que las implementan):
        - si lo que se descarga no corresponde a la vista previa o el archivo está dañado, se entrega el archivo correcto o se devuelve lo pagado por esa foto (garantía de la Ley 1480);
        - si una venta se devuelve o el comprador revierte el pago, la parte del fotógrafo y del organizador también se devuelve (1.15 y 1.18);
        - un cambio de los textos que afecte a los usuarios se avisa por correo antes de que rija (para la política de datos lo exige la ley). Falta el proceso: a quién se avisa y con cuánta anticipación.
    - **Decisión 22** (§12): la autorización de los participantes va en la inscripción de la carrera y todos la dan; el uso promocional de las fotos del evento y qué ve cada uno de las ventas están en los textos.
    - **Lo que se tomó de los textos de Fotop** (octubre de 2026, decisiones 4, 6, 22 y 23). Los textos de Fotop se rigen por la ley brasileña (LGPD), así que se tomaron como referencia y se adaptaron a la ley colombiana. Lo implementan la 1.19b y la 1.19c:
        - **Menores de edad:** no crean cuenta, ni compran, ni suben un selfie por sí mismos: lo hacen su mamá, su papá o su acudiente. Las casillas de aceptación y el aviso del selfie lo dicen: «declaras que eres mayor de edad o que eres el padre, la madre o el acudiente del menor». En Colombia un menor no contrata solo (Código Civil), y su selfie, que es un dato sensible, necesita la autorización de su representante (artículo 12 del Decreto 1377 de 2013). Fotop pide 18 años para usar la plataforma, y que un menor la use asistido o representado por sus responsables legales.
        - **Fotógrafos y organizadores:** son mayores de 18 años. Lo dicen sus términos y la casilla con que los aceptan.
        - **Intermediario:** el fotógrafo vende sus fotos por medio de la plataforma. La plataforma cobra en su nombre, retiene su comisión y la del organizador antes de pagarle, y cada fotógrafo y organizador responde por sus impuestos. Así lo hace Fotop. El contador lo valida antes de vender, con la facturación electrónica (decisión 4). El abogado revisa si aplica el artículo 53 de la Ley 1480 (portales de contacto: dar los datos del vendedor al consumidor que reclama).
        - **Fotos compradas:** se pueden descargar durante 2 años desde la fecha del evento; después se pueden borrar (decisión 6). La plataforma no es un servicio de copias de seguridad: el comprador descarga y guarda su copia.
        - **Retracto:** 5 días hábiles desde el pago, si no se ha descargado ninguna foto de la orden. Se devuelve todo lo pagado (decisión 23, tarea 1.19c).
        - **Reclamos por una foto:** quien sale en una foto y no quiere que se venda, o el autor de una foto que otro subió, escribe al correo del responsable con el enlace de la foto. El admin la oculta si el reclamo es fundado. La foto oculta no sale en el evento ni se vende, y quien ya la compró la conserva (lo dicen los términos para fotógrafos).
    - **Antes de vender:**
        - un abogado revisa los cuatro textos (decisión 17). En especial, que la autorización del reconocimiento facial sea condición para inscribirse: el artículo 6 del Decreto 1377 de 2013 (compilado en el Decreto 1074 de 2015) dice que ninguna actividad se puede condicionar a entregar datos sensibles y que hay que informar que no es obligatorio autorizarlos. Los textos ya no dicen que sea facultativa;
        - se activa en AWS la exclusión de los servicios de IA («AI services opt-out policy» de AWS Organizations), para que Rekognition no guarde ni use los selfies ni las caras: los textos dicen que el selfie no se guarda (1.20b).

## 7. Modelo de datos

Dinero en `integer` (COP). Porcentajes en `*_bps`. Todas las tablas llevan `timestamps`.

```
users                 id, name, email, password nullable, phone nullable,
                      document_type (enum: cc|ce|ppt|passport) nullable, document_number nullable,
                      terms_version nullable, terms_accepted_at nullable,
                      photographer_terms_version nullable, photographer_terms_accepted_at nullable, ...
                      -- password nullable: cuentas creadas en el checkout con solo el correo
                      -- terms_*: la versión de los términos que aceptó al crear la cuenta (checkout y registro, §6)
                      -- photographer_terms_*: los términos para fotógrafos, al registrarse como fotógrafo o al pedir el rol (1.3b)
photographer_profiles user_id (unique), display_name, bio, instagram, city,
                      submitted_at nullable, rejection_reason nullable, verified_at
                      -- submitted_at: envió la postulación a revisión; rejection_reason: el último rechazo (1.3b)
organizer_profiles    user_id (unique), organization_name, nit nullable,
                      status (enum: pending|approved|rejected), rejection_reason, verified_at,
                      terms_version nullable, terms_accepted_at nullable
                      -- es también la solicitud del rol organizer (ver 2.2)
                      -- terms_*: los términos para organizadores que aceptó al enviarla (1.19)
payout_accounts       user_id (unique), method (enum: bank_transfer|nequi),
                      details (encrypted json: destino + titular copiado del usuario)
                      -- una por usuario, para todos sus roles

sports                id, name (unique), slug (unique), is_active
                      -- lista administrada por el admin (ver 4.1)
events                id, organizer_id, name, slug (unique), sport_id, event_date,
                      start_time nullable, city, venue,
                      cover_path nullable, cover_width, cover_height, cover_credit,
                      cover_status (enum: processing|ready|failed) nullable, cover_upload_path,
                      status (enum: draft|published|selling|closed), published_at,
                      has_minors (bool), uses_bibs (bool, default true), sponsored (bool, default false),
                      bibs_identification_requested_at, bibs_identified_at,
                      faces_deleted_at, face_collection_deleted_at
                      -- cover_path es la base de las versiones WebP ({cover_path}-{ancho}.webp)
                      -- has_minors: informativo, ya no desactiva el reconocimiento facial (§6)
                      -- uses_bibs: sin dorsales no se leen ni se buscan; se busca por selfie (§4.1, 1.23)
                      -- sponsored: el organizador paga por adelantado y los competidores descargan gratis (§3.6, 1.28)
                      -- bibs_identification_*: rescate de la identificación por cara (§5.1, 1.11c)
                      -- faces_deleted_at: cuándo empezó el borrado de sus datos faciales; face_collection_deleted_at: cuándo se confirmó el de su colección (§6, 1.11d)
event_rules           event_id (unique), photo_price, package_price,
                      presale_package_price,
                      platform_fee_bps, organizer_fee_bps, max_shared_discount_bps nullable,
                      max_photographers, max_photos_per_photographer,
                      enrollment_mode (enum), enrollment_deadline nullable,
                      upload_deadline, sales_end_at,
                      bib_min, bib_max, watermark_text,
                      guidelines (text nullable)
                      -- platform_fee_bps: copia de la global, fija al publicar
                      -- max_shared_discount_bps: el compartido del evento máximo; null = sin él (§3.5, 1.27b)
platform_settings     platform_fee_bps, max_organizer_fee_bps, min_photo_fee, min_package_fee,
                      balance_hold_days, sponsored_photo_price, sponsored_min_photo_net,
                      sponsored_min_photos, sponsored_tiers (json), sponsored_accepts_transfers,
                      sponsored_transfer_instructions nullable
                      -- sponsored_*: los precios de los paquetes del evento patrocinado (§3.6, 1.28b)
                      -- una sola fila: configuración global del admin
                      -- min_*_fee: comisión mínima en pesos, de la que sale el precio mínimo (§3.1)
                      -- balance_hold_days: sin uso desde la 1.42 (las liquidaciones van por cortes, §3.4)
event_photographers   event_id, user_id, status (enum: pending|approved|rejected),
                      photos_count, guidelines_accepted_at, rejection_reason,
                      shared_discount_bps nullable, shared_discount_accepted_at nullable,
                      accepted_sponsored (bool nullable), sponsored_accepted_at nullable,
                      decided_at, unique(event_id, user_id)
                      -- rejected: rechazado o retirado por el organizador
                      -- shared_discount_*: el compartido del evento máximo que aceptó, y cuándo (1.27b)
                      -- accepted_sponsored: el modo que aceptó, patrocinado o normal; null (de antes): normal (§3.6, 1.28)
sponsor_packages      id, event_id, photos, amount, method (enum: transfer|nequi|cash|online|agreed),
                      reference nullable, status (enum: awaiting_payment|in_review|approved|rejected|expired),
                      source (enum: admin|online|transfer), discount_bps, receipt_path nullable,
                      rejection_reason nullable, reviewed_by nullable, reviewed_at nullable,
                      approved_at nullable, created_by
                      -- un paquete prepagado de fotos de un evento patrocinado (§3.6, 1.28 y 1.28b);
                      -- la suma de photos de los aprobados es el cupo del evento, de todos sus fotógrafos
                      -- receipt_path: el comprobante de la transferencia, privado (1.28b)

photos                id, event_id, photographer_id, original_path (unique),
                      original_name, size_bytes, ocr_path,
                      preview_path, thumb_path, width, height, taken_at,
                      phash, exif (jsonb), status (enum: uploaded|processed|ready|failed|duplicate|hidden),
                      bibs_reviewed_at nullable, bibs_reviewed_by nullable, faces_indexed_at nullable,
                      hidden_at nullable, hidden_by nullable, hidden_reason nullable
                      -- original_name: nombre del archivo en la cámara
                      -- bibs_reviewed_*: revisada sin dorsal visible (1.11)
                      -- faces_indexed_at: ya pasó por IndexFacesJob (1.11b)
                      -- hidden_*: oculta por un reclamo, quién, cuándo y por qué (1.19b); los tres juntos y solo en una foto `hidden`
                      -- preview_path: base de las vistas previas ({preview_path}-{lado largo}.webp)
bib_detections        id, photo_id, face_detection_id nullable, bib_number (string), confidence nullable,
                      bbox (json) nullable, source (enum: ocr|manual|face),
                      status (enum: confirmed|suggested|rejected),
                      reviewed_by nullable, reviewed_at nullable, face_erased_at nullable
                      unique(photo_id, bib_number), index(bib_number, photo_id)
                      -- bib_number sin ceros a la izquierda; confidence en puntos básicos;
                      -- bbox en proporciones de la imagen (0 a 1);
                      -- reviewed_by: el organizador o el admin que lo confirmó, descartó o puso (1.11)
                      -- source face: lo puso la identificación por cara (1.11c)
                      -- face_detection_id: la cara que tiene encima (1.11b); se vacía al borrar los datos faciales
                      -- face_erased_at: el titular borró la cara que lo decidió (1.11d); la identificación ya no lo toca
face_people           id, event_id, bib_number nullable, faces_erased_at nullable   -- 1.11b
                      -- una persona del evento: las caras que Rekognition da por iguales;
                      -- bib_number: su dorsal según la 1.11c
                      -- faces_erased_at: el titular borró sus caras (1.11d); conserva su dorsal
face_detections       id, photo_id, face_person_id nullable, rekognition_face_id (unique),
                      bbox (json), sharpness, width_px                     -- 1.11b
                      -- sin vectores: los guarda Rekognition en la colección del evento;
                      -- se borran con la colección (§6)
                      -- face_person_id vacío: cara borrosa que todavía no se parece a una nítida;
                      -- bbox en proporciones de la versión para OCR; sharpness de Rekognition en
                      -- puntos básicos; width_px: ancho en la versión para OCR (1920 px)
face_consents         id, user_id nullable, email nullable, event_id nullable,
                      purpose (enum: search|erasure), consent_version,
                      ip, user_agent nullable, consented_at, revoked_at nullable   -- 1.11d, 1.12b
                      -- un registro por selfie; event_id vacío en el borrado (busca en todos los eventos);
                      -- email: el de la cuenta o el que dio quien no tiene cuenta, si lo dio;
                      -- consent_version: config('photospeed.terms_version')

coupons               id, code unique, funding (enum: platform|shared|organizer|event_shared), discount_type (enum: percent|fixed),
                      percent_bps nullable, amount nullable, event_id nullable, starts_at nullable, ends_at nullable,
                      max_uses nullable, max_uses_per_buyer (default 1), email nullable, campaign nullable,
                      created_by, disabled_at nullable
                      -- cupones de descuento sobre el total de la orden (§3.5, 1.27); code en mayúsculas;
                      -- email: código personal; event_id null = todos los eventos (solo platform y shared);
                      -- organizer y event_shared: los del organizador, siempre de un evento (1.27b)
orders                id, buyer_id, buyer_email (respaldo), event_id, coupon_id nullable,
                      status (enum: pending|paid|failed|refunded|expired),
                      subtotal, discount (default 0), gateway, gateway_reference, gateway_fee, paid_at,
                      withdrawn_at nullable
                      -- withdrawn_at: el comprador la deshizo (retracto, 1.19c); solo en una orden `refunded`
                      -- subtotal: lo que se cobra, los precios menos el descuento del cupón (1.27)
                      -- gateway `sponsored`: la descarga gratis del evento patrocinado, $0 sin cupón (§3.6, 1.28)
payments              id, order_id nullable, sponsor_package_id nullable, gateway, reference unique, transaction_id,
                      status (enum: pending|approved|declined|voided|error|expired),
                      amount, charged_cents nullable, charged_currency nullable, method, payload,
                      expires_at, checked_at,
                      surplus_reason (enum: duplicate|amount|withdrawal) nullable, refund_due_at nullable,
                      refunded_at nullable, refunded_by nullable, refund_reference nullable
                      -- cada intento de pago (1.14); unique(gateway, transaction_id)
                      -- charged_*: lo que la pasarela dice que cobró al aprobarlo, en centavos (1.18b)
                      -- surplus_reason y refund_due_at: aprobado sin pagar su orden, o el de una orden deshecha
                      -- (withdrawal, 1.19c), por devolver a mano;
                      -- refunded_*: la devolución ya hecha, con su referencia (1.18b)
order_items           id, order_id, type (enum: photo|package),
                      photo_id nullable, bib_number nullable, face_person_id nullable, price,
                      discount (default 0), organizer_cost (default 0), photographers_cost (default 0),
                      settled_at nullable
                      -- paquete por dorsal (bib_number) o por cara (face_person_id), §3.3
                      -- discount: su parte del descuento de la orden, según su precio (1.27); se cobra price − discount
                      -- *_cost: lo que el organizador y los fotógrafos pusieron del descuento, frente a lo que
                      -- habrían ganado a precio completo (1.27b)
                      -- settled_at: cuándo se repartió el paquete entre sus fotógrafos (1.15)
order_item_photos     order_item_id, photo_id, unique(order_item_id, photo_id)
                      -- las fotos que cubría un paquete al confirmar la orden: al pagarse pasan a entitlement_photos (§3.3, 1.15c)
package_snapshots     order_item_id, photo_id, photographer_id, unique(order_item_id, photo_id)
                      -- fotos del reparto, al cerrar la subida
entitlements          id, buyer_id, buyer_email (respaldo), event_id,
                      type (enum: photo|package), photo_id nullable,
                      bib_number nullable, face_person_id nullable, order_item_id (unique)
                      -- uno por ítem pagado (1.15); un paquete lleva dorsal o persona
photo_downloads       order_id, photo_id, created_at, unique(order_id, photo_id)
                      -- la primera descarga de cada foto en cada orden pagada que la cubre (1.19c):
                      -- con una, la orden ya no se puede deshacer
photo_download_events id, order_id, photo_id, source (photo|archive|staff), device nullable,
                      os nullable, browser nullable, app nullable, created_at
                      -- cada descarga, desde la 1.46: cuándo, cómo y desde qué dispositivo, en
                      -- categorías (DownloadDevice). Sin IP ni User-Agent. staff: la bajó el admin
                      -- o el organizador para entregarla (1.30)
entitlement_photos    entitlement_id, photo_id, unique(entitlement_id, photo_id)
                      -- las fotos que el paquete cubría al confirmar la orden (1.15c), y las de un paquete
                      -- por cara, copiadas antes de borrar los datos faciales (1.11d)

ledger_entries        id, order_item_id, beneficiary_type (enum: platform|organizer|photographer),
                      beneficiary_id nullable, amount, status (enum: pending|available|paid),
                      available_at, payout_id nullable
                      -- beneficiary_id vacío: la plataforma, o la parte de los fotógrafos de un paquete sin repartir
                      -- available_at: desde cuándo entra a un corte: el cierre de la subida, o el pago si ya cerró (1.42)
                      -- payout_id: la liquidación que la paga o que la tiene por transferir (1.18, 1.42)
payouts               id, beneficiary_id, settlement_run_id nullable, amount, transfer_fee, method,
                      destination (encrypted json), reference nullable, status (enum: draft|paid),
                      paid_at nullable, created_by nullable, paid_by nullable
                      -- una liquidación a un usuario con todos sus roles (§3.4); draft = por transferir;
                      -- puede tener varias por transferir, de cortes distintos (1.42)
                      -- destination: copia de payout_accounts.details al crearla
                      -- created_by: quien hizo el corte; vacío en el automático
payout_lines          id, payout_id, event_id, beneficiary_type (enum: photographer|organizer), photos, packages,
                      amount, unique(payout_id, event_id, beneficiary_type)
                      -- el resumen de la liquidación por evento y rol (1.42)
settlement_runs       id, kind (enum: scheduled|all|event), event_id nullable, cutoff_at, created_by nullable,
                      payouts_count, amount, skipped_count
                      -- un corte de liquidación (§3.4, 1.42); event_id solo en «Liquidar ahora» de un evento
                      -- skipped_count: quienes esperan, sin verificar o sin cuenta de pago

login_link_uses       nonce_hash (pk), user_id, expires_at
                      -- enlaces para entrar sin contraseña ya usados (1.16); se borran al vencer

link_page_links       id, title, url, icon (enum), image_path nullable, position, is_active
                      -- los enlaces propios de la página de enlaces (1.31); url solo https://
                      -- image_path: la imagen opcional que reemplaza al ícono (1.31b)
link_page_hits        id, kind (enum: scan|visit|click), link_page_link_id nullable, event_id nullable,
                      label nullable, created_at
                      -- un escaneo de /qr, una visita directa a /enlaces o un clic en una fila (1.31)
                      -- label: copia del título del enlace o del nombre del evento al hacer clic, para que
                      -- el historial conserve el nombre si después se borra. Sin IP ni datos de la persona
```

**Fórmula de acceso:** un comprador puede descargar la foto X si existe un entitlement `photo` con `photo_id = X`, o un entitlement `package` en el mismo evento que cumple una de estas:

- sin `face_person_id` (el paquete del dorsal, en un evento sin caras), su `bib_number` tiene una `bib_detection` confirmada en X;
- con `face_person_id` (el paquete de una persona, 1.36), su persona tiene una cara en X (`face_detections`), o su dorsal tiene en X una `bib_detection` confirmada **sin cara** (`face_detection_id` vacío: de espalda o de lejos). Su dorsal es su `bib_number` (el que eligió al comprar o el que la cara le dio al selfie) o, si no tiene, el de su persona. Nunca cuenta su dorsal unido a la cara de otra persona: en una foto de grupo puede ser de otro;
- X está en sus `entitlement_photos`. Antes de borrar los datos faciales del evento (1.11d), las fotos de cada paquete por cara se copian ahí, para que el comprador no las pierda.

## 8. Pantallas

**Público / competidor**

- Inicio: eventos recientes y buscador
- Página del evento: buscador por dorsal o selfie (con su autorización) y galería
- Galería de resultados: grilla, vista ampliada, botón de paquete destacado
- Carrito y checkout
- "Mis compras": eventos comprados y descargas, con acceso por enlace mágico al correo
- Página de enlaces (`/enlaces`), a la que lleva el QR de los pendones (`/qr`) (1.31)

**Fotógrafo**

- Eventos disponibles para inscribirse
- «Vender mis fotos» (quien todavía no es fotógrafo) y su postulación en el perfil (1.3b)
- Subidor masivo con progreso por archivo y cupo restante
- Mis fotos por evento (solo para verlas; los dorsales los identifican el organizador y el admin)
- Ventas y saldo: pendiente, disponible y pagado; en las últimas ventas, el cupón de cada una y cuánto le costó (1.27b)
- En el evento patrocinado: las descargas de sus fotos en vez de ventas (§3.6, 1.28)
- Fotos vendidas: galería con cuántas veces se vendió cada una
- Ranking del evento, anónimo (1.17)

**Detalles de Mis fotos (1.17b)**

- **Eventos:** los que tienen fotos suyas o donde está aprobado, aunque todavía no haya subido; también donde subió y ya no está aprobado. Abre el más reciente con fotos suyas.
- **Apartados:** todas, identificadas (con algún dorsal confirmado), sin identificar, en proceso y con error, en el orden en que se tomaron. Las duplicadas solo se cuentan: el pipeline las descartó y no ocupan cupo.
- **Cada foto:** entera, con los recuadros de sus dorsales confirmados (los sugeridos y descartados no se muestran), el nombre del archivo y la hora de la cámara. Se amplía con la versión para OCR (1.920 px, sin marca de agua, enlace temporal), como en la identificación de dorsales; nunca el original.
- **Búsqueda por dorsal:** entre sus fotos con ese dorsal confirmado, por si un competidor le pregunta.
- **Sin ventas:** no dice cuántas veces se vendió cada foto, porque junto a los dorsales diría quién la compró (§12, decisión 22). Eso queda en «Fotos vendidas», sin dorsales.

**Organizador**

- Mis eventos (CRUD) y formulario de reglas
- Fotógrafos inscritos (aprobar o rechazar)
- Fotógrafos del evento: fotos subidas y vendidas de cada uno, y su comisión (1.17)
- Cupones del evento: el suyo y el compartido del evento, con usos, descuento dado y lo que le costaron (§3.5, 1.27b); no en el evento patrocinado
- Evento patrocinado, en la pestaña «Ventas»: fotos pagadas, usadas y que quedan, descargas gratis y sus paquetes (§3.6, 1.28)
- Identificación de dorsales: las fotos no identificadas de sus eventos

**Detalles de los paneles de ventas (1.17)**

- **Foto vendida:** una foto suelta pagada cuenta 1, y un paquete cuenta cada foto que el fotógrafo aportó a su reparto (`package_snapshots`): si aportó 10, son 10. Una foto que entra en dos paquetes cuenta dos veces. Así se cuentan el contador del panel, el resumen del mes, el ranking y las cifras del organizador.
- **Paquetes sin repartir:** no cuentan para los fotógrafos, ni en fotos ni en dinero, hasta que se reparten al cerrar la subida (§3.3); el ranking y la pestaña del organizador lo avisan mientras haya alguno. La comisión del organizador sí los incluye, porque su parte se registra al pagarse. Un paquete devuelto, o una orden que ya no esté pagada, no cuenta nunca.
- **Cuándo es la venta:** cuando el fotógrafo recibe su parte, al pagarse la foto suelta o al repartirse el paquete. El mes es el de Colombia.
- **Saldos:** lo ganado sale del libro (`ledger_entries`). Una parte se muestra disponible desde su `available_at`, aunque `ledger:release` le cambie el estado hasta una hora después (1.18); pagado es lo que tiene estado `paid`.
- **Últimas ventas del fotógrafo:** cada foto suelta y cada paquete al que aportó fotos, con cuántas fotos suyas y lo que recibió. Sin el dorsal del paquete: identificaría a quien compró. El botón de subir lleva al evento suyo con la subida abierta.
- **Galería del fotógrafo:** todas sus fotos vendidas, sueltas o en un paquete, una vez cada una con cuántas veces se vendió, la última vendida primero y por evento.
- **Ranking:** lo ven los fotógrafos aprobados del evento. El organizador que además fotografía su evento no ve lo ganado por los demás (con la pestaña «Ventas» sabría de quién es cada cifra), y su ranking no desempata por lo ganado. Salen todos los aprobados, también los que no han subido fotos (y quien tenga fotos aunque ya no esté aprobado), ordenados por fotos vendidas, luego por lo ganado y luego por fotos subidas. Las fotos subidas son las de su cupo (`event_photographers.photos_count`). Cada puesto lleva fotos subidas, vendidas y lo ganado; quien lo mira ve su nombre y los demás salen como «Fotógrafo N», con N su puesto.
- **Organizador:** en la pestaña «Ventas» del evento ve a los mismos fotógrafos con su nombre, sus fotos subidas y vendidas, y su propia comisión (total, pendiente, disponible y pagada). No ve lo que gana cada fotógrafo, y el orden no depende de eso (fotos vendidas, luego subidas, luego el nombre).

**Admin**

- Organizadores y fotógrafos (verificación)
- Identificación de dorsales: las fotos no identificadas de cualquier evento
- Deportes (crear, renombrar, desactivar)
- Eventos
- Ventas por evento, con todo el detalle (1.18b)
- Cupones, solo el superadmin: crear, desactivar, usos y costo por código y por campaña (§3.5, 1.27); también ve y desactiva los de los organizadores (1.27b)
- Patrocinados, solo el superadmin: activar o quitar el modo de un evento y registrar los paquetes que pagó el organizador, con el cupo usado y las descargas (§3.6, 1.28)
- Fotos ocultas por un reclamo (1.19b)
- Finanzas: libro contable, liquidaciones y devoluciones de pagos sobrantes (1.18 y 1.18b)
- Configuración global (Comisiones): comisión de plataforma, tope de comisión del organizador, comisión mínima y costo de transferencia
- Enlaces, solo el superadmin: la página de enlaces, sus enlaces y sus estadísticas (1.31)

**Detalles de Finanzas (1.18)**

- **Es el panel del admin:** `/dashboard` lo lleva ahí, y es lo primero de su menú. El admin que también es fotógrafo tiene su panel de ventas en `/dashboard` y Finanzas en el menú.
- **Saldos:** los de todos y los de cada fotógrafo u organizador: pendiente (subida abierta), disponible (entra al próximo corte), en liquidación (por transferir) y pagado. Primero quien tiene más por liquidar; quien no tiene cuenta de pago o no está verificado se marca.
- **Por transferir:** las liquidaciones de los cortes que falta registrar. Arriba, la fecha del próximo corte y, para el superadmin, «Liquidar ahora» de todos los eventos (1.42), con su vista previa por persona (1.43).
- **Cortes (1.43):** el historial, el más reciente primero, también los automáticos sin nada que liquidar. Cada corte con su tipo, quién lo hizo, el monto, las liquidaciones, cuántas personas esperaron y cuántas liquidaciones se cancelaron después; y su resumen por persona (con el estado de cada liquidación) y por evento (fotos, paquetes y lo de fotógrafos y organizador). Lo ve cualquier admin.
- **Libro contable (cuadre):** lo cobrado en las órdenes registradas es igual a la comisión de la pasarela, más las partes del libro (plataforma, organizadores, fotógrafos y paquetes sin repartir). Si no cuadra, lo dice con la diferencia. Las órdenes pagadas que todavía no se registran (segundos después del pago, o con `sales:settle`) se cuentan aparte.
- **El libro de cada persona:** su documento, su cuenta de pago completa (el número y el documento se copian con un toque, para hacer la transferencia), el próximo corte, las liquidaciones por transferir con el corte que las creó, las pagadas y cada parte del libro con su evento, su orden y su estado. Es la única pantalla que muestra la cuenta de pago completa. Un admin ve su propio libro, pero no las acciones de su liquidación.
- **Liquidaciones:** el historial, primero las que falta transferir.
- **Eventos patrocinados (1.28):** lo que pagaron los organizadores por sus paquetes de fotos, aparte del libro de ventas. Es ingreso de la plataforma, pero no sale de una orden: las descargas gratis no tienen partes en el libro, y el cuadre no cambia.

**Detalles de Ventas y Devoluciones (1.18b)**

- **Ventas:** va en el menú del admin, debajo de su panel. Los eventos con alguna orden pagada, el de la venta más reciente primero, con lo cobrado, las órdenes y los pagos por devolver. Cada evento muestra su reparto como el cuadre de Finanzas (pasarela, plataforma, organizador, fotógrafos y paquetes sin repartir) y sus órdenes pagadas con el comprador, la más reciente primero. Se buscan por correo o nombre del comprador, por número de orden o por dorsal de un paquete. Lo cobrado cuenta todas las órdenes pagadas: en los segundos entre el pago y su registro en el libro puede ser más que la pasarela y las partes. El contador de pagos por devolver de cada evento cuenta solo los de sus órdenes pagadas; los de una orden cobrada por otro monto están en Devoluciones.
- **La orden:** el comprador (correo, el correo con que compró si cambió, celular), cada foto suelta con su fotógrafo, cada paquete con las fotos que cubría al confirmarla y su reparto entre fotógrafos (si ya se hizo), las partes del libro de cada ítem con su estado y los intentos de pago, con cuál la pagó. Es la única pantalla que muestra quién compró (§12, decisión 22). En una orden pagada, cualquier admin reenvía el correo de compra y el superadmin corrige un correo mal escrito (1.26). También descarga las fotos que el comprador puede bajar, para entregárselas por otro medio (1.30). Junto a la fecha de pago, la última descarga del comprador con el dispositivo, y bajo cada foto si ya la descargó y cuándo (1.46).
- **Devoluciones:** en Finanzas, los pagos aprobados que no pagaron su orden (§9), y los de las órdenes deshechas (retracto, 1.19c), primero los que falta devolver, el más viejo primero. Cada uno con el motivo (pago repetido, otro monto o retracto), lo cobrado, el medio, la transacción de la pasarela, el comprador con su celular y la orden. Finanzas avisa cuántos faltan.
- **Devolver:** se devuelve todo lo cobrado, también la comisión de la pasarela: ese dinero nunca entró al libro y el libro no cambia. El admin la hace a mano (en el panel de Wompi o por transferencia) y registra la referencia y el día, entre el cobro y hoy. Se registra una sola vez y al comprador le llega un correo con el monto, el motivo y la referencia. Nadie registra la devolución de su propia compra: la registra otro admin, como las liquidaciones.
- **El comprador:** en la orden pagada ve que recibimos un pago repetido y que se lo devolvemos, y después que se lo devolvimos. Una orden que se cobró por otro monto no se puede volver a pagar, ni después de la devolución: la página dice que se le devolvió y que arme el carrito de nuevo.
- **Devolver una orden pagada completa** solo pasa con el retracto (§9, 1.19c): la orden queda `refunded`, sus partes del libro se borran y el pago que la pagó queda en Devoluciones con el motivo «Retracto». Por una queja fuera del plazo, no está en el MVP.

**Detalles de Fotos ocultas (1.19b)**

- **Para qué:** quien sale en una foto y no quiere que se venda, o el autor de una foto que otro subió, escribe con el número de la foto, que se ve al ampliarla («Foto N.º 1234», términos de uso, «Reclamos por una foto»).
- **Buscar y ocultar:** el admin busca la foto por su número y ve su miniatura, su evento y su fotógrafo. Solo se oculta una foto lista: una que sigue en el pipeline la volvería a marcar lista su job. Se oculta con un motivo (quién reclamó, cuándo y por qué) y queda quién y cuándo. La lista muestra las ocultas, la más reciente primero, y cada una se vuelve a mostrar con confirmación.
- **Qué cambia:** la foto oculta no sale en el evento, en las búsquedas ni en el carrito, porque todo eso pide fotos listas. Quien la compró la conserva: la foto suelta se entrega siempre, y un paquete la sigue cubriendo si se compró antes de ocultarla (`hidden_at` después del derecho), también en su reparto. Un paquete comprado después ya no la incluye, aunque la orden se haya confirmado antes. Una orden pendiente con la foto suelta ya no se puede pagar: el comprador arma el carrito de nuevo. Si el pago ya estaba en la pasarela, se entrega, porque la compra ya se hizo.
- **Lo que no cambia:** la vista previa con marca de agua y la miniatura siguen en sus direcciones públicas de Spaces (y en la caché del CDN). Nada las enlaza, pero quien guardó la dirección las sigue viendo. Si un reclamo lo exige (por ejemplo, de un menor), se borran a mano del bucket.
- **El admin que ocultó fotos** no se puede borrar de la base de datos (`hidden_by` lo impide, como `refunded_by`): conserva quién lo hizo.
- **Volver a mostrarla:** vuelve a estar lista, a verse y a venderse. Si nunca registró sus caras, el rescate (1.10b) la encola.

**Detalles de la página de enlaces (1.31)**

- **Para qué:** un solo QR impreso en todos los pendones (`photospeed.com.co/qr`), que nunca cambia. Lleva a una página de enlaces propia, como Linktree, que el superadmin gestiona. Es también el enlace de la bio en las redes.
- **Rutas,** con cuenta o sin ella:
    - `/qr` registra un escaneo y redirige a `/enlaces?origen=qr`. Ignora los parámetros que traiga.
    - `/enlaces` es la página. Registra una visita solo si la persona llegó directo, no desde `/qr`. La marca `origen=qr` va en la URL porque el lector de QR suele abrir `/qr` con sus propias cookies y el navegador abre `/enlaces` sin ellas (pasó en producción, 2026-11-24).
    - Cada fila pasa por `/enlaces/ir/{enlace}` o `/enlaces/evento/{slug}`, que registran el clic y redirigen. El destino sale del enlace guardado, nunca de la URL (sin redirección abierta). Un enlace borrado o inactivo, o un evento que ya no es público, redirige a `/enlaces`.
- **La página:** una columna angosta pensada para el celular, con los colores y tipografía de la marca (`docs/BRAND.md`), sin el menú del sitio. Arriba, el logo y un texto corto opcional. Todas las filas tienen el mismo formato: una miniatura cuadrada pequeña a la izquierda y el texto.
    - **Primero, los eventos:** los N públicos más recientes por fecha (N de 0 a 3, lo fija el superadmin). La miniatura es la portada del evento; sin portada, el color de la marca. Debajo del nombre: «15 nov · 1.240 fotos» si ya tiene fotos listas, o «15 nov · Fotos pronto» si todavía no.
    - **Después, los enlaces propios,** en el orden del superadmin: el ícono elegido (o la imagen, 1.31b) y el título. Las redes sociales son enlaces como los demás, no una fila aparte.
    - **Al final,** «Hecho con PhotoSpeed», que lleva al inicio.
    - **Sin eventos ni enlaces activos:** el logo y «Ver eventos», que lleva al inicio (`/#eventos`).
- **Íconos:** una lista cerrada que incluye las redes: enlace, cámara, calendario, información, tienda, correo, teléfono, ubicación, sitio web, estrella, Instagram, Facebook, TikTok, WhatsApp y YouTube.
- **Admin → Enlaces,** solo el superadmin:
    - **Página:** cuántos eventos mostrar y el texto corto (en `platform_settings`), con un botón «Ver página».
    - **Enlaces:** crear, editar, activar o desactivar, borrar y ordenar con ↑↓. Título, URL (solo `https://`) e ícono.
    - **Estadísticas:** filtro por hoy, 7 días, 30 días o un rango de fechas, en hora de Colombia. Muestra el total de escaneos, visitas y clics; los escaneos y visitas de cada día; y los clics por enlace y por evento, también de los borrados (con su nombre copiado).
- **Qué se cuenta:**
    - El QR es el mismo en todos los pendones, así que un escaneo no dice de qué evento viene. Se sabe por la fecha (el filtro por día) y por el clic que hace después.
    - Solo se guarda el tipo, el enlace o evento tocado y la fecha y hora. Nada de IP, User-Agent ni datos de la persona.
    - No cuentan los robots que leen el enlace para su vista previa (WhatsApp, Facebook, Google y otros, por el User-Agent) ni las peticiones `HEAD`.
    - Un mismo navegador no suma otro escaneo ni otra visita antes de 30 minutos: una cookie anónima, sin identificador, lo recuerda. Los clics cuentan todos.
    - Guardar un escaneo, una visita o un clic es una fila pequeña: se guarda en el request, sin cola.

## 9. Pagos

- **MVP:** Wompi (Bancolombia), con Nequi, PSE, tarjeta y botón Bancolombia. Todo se cobra en la cuenta de la plataforma (§12, decisión 3). En local y en los tests, la pasarela de prueba (`PHOTOSPEED_PAYMENT_GATEWAY=fake`) aprueba o rechaza el pago en una página de la app, sin credenciales; en producción no arranca.
- La integración va detrás de una interfaz `PaymentGateway` (`createCheckout`, `handleWebhook`, `findTransaction`), para poder cambiar o agregar pasarelas. La devolución (`refund`) se agrega cuando haga falta: en Wompi, PSE y Nequi se devuelven a mano.
- **La verdad del pago la da la pasarela,** nunca el navegador: por su aviso firmado (`POST /webhooks/pagos`, sin CSRF) o consultada desde el servidor. Cada actualización se aplica las veces que llegue sin cambiar nada (`ApplyPaymentUpdate`).
- **Cada intento es un `payment`,** con su referencia única (la pasarela no deja repetirla): si un PSE falla, el comprador vuelve a pagar con otra. Cobra el `subtotal` de la orden, sin recalcular precios.
- **Pagar** (`POST /ordenes/{id}/pagar`, 20 por hora por cuenta o, sin sesión, 60 por IP) lleva al Web Checkout de Wompi, firmado con el secreto de integridad y abierto 30 minutos (`checkout_minutes`). Wompi vuelve a la página de la orden con `?id=` de su transacción.
- **La página de la orden** le pregunta a Wompi por el último intento pendiente, cada 3 segundos como máximo: por la transacción con que volvió el comprador, solo si es de su intento, o por la referencia si volvió sin ella (el botón atrás, otra pestaña). Mientras el banco aprueba (un PSE, un Nequi) se actualiza sola y no deja pagar otra vez. «Pagar» también pregunta antes de abrir otro intento, para no cobrar dos veces.
- **Reglas:**
    - la orden queda pagada solo si se cobró su total exacto, en pesos (centavos × 100); si no, se registra para devolverlo a mano;
    - un intento aprobado ya no cambia; uno rechazado sí puede aprobarse, porque lo que manda es que se cobró;
    - un pago aprobado de una orden ya pagada (dos pestañas), o de otro monto, queda marcado para devolverlo a mano (`refund_due_at`); el admin lo ve en Devoluciones (1.18b, §8). Una orden con un pago aprobado que no la pagó ya no deja pagar y le dice al comprador que lo revisamos;
    - un PENDING que llega después del resultado de su transacción no cambia nada;
    - al pagarse, la orden dispara `OrderPaid`, del que salen los derechos y el reparto (1.15).
- **Vencimiento:** una orden sin pagar vence a las 24 horas (`order_expiry_hours`, `orders:expire` cada hora). Si después se aprueba un pago, igual queda pagada: el dinero ya se cobró. Por eso una orden vencida conserva la persona de su paquete por cara (sin datos faciales, 1.11b).
- **Conciliación:** `payments:reconcile` (cada 10 minutos) le pregunta a Wompi por los intentos pendientes de hace más de 5 minutos y hasta 7 días, por si un aviso se perdió. Un intento que nunca llegó a Wompi se cierra (`expired`) una hora después de vencer su página, ya consultado.
- **Doble clic en «Confirmar orden»:** las confirmaciones de una misma sesión van de a una (bloqueo de sesión de la ruta), y la segunda lleva a la orden que creó la primera.
- **La comisión de la pasarela** (`orders.gateway_fee`): Wompi no la informa en la transacción, así que se calcula con la tarifa del contrato al pagarse la orden y se descuenta antes del reparto (§3.2, decisión 2).
- **Retracto (1.19c, decisión 23):** el comprador puede deshacer una orden pagada durante los 5 días hábiles siguientes al pago (de lunes a viernes, sin festivos de Colombia), si no ha descargado ninguna de sus fotos. Se le devuelve todo lo pagado, sin descuentos (artículo 47 de la Ley 1480), así que la plataforma asume la comisión de la pasarela. La orden pierde sus derechos de descarga y se reversa su reparto. Los cortes de liquidación no esperan el retracto: si se deshace una orden ya liquidada, sus partes se quedan en la liquidación y la plataforma asume la devolución (§3.4, 1.42).
    - **El plazo** (`withdrawal_business_days`) vence al final del quinto día hábil después del día del pago, en hora de Colombia: pagada un viernes, el plazo va hasta el viernes siguiente, o más si hay festivos. Los festivos los calcula `BusinessDays`: los fijos, los de la Ley Emiliani (pasan al lunes) y los que dependen de la Pascua.
    - **Descargar** el original de cualquier foto de la orden la deja sin retracto, desde la orden, desde «Mis compras» o desde el enlace del correo. También cuando el admin o el organizador la descarga desde la orden para entregársela por otro medio, como WhatsApp (1.30). Cada descarga queda en `photo_downloads`, en todas las órdenes pagadas del comprador que cubren esa foto (una suelta y un paquete pueden cubrir la misma). Ver las vistas previas con marca de agua no cuenta.
    - **Quién y dónde:** quien puede ver la orden (su cuenta o el navegador que la creó). Va al final de la página de la orden pagada, discreto: un enlace de texto «Deshacer la compra» en «¿Problemas con tu compra?», con un diálogo que explica las condiciones. No sale en el correo ni arriba en la página. Los términos de uso lo explican en su sección «Retracto».
    - **Al deshacerla** (`WithdrawOrder`, con la orden bloqueada, como al descargar y al repartir un paquete): la orden queda `refunded` con `withdrawn_at`, sus partes del libro se borran (nunca estuvieron disponibles), el pago que la pagó queda por devolver con el motivo `withdrawal` y al comprador le llega un correo con el monto, el medio y el plazo (30 días). Un paquete deshecho ya no se reparte.
    - **La devolución** la hace el admin a mano, desde Devoluciones (1.18b): se registra la referencia y le llega el correo al comprador. La orden le muestra que se la devolvimos. Finanzas dice cuántas órdenes se deshicieron y la comisión de la pasarela que asumió la plataforma; lo cobrado y el cuadre no las cuentan.
    - Un pago aprobado después de deshacerla (otra pestaña) queda como pago repetido, para devolverlo.

## 10. Infraestructura

- **Forge:** 1 droplet para la app más workers de Horizon (cola `default` y cola `images` con más procesos).
- **Base de datos:** Postgres gestionado en DigitalOcean, o en el mismo droplet para el piloto.
- **Archivos:** Spaces con CDN para thumbs y previews. Los originales van en un bucket o prefijo privado. El bucket necesita CORS que permita `PUT` desde el dominio de la app, para las subidas directas con URL prefirmada. En local, sin credenciales de Spaces, `PHOTOSPEED_MEDIA_DISK=media_local` usa un disco local que Laravel sirve y que acepta las mismas subidas firmadas.
- **Colas:** Redis gestionado o en el droplet.
- **Rekognition:** región `us-east-1`, con un usuario IAM propio por entorno (local y producción) y permisos solo de Rekognition: lectura de texto, caras y colecciones.
- **Monitoreo:** Sentry o Flare para errores, y Horizon para las colas.
- **Backups:** diarios de la base de datos. Las fotos se guardan 2 años desde la fecha del evento y después se pueden borrar (§12, decisión 6; el comando es la tarea 2.12).

## 11. Plan de trabajo

Cada casilla es aproximadamente una sesión de Claude Code. Al terminarla, se marca.

### Fase 1 — MVP

- [x] 1.1 Proyecto base: Laravel + Inertia React TS + Tailwind 4 + Pest + Horizon, con disco `spaces` (driver s3) para DigitalOcean Spaces
- [x] 1.2 Autenticación (registro, login, verificación de correo) y roles con spatie/permission
- [x] 1.3 Perfiles de fotógrafo y organizador, con datos de pago cifrados
- [x] 1.3b Pedir el rol de fotógrafo desde la cuenta y postularse para la verificación
    - Ajustes → «Vender mis fotos» y el menú lateral: el rol se da al pedirlo, con los términos para fotógrafos (§2.1).
    - La postulación (perfil, documento y cuenta de pago, sin archivos) va a revisión; el admin la verifica o la rechaza con un motivo, y se puede enviar de nuevo (§2.2).
    - Mientras no esté verificado, «Mis ventas» muestra arriba un aviso con cómo va su postulación y el enlace para completarla.
- [x] 1.4 Eventos: CRUD del organizador, estados y slug público
- [x] 1.5 Reglas del evento: formulario, validaciones y topes globales
- [x] 1.6 Inscripción de fotógrafos (modos `open` y `approval`, cupos)
    - Mostrar las instrucciones del evento (`guidelines`) antes de inscribirse.
- [x] 1.6b Hora de inicio del evento y preventa del paquete (antes tarea 2.6)
    - Hora de inicio del evento (`events.start_time`).
    - Precio de preventa del paquete, opcional, con un periodo de preventa con fecha y hora (`presale_starts_at`, `presale_ends_at`). Detalles en §3.1. La 1.15c quitó el periodo: abre con la primera foto y cierra con la subida.
    - En esta tarea solo se configura. El cobro con el precio de preventa se conecta en la 1.13 y la 1.15 (ver §12, decisión 12).
- [x] 1.7 Subida directa: endpoint de URLs prefirmadas, confirmación y validación de cupo por fotógrafo
- [x] 1.8 Subidor en React: arrastrar carpeta, cola paralela, reintentos y progreso
- [x] 1.9 `ProcessPhotoJob`: EXIF, phash, thumb, preview con marca de agua
    - Encolarlo desde `ConfirmPhotoUpload`. Un duplicado descartado libera su cupo (`photos_count`).
- [x] 1.10 `DetectBibsJob` con Rekognition, filtro por rango y umbrales
- [x] 1.10b Rescatar fotos atascadas en el pipeline
    - Un comando programado vuelve a encolar las fotos que llevan un rato en `uploaded` o en `processed`, porque un job perdido (un despliegue, un reinicio de Redis) las deja invisibles para siempre. Reemplaza a `photos:detect-bibs`.
- [x] 1.11 Identificación de dorsales del organizador y el admin (confirmar los sugeridos, corregir, agregar, rechazar)
    - El organizador, en sus eventos; el admin, en cualquiera.
    - Trabaja sobre las fotos no identificadas (§4.3). Mientras nadie las identifica, siguen como no identificadas: se ven y se venden sueltas en su apartado.
    - El fotógrafo no participa (§12, decisión 16).
- [x] 1.11b Caras del evento: `IndexFacesJob` (antes tarea 2.1)
    - Colección de Rekognition por evento, `face_detections` y personas (`face_people`), con la regla de nitidez (§5.1).
    - Asociar cada dorsal leído a su cara.
    - Para todos los eventos, sin opción de apagarlo: eliminar `event_rules.face_search_enabled` con una migración nueva (§12, decisión 18).
- [x] 1.11c Identificación por cara y dorsal (antes tarea 2.3)
    - Dorsal de cada persona, números que no son dorsales, correcciones, propagación y desempate (§5.1). Lo dudoso va a «Con sugerencia» de la 1.11.
    - Calibrar los umbrales con las fotos de la prueba.
- [x] 1.11d Borrado de datos faciales (antes tarea 2.4)
    - Comando programado (`faces:delete-expired`) que borra la colección del evento y sus `face_detections` a los 90 días del fin de ventas, o del cierre de la subida si no tiene fin de ventas. La copia a `entitlement_photos` se conecta en la 1.15, cuando existan los entitlements.
    - Después del borrado, la identificación por cara (1.11c) deja de correr en ese evento: sin caras borraría los dorsales con origen `face`, que se conservan.
    - «Borrar mis datos» con un selfie (§6).
- [x] 1.12 Página pública del evento y búsqueda por dorsal
    - Conectar los eventos publicados al inicio (`GetHomePageData::recentEvents()` y el contador) con enlace a `/eventos/{slug}`, y eliminar `/styleguide/inicio` y su método en `DemoData`.
    - La galería aparece apenas hay resultados, también durante la preventa. Mientras la preventa esté abierta, la oferta del paquete muestra su precio de preventa (§4.3).
    - Apartado de fotos no identificadas (en `ready` sin dorsal confirmado), para revisarlas y comprarlas sueltas (§4.3).
- [x] 1.12b Búsqueda por selfie con autorización biométrica (antes tarea 2.2)
    - Aviso junto al botón del selfie, con enlace a los términos, y `face_consents` al subirlo, con cuenta o sin ella (§6). El selfie se procesa en memoria y no se guarda.
    - Muestra las fotos de su persona, también las que no tienen su dorsal legible (§5.1).
    - El paso del selfie del paquete sin fotos (se quitó en la 1.15c).
    - El paquete por cara de quien no tiene dorsal leído (§3.3). Su compra y su reparto se conectan en la 1.13 y la 1.15.
- [x] 1.13 Carrito (foto suelta / paquete) y creación de orden
    - Decisiones 20 (evento que paga el organizador: va con la 2.9) y 21 (comisión mínima: precio mínimo por evento, §3.1) resueltas antes de empezar.
    - Precio del paquete con `Event::packagePriceAt()`. Las fotos sueltas se venden siempre a su precio normal, también durante la preventa (§4.3).
    - El carrito del navegador (1.12) guarda el precio del momento en que se agregó: la orden recalcula los precios en el servidor (una preventa puede cerrar con el paquete en el carrito).
    - El paquete por cara (1.12b) llega del carrito con el id de la persona: la orden solo lo acepta si es la persona de la búsqueda por selfie de esa sesión (`SelfieMatch`), para que nadie compre (y luego descargue) las fotos de la cara de otro. Es la primera persona de la búsqueda que todavía existe (`GetSelfieResults::person()`), no cualquiera de las parecidas. El carrito dura lo que la pestaña y la sesión vence a las 2 horas sin uso: si ya no se puede verificar, la orden lo dice con claridad y pide repetir el selfie.
- [x] 1.14 Integración con la pasarela: checkout y webhook idempotente
    - Decisión 3 resuelta antes de empezar: todo se cobra en la plataforma, con Wompi. Las órdenes sin pagar vencen a las 24 horas.
    - Hecho: el pago desde la página de la orden, el aviso firmado, la consulta al volver y la conciliación, el vencimiento y el doble clic (§9). En local, la pasarela de prueba.
- [x] 1.15 Al confirmar el pago: entitlements, snapshot del paquete y reparto en `ledger_entries` (con tests exhaustivos del reparto)
    - Decisión 2 resuelta antes de empezar: la comisión de la pasarela se calcula con la tarifa del contrato y se descuenta antes del reparto.
    - Hecho: los derechos y el libro al pagar, el reparto del paquete al cerrar la subida (`sales:settle`) y la copia de las fotos de cada paquete por cara a `entitlement_photos` antes de borrar los datos faciales (§3.2, §3.3). El paquete sin fotos pasó a la 1.15b.
- [x] 1.15b Paquete sin fotos (reemplazada por la 1.15c: ya no se venden paquetes sin fotos)
    - Plazo: 30 días desde el cierre de la subida (§12, decisión 15). Tiene que vencer antes del borrado de los datos faciales (90 días), porque sin caras el selfie no encuentra a nadie.
    - Un correo al cerrar la subida al comprador de un paquete sin fotos, con los pasos y el plazo. Los términos de uso (1.19) ya lo prometen: poner el plazo en el texto y cambiar su versión.
    - El selfie (1.12b) ya se ofrece en los resultados del dorsal sin fotos: falta unir la persona que encuentre al paquete comprado y repartirlo con sus fotos.
    - Elegir hasta 20 fotos sin identificar (`entitlement_photos`) y repartirlo con ellas.
    - Pedir la devolución: lo pagado menos la comisión de la plataforma sobre lo pagado. La devolución es a mano (1.18b) y su parte del libro se ajusta.
    - Hecho: el correo con el enlace firmado, la página del paquete con los tres pasos, el reparto al resolverlo, la devolución con el ajuste del libro, la resolución sola cuando aparecen fotos y el vencimiento (§3.3, «Detalles (1.15b)»). La 1.18b muestra las devoluciones pedidas (`resolution = refund`) para hacerlas a mano.
- [x] 1.15c Preventa solo con fotos (§3.1, §3.3, §12 decisión 15)
    - La preventa abre con la primera foto lista del evento y cierra con la subida; el organizador solo decide si hay preventa y su precio.
    - Un paquete solo se vende si su dorsal o su persona ya tiene fotos, y guarda las fotos que cubría al confirmar la orden.
    - Se quita el paquete sin fotos de la 1.15b: el correo, la página `/paquetes/{id}`, la devolución, el plazo, la comisión retenida del organizador (1.18) y las devoluciones de paquetes en la 1.18b.
    - Hecho: la regla en el carrito, la orden y la página pública; `order_item_photos`; la preventa automática en el formulario de reglas; los términos para compradores y su versión (§3.1, §3.3).
- [x] 1.16 Mis compras: login por enlace mágico, historial de eventos comprados y descargas con URL temporal firmada
    - Las cuentas creadas en el checkout (1.13) no tienen contraseña, ni correo verificado, y tienen un nombre provisional (lo que va antes de la @). El enlace mágico verifica el correo; el nombre lo cambia la persona en su cuenta.
    - Hecho: el enlace para entrar sin contraseña (también en el correo de compra), «Mis compras» con el estado de cada paquete, la descarga del original con la fórmula de acceso, las descargas en la orden pagada y crear contraseña sin la actual (§4.3, «Detalles de Mis compras»).
- [x] 1.17 Paneles de ventas del fotógrafo y del organizador
    - Nadie más que el admin ve quién compró ni sus datos (§12, decisión 22). Los términos para fotógrafos y la política de datos (1.19) ya describen estos paneles: si cambian, se cambia el texto.
    - **Fotógrafo:** cuánto ha vendido y ganado, y una galería de sus fotos vendidas con cuántas veces se vendió cada una.
    - **Ranking por evento, para sus fotógrafos:** los puestos por fotos vendidas, con fotos subidas, vendidas y lo ganado en cada puesto. El que lo mira ve su nombre en su puesto; los demás salen como «Fotógrafo 1», «Fotógrafo 2». Con pocos fotógrafos el anonimato es débil (con dos, cada uno sabe lo del otro).
    - **Organizador:** qué fotógrafos subieron fotos a su evento, cuántas subió y cuántas vendió cada uno, y su propia comisión. No ve lo que gana cada fotógrafo.
    - Hecho: el panel del fotógrafo con datos reales (saldos, mes y últimas ventas), la galería de fotos vendidas, el ranking del evento y la pestaña «Ventas» del organizador. Se eliminó la demo `/styleguide/fotografo` (§8, «Detalles de los paneles de ventas»).
- [x] 1.17b Mis fotos por evento (§8)
    - El fotógrafo ve las fotos que subió a cada evento, solo las suyas y solo para verlas: los dorsales los identifican el organizador y el admin (§12, decisión 16).
    - Hecho: «Mis fotos» en el menú, con apartados por estado, búsqueda por dorsal y la foto ampliada con lupa; enlaces desde el evento y el subidor (§8, «Detalles de Mis fotos»).
- [x] 1.18 Admin: libro contable, saldos disponibles y registro manual de liquidaciones
    - Hecho: Finanzas como panel del admin, con los saldos, el cuadre del libro y el libro de cada persona; las liquidaciones en dos pasos con el correo al beneficiario, solo a verificados y nunca la propia; `ledger:release` cada hora; y los días de retención en Comisiones (§3.4, §8 «Detalles de Finanzas»).
- [x] 1.18b Admin: ventas por evento y devoluciones de pagos sobrantes
    - Ventas por evento con todo el detalle (comprador, fotos, reparto), para tener control si algo pasa (§12, decisión 22).
    - Los pagos aprobados que no pagaron su orden (un segundo pago de la misma orden, o un monto distinto, §9), para devolverlos a mano. Hoy solo quedan en el log (`critical`).
    - Al marcar hecha la devolución de un pago sobrante, le llega un correo al comprador.
    - Hecho: Ventas en el menú del admin (eventos, órdenes con búsqueda y el detalle de cada orden), los pagos sobrantes marcados al aprobarse (el `critical` sigue para el monitoreo de la 1.20), Devoluciones en Finanzas con el registro, el correo y el aviso en la orden del comprador. Se devuelve todo lo cobrado y la orden cobrada por otro monto no se vuelve a pagar (§8, «Detalles de Ventas y Devoluciones»).
- [x] 1.19 Páginas legales (tratamiento de datos, términos para fotógrafos, compradores y organizadores)
    - Términos para compradores: la preventa (la 1.15c la cambió: solo se vende con fotos, §3.3).
    - Tratamiento de datos: los dos tratamientos de rostros (las caras de las fotos del evento y el selfie), la transferencia internacional a AWS y el borrado (§6).
    - Términos de uso: quien sube un selfie autoriza su uso, con cuenta o sin ella (§6). Al crear una cuenta (registro o checkout) se aceptan los términos y condiciones, y se guarda qué versión y cuándo (`users.terms_version` y `terms_accepted_at`). El checkout ya lo guarda (1.13); falta el registro. El resumen de pago (`pages/public/checkout/show.tsx`) también enlaza a `/terminos`.
    - Publicarlos en `/terminos`: el aviso del selfie ya enlaza ahí (`SelfieNotice`, `FaceDataErasureController`, `SelfieSearch`). La versión que guarda `face_consents` sale de `config('photospeed.terms_version')`: cambiarla con cada versión de los términos.
    - Términos para organizadores, que se aceptan al solicitar el rol: el organizador informa y obtiene en la inscripción de la carrera la autorización de los participantes para el reconocimiento facial, también la de los padres o acudientes de los menores, y responde por ello (§6). Se revisan con asesoría jurídica.
    - Hecho: las cuatro páginas, la aceptación en el registro y en la solicitud de organizador, y los enlaces del pie (§6, «Páginas legales»). Lo que sigue pendiente en los textos está anotado ahí.
- [x] 1.19b Textos legales con lo tomado de Fotop (§6, «Páginas legales»)
    - Menores: la declaración en las casillas del registro y del checkout, en el aviso del selfie y en «Borrar mis datos». Mayores de 18 años en la casilla de fotógrafo y en la solicitud de organizador.
    - El modelo de intermediario en los cuatro textos (decisión 4), las fotos disponibles 2 años (decisión 6) y el canal de reclamos por una foto.
    - El admin oculta una foto, y la vuelve a mostrar (`PhotoStatus::Hidden`, que hoy nada asigna).
    - Una versión nueva de los textos (`terms_version`).
    - Hecho: la declaración de mayoría de edad en las casillas y en el aviso del selfie, los cuatro textos con los menores, el intermediario, los 2 años de las fotos (`photo_retention_years`) y los reclamos, el número de la foto al ampliarla, y Fotos ocultas en el menú del admin (§8, «Detalles de Fotos ocultas»). Versión `2026-10-20`.
- [x] 1.19c Retracto: deshacer una orden pagada (§9, decisión 23)
    - Registrar las descargas, para saber si una orden ya se descargó.
    - Pedir el retracto y devolver la orden: se quitan los derechos de descarga y se reversa el reparto, y al comprador le llega un correo. La devolución en Wompi es a mano, como en la 1.18b.
    - Calcular los días hábiles con los festivos de Colombia (Ley Emiliani y los que dependen de la Semana Santa).
    - La parte del fotógrafo y del organizador queda disponible cuando vencen los días de retención y el retracto, lo que pase último (hasta la 1.42, que lo cambió por los cortes).
    - El texto del retracto en los términos de uso.
    - Hecho: los festivos y el plazo (`BusinessDays`, `withdrawal_business_days`), las descargas en `photo_downloads`, «Deshacer la compra» discreto al final de la orden pagada, la orden `refunded` con sus partes del libro borradas y su pago en Devoluciones con el motivo «Retracto», los correos, la línea de Finanzas, las partes disponibles después del retracto y la sección «Retracto» de los términos (§9, «Retracto»). Versión `2026-10-21`.
- [x] 1.20 Despliegue en Forge, workers, backups y monitoreo
    - El código que pide el despliegue y la guía `docs/deploy-forge.md`, en el orden en que se hace. Lo que se hace en los paneles (Forge, Spaces, Resend, Wompi, AWS) y las mediciones quedan en la 1.20b.
    - Hecho:
        - `uploads:prune`, cada día: borra los originales que llevan más de un día sin foto en los eventos con la subida abierta o cerrada hace menos de una semana, y las portadas subidas que no se procesaron (§5).
        - Los `critical` del log llegan por correo a `PHOTOSPEED_ALERTS_EMAIL`, como mucho uno igual cada 10 minutos, aunque la transacción que los registró se revierta. Al mismo correo llegan las colas de Horizon que esperan de más (la de imágenes, después de 10 minutos).
        - El respaldo diario de la base con spatie/laravel-backup: un `pg_dump` en un zip cifrado, en un bucket privado de Spaces aparte, que se guarda 2 semanas, 2 meses (semanal) y 6 meses (mensual), con aviso si falla o si el último tiene más de un día. Los respaldos de Forge no vienen en su plan de USD 19.
        - Los procesos de imágenes de Horizon se fijan con `HORIZON_IMAGES_PROCESSES`. La guía explica cómo sumar workers para un evento grande.
        - `app:preflight` revisa la configuración de producción (con `--connect`, también la base, Redis y los buckets).
- [ ] 1.20b Puesta en producción (en los paneles, con la guía `docs/deploy-forge.md`)
    - Crear el servidor y el sitio en Forge, con subidas de PHP de al menos 21 MB (el selfie llega del celular sin reducir, hasta 20 MB, `Selfie::MAX_KB`), Spaces (los dos buckets, CORS y llaves), el correo con Resend (el dominio verificado y el plan Pro antes de vender), el monitor de `/up` y las alertas del droplet. `app:preflight --connect` sin errores.
    - Correr el primer respaldo y probar una restauración en una base aparte.
    - Wompi: abrir la cuenta de comercio, poner las llaves de producción (`WOMPI_*`, `PHOTOSPEED_PAYMENT_GATEWAY=wompi`) y registrar en su dashboard la URL de eventos `{APP_URL}/webhooks/pagos`, una por ambiente. Confirmar la tarifa del contrato. Probar un pago real con Nequi, PSE y tarjeta, y su devolución a mano.
    - En el ambiente de pruebas de Wompi, pagar la misma orden en dos pestañas y confirmar que el segundo pago aparece en Devoluciones (1.18b), que se puede devolver desde el panel de Wompi o por transferencia, y que al registrar la referencia le llega el correo al comprador. Confirmar en el contrato si las devoluciones de tarjeta se hacen desde el panel.
    - Llenar los datos del responsable de los datos (`PHOTOSPEED_LEGAL_*`) y pasar los textos legales por la revisión del abogado antes de vender (§6, «Páginas legales»). Confirmar con él que los datos borrados sigan hasta 6 meses en los respaldos.
    - Activar en la cuenta de AWS la exclusión de los servicios de IA (AWS Organizations, «AI services opt-out policy») para Rekognition: los textos legales dicen que el selfie no se guarda.
    - Medir cuánto tarda el pipeline por foto con fotos reales (los fotógrafos exportan a unos 3.000 px de lado largo, 3–5 MB) y fijar `HORIZON_IMAGES_PROCESSES`. Un evento con 30 fotógrafos puede pasar de 150.000 fotos; se estima ~1 s de procesador por foto y Rekognition no debería ser el límite. La meta es que el procesamiento vaya al ritmo de las subidas, con cada foto lista minutos después de subirla.
    - Medir «borrar mis datos» (1.11d) con muchos eventos con caras: hace una búsqueda por colección dentro del request, 5 a la vez (`EraseFaceData::CONCURRENCY`). Ajustarlo al límite de peticiones por segundo de Rekognition y al tiempo máximo del request (60 s).
    - Medir la identificación por cara (1.11c) con un evento grande: memoria del worker y cuántas vueltas tarda la primera escritura. En la prueba, 1.543 fotos tardaron 0,3 s.
    - Revisar los límites de llamadas por segundo de Rekognition en la cuenta y pedir que los amplíen si hace falta. Costo de referencia: unos USD 0,004 por foto con dorsales y caras (unos USD 600 para 150.000 fotos).
    - Borrar los datos de prueba antes de abrir (docs/deploy-forge.md, sección 8).
    - Avance (2026-11-09):
        - Hecho: el servidor y el sitio en Forge con despliegues sin caída, la base, el SSL, Horizon y el scheduler (con aviso por latidos), el admin, el `.env` y `app:preflight --connect` sin errores; los dos buckets de Spaces con CORS y llaves; Resend con el dominio, DMARC y la llave (por el puerto 2587: DigitalOcean bloquea el 587); el usuario IAM de producción y la exclusión de los servicios de IA; el primer respaldo; UptimeRobot y las alertas del droplet; Wompi con las llaves de prueba y la URL de eventos, y las pruebas de punta a punta con una compra en el ambiente de pruebas, con el pago doble. La primera medición: unos 3,7 s por foto con 3 procesos, unas 2.900 fotos por hora (docs/deploy-forge.md, sección 10). Los arreglos que salieron del despliegue: la seguridad de Symfony y Resend (PR #42), los avisos de los respaldos (PR #43), y el español por defecto, los correos de la cuenta en la cola, el tiempo máximo del SMTP, el aviso de salir de la subida con el precargado de los enlaces y las revisiones de `APP_KEY` y del idioma en `app:preflight`.
        - Falta: probar una restauración, la cuenta de comercio y las llaves de producción de Wompi con los pagos reales, la revisión del abogado, el plan Pro de Resend, la alerta de AWS Budgets y las cuotas de Rekognition, revisar `imagick` en el servidor, borrar los datos de prueba y medir con las fotos exportadas del primer festival.
- [x] 1.21 Hora de cierre de la preventa (§3.1)
    - El organizador puede fijar, si quiere, la fecha y hora en que cierra la preventa, entre el inicio del evento y el cierre de la subida. Vacía, cierra con la subida, como desde la 1.15c. Lo demás no cambia: abre con la primera foto, el paquete solo se vende a quien ya tiene fotos y el reparto se calcula al cerrar la subida.
    - Hecho: `event_rules.presale_ends_at` (vuelve, ahora opcional); `Event::presaleEndsAt()` toma la más temprana entre esa hora y el cierre de la subida; el campo «Cierre de la preventa» en el formulario de reglas, deshabilitado sin precio de preventa; la hora en la página pública, el pago y la página del evento del fotógrafo; los términos para compradores y su versión (2026-11-09).
- [x] 1.22 Cloudflare con proxy y protección contra bots
    - Para el primer festival: ver la IP real de cada visitante detrás del proxy de Cloudflare, frenar a los bots en los formularios públicos que cuestan (Rekognition, correos, cuentas) y subir los límites por IP, porque cientos de corredores comparten la IP del wifi del evento o de su operador móvil.
    - Hecho: la app confía en `X-Forwarded-For` y `X-Forwarded-Proto` solo desde los rangos de Cloudflare (`config/cloudflare.php`, `bootstrap/app.php`); Turnstile (`App\Rules\Turnstile`, el campo `cf-turnstile-response` y el componente `Turnstile`) en el registro, la búsqueda por selfie, «borrar mis datos» y «entrar con correo», revisado antes de Rekognition y del correo. Sin las llaves no se pide, y si Cloudflare no responde deja pasar con un aviso en el log; `app:preflight` exige `TURNSTILE_SITE_KEY` y `TURNSTILE_SECRET_KEY`. Los límites por hora: búsqueda por selfie 100 por IP, «borrar mis datos» 30, «entrar con correo» 5 por correo y 100 por IP, confirmar la orden 10 por cuenta o 60 por IP, pagar 20 por cuenta o 60 por IP. Falta hacer los pasos en los paneles de Cloudflare y Forge, en orden: `docs/deploy-forge.md`, sección 11 (2026-11-09).
- [x] 1.23 Eventos sin dorsales (§4.1, §12 decisión 24)
    - Para el primer festival, que no tiene dorsales: el organizador desmarca «Este evento usa dorsales» y el competidor encuentra sus fotos con un selfie, y compra fotos sueltas o el paquete de su cara.
    - Hecho: `events.uses_bibs` (migración nueva, `true` en los eventos que ya existen) y la casilla en el formulario del evento; `DetectBibsJob` no llama a Rekognition sin dorsales y deja la foto en `ready` para registrar sus caras, también desde `photos:requeue-stuck`; en la página pública no hay buscador por dorsal, el selfie es la acción principal y «Ver todas las fotos del evento» lleva al apartado de no identificadas con todas las fotos listas; `/eventos/{slug}/resultados` vuelve a la página del evento; sin pestaña «Dorsales» (sus rutas responden 404), sin el evento en Admin → Dorsales y sin el rango de dorsales en las reglas (se conserva el guardado); en «Mis fotos» las fotos quedan «Lista», sin los apartados ni la búsqueda por dorsal (2026-11-09).
- [x] 1.24 Gestor de contenidos del inicio (§12, punto 11)
    - Para el primer festival: el admin cambia las fotos del inicio sin tocar el servidor, y recorta en el mismo lugar las que no vienen en la proporción del bloque.
    - Alcance: las fotos del hero, «Así de rápido» e «Instantes», con su descripción y su autor (obligatorios, `docs/BRAND.md` §8), el pie y la exposición del hero, el dorsal y su recuadro en «Así de rápido» (el dorsal es opcional: sin él, la foto dice «Encontrada con un selfie» y el recuadro puede marcar la cara), y el deporte en «Instantes» (hasta 12 fotos, en el orden que fije el admin). Los textos del inicio no se editan.
    - Recorte: el hero se recorta en 2:3 (en el celular se ve en 4:5 desde el centro) y «Así de rápido» en 1:1; «Instantes» conserva la forma de cada foto. Al subir una foto se usa el recorte más grande centrado, y el admin lo ajusta cuando quiera: el original queda privado y las versiones se vuelven a generar desde él. El recuadro del dorsal se marca sobre la foto recortada, así que un recorte nuevo lo borra.
    - Hecho: la tabla `home_images`, Admin → Inicio (`/admin/home-content`), la subida directa a Spaces como las portadas (`home/originals/{uuid}`, versiones WebP públicas en `home/{token}-{ancho}.webp`), `ProcessHomeImage` en la cola `images` (el recorte, la exposición del EXIF del hero y el reemplazo de la foto anterior al quedar lista), el componente `ImageCropper` (`react-image-crop`), `uploads:prune` para los originales que ninguna foto usa, y el inicio, que usa primero el gestor y después el archivo provisional (`PHOTOSPEED_HOME_CONTENT`) (2026-11-10).
- [x] 1.25 Usuarios en el admin
    - Para dar soporte: ver las cuentas, encontrarlas, ayudar a quien no puede entrar y deshabilitar a quien incumple la política de uso. Los usuarios no se borran: tienen ventas y saldos en el libro.
    - Lista (Admin → Usuarios, `/admin/users`): el más reciente primero, 25 por página, con búsqueda por nombre, correo, celular o documento y filtros por rol (competidor, fotógrafo, organizador, admin) y estado (correo sin verificar, deshabilitadas).
    - Ficha: los datos de la cuenta (correo, celular, documento, registro, correo verificado, si tiene contraseña, doble factor, versión de los términos), su estado como fotógrafo u organizador con sus cifras, sus órdenes pagadas (las 10 más recientes, con enlace a Ventas) y el enlace a su saldo en Finanzas.
    - Soporte: enviar el enlace para cambiar la contraseña (el de «olvidé mi contraseña»: el admin nunca escribe ni ve una contraseña), reenviar la verificación del correo y quitar el doble factor a quien perdió el celular. Cada acción queda en el log con el admin que la hizo.
    - Deshabilitar (`users.disabled_at`, `disabled_reason`, `disabled_by`): con motivo obligatorio, se puede deshacer. La cuenta no puede entrar de ninguna forma: `EnsureAccountIsEnabled` cierra su sesión en la siguiente petición y la lleva al login con el aviso, y no se le envían enlaces para entrar. Sus fotos y eventos siguen a la venta y su saldo sigue en el libro. Le llega un correo con el motivo, y otro al habilitarla. No se puede deshabilitar la propia cuenta ni la de otro admin.
    - Fuera: cambiar el correo de un usuario (salvo el correo mal escrito de un comprador, 1.26), cambiar roles (pasan por Verificaciones), borrar y entrar como el usuario.
    - Hecho (2026-11-11).
- [x] 1.26 Soporte de compras: correo de compra, acceso sin cuenta y guardar en el iPhone
    - Pasó en producción: una compradora sin cuenta escribió mal su correo (el correo de compra rebotó), descargó su foto en el iPhone, que la dejó en Archivos y no en Fotos, y al volver a la página la orden ya no existía para ella: la sesión es lo único que la recordaba.
    - **Reenviar el correo de compra** (Ventas → la orden pagada, cualquier admin): el mismo correo, con un enlace nuevo, al correo que tiene hoy la cuenta. Uno por orden por minuto. Queda en el log con el admin que lo hizo.
    - **Corregir el correo** (solo el superadmin): solo si la cuenta nunca verificó su correo (nunca entró con un enlace), porque uno verificado ya le llega y cambiarlo le entregaría la cuenta a otro; y si el correo nuevo no es de otra cuenta. El correo nuevo reemplaza al de la cuenta, en minúscula y sin verificar; los enlaces enviados al anterior dejan de servir (van firmados con él) y le llega el correo de compra al nuevo. La orden conserva el correo con que se compró («Compró con»). Queda en el log quién lo cambió, de cuál a cuál.
    - **El acceso sin cuenta:** las órdenes creadas sin sesión también quedan en una cookie cifrada (`photospeed_orders`, las 20 más recientes) por 30 días (`guest_orders_days`). Con cuenta no se guarda: la orden ya es suya, y la cookie sobreviviría a cerrar la sesión en un celular prestado. Como la sesión, no inicia sesión.
    - **Guardar en el iPhone:** con el menú de compartir archivos, el botón de cada foto es «Guardar en Fotos»: baja el original por la misma descarga (queda registrada) y abre el menú, donde está «Guardar imagen». Si el teléfono pide otro toque, el botón queda en «Toca para guardar» con la foto ya bajada; si algo falla, descarga como siempre. Sin ese menú, una nota dice que la foto queda en Archivos → Descargas. En los demás dispositivos no cambia.
    - Hecho (2026-11-18).
- [x] 1.27 Cupones de descuento, fase 1: los del superadmin (§3.5)
    - De la plataforma, gratis (100%) y compartido especial; porcentaje o monto fijo sobre el total de la orden; evento o todos, vigencia, usos y código personal.
    - Tabla `coupons`; el descuento en la orden (`orders.subtotal` pasa a ser lo que se cobra: precios menos descuento) y en cada ítem; el reparto en el libro según quién paga; el campo «¿Tienes un código?» en el resumen de pago, validado en el servidor y con límite de intentos (el código personal se revisa al confirmar, cuando ya se sabe el correo); la orden de $0 pagada sin pasarela; Admin → Cupones con usos y costo.
    - Primer uso: un 5% compartido para la compradora de la 1.26 en su próxima compra.
    - **El código:** se guarda en mayúsculas y sin espacios, así que el comprador lo escribe como quiera. Sin código, Admin → Cupones genera uno de 8 caracteres fácil de dictar (sin 0/O ni 1/I/L). Un cupón no se edita: se desactiva (y se puede volver a activar) y se crea otro, para que las órdenes que lo usaron conserven su reparto.
    - **El descuento:** el porcentaje se redondea hacia abajo, al peso. El tope del 99 % del compartido vale también para el monto fijo: nunca descuenta más del 99 % del total. Un cupón nunca deja por pagar entre $1 y el mínimo (`photospeed.min_charge`, $2.000), porque la pasarela cobra una comisión fija mayor que lo cobrado y puede rechazar montos tan pequeños: con el de la plataforma la orden queda gratis, y con el compartido se paga ese mínimo (o el total, si es menor). Admin → Cupones lo explica junto al valor. En la orden queda `orders.discount` y en cada ítem `order_items.discount` (su parte, según su precio; el residuo va a los más caros, sin pasar nunca del precio de uno).
    - **Usos:** los gastan las órdenes pagadas y las pendientes sin vencer. Una orden vencida, deshecha (retracto) o devuelta deja libre su uso. Una orden vencida que la pasarela aprueba después igual queda pagada con su cupón (el dinero ya se cobró), aunque así pase de los usos totales. Al confirmar, el cupón se revisa otra vez, bloqueado, ya con la cuenta del comprador: dos órdenes a la vez no se llevan el último uso.
    - **En el resumen de pago:** «¿Tienes un código?» queda cerrado hasta que se usa. Con sesión se revisan de una vez el correo (código personal) y los usos de la cuenta; sin ella, al confirmar. El límite de intentos es de 20 por hora por cuenta o 30 por IP sin sesión (`throttle:coupon`). Si el código deja de servir entre el resumen y la confirmación, no se cobra: vuelve al resumen con el motivo y sin el código. La orden manual no lleva cupón aunque el superadmin tenga uno aplicado.
    - **En el libro:** con el compartido, el reparto de siempre (§3.2) sobre lo que se cobró por cada ítem, con la comisión de la pasarela repartida según lo cobrado. Con el de la plataforma, el organizador y los fotógrafos cobran lo mismo que a precio completo, también con la comisión de la pasarela que se habría cobrado sin descuento; la plataforma se queda con el resto del neto cobrado, que puede ser negativo. El libro siempre cuadra con lo cobrado.
    - **La orden de $0:** al confirmarla queda pagada con un pago `coupon` aprobado por $0 (sin pasarela ni comisión) y sigue el camino de siempre: derechos, reparto y el correo de compra. Si se deshace, no hay nada que devolver: no llega a Devoluciones, y el correo y la página lo dicen.
    - **Admin → Cupones** (solo el superadmin): crear, desactivar y ver por código los usos (pagados y apartados) y el costo, que es el descuento dado en las órdenes pagadas, y el total por campaña. Ventas → la orden muestra el cupón, quién pone el descuento y la parte de cada ítem.
    - **El correo del código personal** (por ejemplo, para disculparse con quien tuvo un problema): al crear un cupón con correo aparece «Correo para el cliente», con un mensaje opcional (hasta 1.000 caracteres, texto plano). Los botones «Disculpas» y «Regalo» cargan una plantilla fija que se puede editar, y «Vacío» lo deja en blanco; si ya había texto, piden confirmar antes de reemplazarlo. «Insertar descuento» pone el marcador `{descuento}` donde está el cursor; al enviar se cambia por el valor del cupón («15 %», «$10.000»), y una vista previa muestra cómo queda. Debajo del mensaje, el correo agrega siempre el código y las instrucciones, sacadas de las reglas del cupón: el descuento sobre el total del carrito, el evento o «cualquier evento», desde cuándo y hasta cuándo, cuántas veces se puede usar, que solo sirve comprando con ese correo y que se escribe en «¿Tienes un código?»; y un botón para buscar sus fotos. Sin mensaje, llega solo eso. Con correo, «Hasta» se llena solo a los 60 días (hasta las 11:59 p. m.) y se puede cambiar o borrar. «Enviarlo por correo al crearlo» viene marcado; después, «Enviar» o «Reenviar» (20 por minuto) manda el mismo correo, por si rebotó. Llega aunque esa persona no tenga cuenta, y queda la fecha del último envío y, en el log, quién lo envió.
    - Hecho (2026-11-19).
- [x] 1.27b Cupones de descuento, fase 2: los del organizador y el compartido normal (§3.5)
    - **Quién:** el organizador, solo para un evento suyo (nunca «todos los eventos»). Las reglas del código son las de la 1.27: vigencia, usos, campaña y código personal. El correo del código personal queda solo para el superadmin: el organizador comparte su código por su cuenta.
    - **Del organizador:** lo paga él solo. La plataforma y los fotógrafos cobran como a precio completo, con la comisión de la pasarela que se habría cobrado sin descuento, y el organizador se queda con el resto del neto cobrado. **Tope por orden:** el descuento nunca pasa de lo que el organizador gana en esa orden a precio completo, así su parte nunca queda en negativo, aunque cambie su comisión después de crear el cupón. Un organizador con 0 % no crea este cupón.
    - **Compartido normal:** la plataforma cobra como a precio completo, y el resto del neto cobrado se reparte entre el organizador y los fotógrafos en proporción a lo que habrían ganado a precio completo (el residuo, a la plataforma). **Tope:** el máximo de la regla del evento, hasta el 99 %, también para el monto fijo.
    - **Mínimo de cobro:** con los dos se paga el mínimo (`photospeed.min_charge`), como el compartido especial: el organizador no regala la orden.
    - **El superadmin o admin que también organiza:** el cupón es del tipo de la pantalla donde lo crea. En Admin → Cupones es de la plataforma; en su panel de organizador es del organizador, con su tope.
    - **La regla del evento y los fotógrafos:** el organizador fija el descuento compartido máximo (vacío: sin compartido normal). El fotógrafo lo ve y lo acepta al inscribirse, y se guarda cuál aceptó y cuándo. Si el organizador lo activa o lo sube, los inscritos deben aceptarlo de nuevo, y mientras no lo acepten no pueden subir fotos; bajarlo no pide aceptar. Como las fotos que ya subieron siguen a la venta, un compartido normal nunca descuenta más que el menor máximo que hayan aceptado los fotógrafos aprobados del evento (el formulario lo muestra): subir el máximo solo tiene efecto cuando todos lo aceptan.
    - **Qué ve cada uno:** el organizador ve sus cupones, los usos y lo que le costaron. En sus ventas, el fotógrafo ve el cupón de cada venta y cuánto le costó.
    - **Cómo quedó:**
        - **Dónde:** la pestaña «Cupones» del evento, desde que se publica: crear, desactivar o activar, y ver por código los usos (pagados y apartados), el descuento dado y lo que le costó. El porcentaje del suyo llega hasta su comisión; el del compartido, hasta el menor máximo aceptado. El monto fijo no tiene ese límite al crearlo, pero en cada orden rige el tope. Admin → Cupones también los lista, y el superadmin los puede desactivar.
        - **En el resumen de pago:** el descuento que se muestra y se cobra es el que queda con el tope de esa orden. Si el tope lo deja en $0 (por ejemplo, el organizador bajó su comisión a 0 %), el código no se aplica y el resumen lo dice.
        - **En el libro:** cada ítem guarda lo que pusieron el organizador y los fotógrafos (`order_items.organizer_cost` y `photographers_cost`), frente a lo que habrían ganado a precio completo. Con el compartido especial de la 1.27 también. En un paquete, a cada fotógrafo le toca de eso según lo que recibió.
        - **La regla:** «Descuento compartido máximo», en las reglas del evento, hasta el 99 % sin pasar de lo que queda después de la comisión de la plataforma. Al activarlo o subirlo, los inscritos (aprobados o pendientes) que aceptaron menos reciben un correo; la inscripción del organizador en su propio evento queda aceptada sola. Sin aceptarlo, el subidor lo dice y no entrega URLs; una foto que ya estaba subiendo se confirma igual. «Aceptar» está en la página del evento del fotógrafo.
        - **Cuenta para el tope** el menor máximo aceptado entre los inscritos con fotos en el evento, cualquiera que sea su estado: las fotos de un retirado siguen a la venta.
    - Hecho (2026-11-19).
- [x] 1.28 Evento patrocinado: el organizador paga por adelantado y los competidores se llevan sus fotos gratis (§3.6)
    - El modo del evento, que activa el superadmin; el paquete prepagado de fotos, que el superadmin registra, y cada paquete nuevo agranda el cupo.
    - El cupo del evento: la subida se cierra para todos al llegar al total prepagado (al pedir las URLs y al confirmar cada foto, con la inscripción bloqueada, como el cupo por fotógrafo).
    - «Descargar gratis» en la página del evento: orden de $0 sin pasarela, con correo y términos, sin partes en el libro.
    - El panel del fotógrafo con descargas en vez de ventas, y Admin → el evento con los paquetes pagados y las fotos usadas.
    - **Cómo quedó:**
        - **Admin → Patrocinados** (solo el superadmin): busca un evento por nombre para activarle el modo, y en cada evento patrocinado registra paquetes (fotos, monto, método y referencia) y ve el cupo usado, las órdenes y las descargas. Quitar o activar el modo de un evento publicado pide confirmar y avisa a los inscritos. Queda en el log quién lo hizo.
        - **El cupo:** las fotos de los paquetes menos las confirmadas de todos los fotógrafos (`photos_count`), así que una duplicada descartada libera su lugar. Al pedir las URLs, el lote no pasa de lo que queda del cupo del evento ni del máximo del fotógrafo. Al confirmar cada foto se bloquea el evento antes de la inscripción, para que dos fotógrafos no se pasen a la vez. Sin paquete, la subida dice «El organizador todavía no ha pagado las fotos de este evento»; lleno, «El evento llegó al total de fotos que pagó el organizador».
        - **La descarga gratis:** el paquete del dorsal o de la persona cuesta $0 y no hay preventa; una foto suelta sale del carrito. Al confirmar, la orden queda pagada con un pago `sponsored` de $0 y sigue el camino de siempre: derechos de descarga, correo y «Mis compras». No entra nada al libro; al cerrar la subida el paquete queda completo sin repartir. El cupón y la orden manual se rechazan.
        - **El cambio de modo ya publicado:** `events.sponsored` cambia solo si no hay fotos y antes de la hora de inicio. Cada inscripción guarda el modo que aceptó (`accepted_sponsored`); si no coincide con el del evento, el subidor lo dice y la página del evento tiene «Aceptar condiciones nuevas». Las inscripciones de antes cuentan como modo normal.
        - **Paneles:** el fotógrafo ve las descargas de sus fotos en la página del evento; el organizador, en «Ventas», las fotos pagadas y usadas, las descargas y sus paquetes, sin la pestaña «Cupones»; Finanzas suma lo pagado por los paquetes.
        - **La orden gratis:** dice «Lista» en vez de «Pagada» (también la de un cupón gratis), y la descarga del evento patrocinado no se puede deshacer: nadie pagó.
        - **Demo:** la Clásica Ciclística del Llano (borrador) es patrocinada, con un paquete de 2.000 fotos.
    - Hecho (2026-11-20).
- [x] 1.28b El organizador compra los paquetes de su evento patrocinado: en línea o con comprobante de transferencia (§3.6)
    - Los precios en Comisiones: precio base por foto, paquetes predefinidos con descuento, «Arma tu cupo» con su mínimo de fotos, el mínimo que se queda la plataforma por foto y «Aceptar transferencias».
    - En el evento del organizador: elegir el paquete, ver el precio y pagarlo en línea o subir el comprobante. El primer paquete aprobado activa el modo en borrador.
    - El pago en línea de un paquete con la misma pasarela; el comprobante, privado, con su revisión en Admin → Patrocinados y los correos de aprobado o rechazado.
    - Publicar exige un paquete aprobado, y no se publica con uno en revisión.
    - Finanzas: los paquetes pagados con el organizador y su NIT.
    - **Cómo quedó:**
        - **Datos:** `platform_settings.sponsored_*` (precio base, mínimo por foto, mínimo de «Arma tu cupo», paquetes predefinidos en JSON, «Aceptar transferencias» y a qué cuenta). `sponsor_packages` suma su estado (esperando pago, en revisión, aprobado, rechazado o vencido), su origen (superadmin, en línea o transferencia), el descuento, el comprobante y su revisión; solo los aprobados cuentan para el cupo. Un pago (`payments`) es de una orden o de un paquete (`sponsor_package_id`, con un CHECK de uno de los dos).
        - **El precio** lo calcula el servidor (`PriceSponsorPackage`), redondeado hacia arriba a la centena, y se confirma con una firma, como el checkout: si cambia antes de pagar, se le muestra otra vez.
        - **En línea:** el paquete queda esperando pago y se abre la pasarela; al volver, la pestaña «Patrocinio» pregunta por el pago. Aprobado, el paquete se suma al cupo, el evento en borrador queda patrocinado y el organizador recibe un correo. Un monto distinto, un segundo pago o un evento que ya se publicó como normal quedan para devolver a mano en Devoluciones. Un paquete sin pagar vence como una orden y, al publicar, los que quedaron sin pagar vencen; si después llega el pago, igual cuenta.
        - **Por transferencia:** el comprobante (imagen o PDF, hasta 10 MB) se sube directo al disco privado con URL prefirmada, a la carpeta del evento. Al superadmin le llega un correo; en Admin → Patrocinados lo ve con un enlace temporal y lo aprueba o lo rechaza con un motivo.
        - **Publicar:** el evento patrocinado necesita un paquete aprobado, y ninguno en revisión ni con el pago en proceso.
        - **El superadmin** registra paquetes como antes, ahora también «Acordado con el organizador», con monto 0 si fue sin pago.
        - **Pantallas:** la pestaña «Patrocinio» del evento (en borrador, y en lugar de «Cupones» en el evento patrocinado publicado), los pendientes de publicar con su enlace, «Comprobantes por revisar» en Admin → Patrocinados, «Paquetes del evento patrocinado» en Comisiones, «Paquetes pagados, para facturar» en Finanzas y el caso del paquete en Devoluciones.
        - Hecho (2026-11-20).
- [x] 1.29 Compras desde el navegador de Facebook o Instagram
    - Pasó en producción (orden 34, 2026-11-19): una compradora sin cuenta compró dentro del navegador de Facebook (Android) y pagó con Nequi. Tocó «Descargar» en la orden pagada y la descarga quedó registrada, pero ese navegador no guarda archivos. La orden solo la recordaba ese navegador (1.26), y nunca entró con el enlace del correo.
    - Detectar los navegadores de Facebook, Instagram, Messenger y TikTok. Avisar en la página del evento (una franja que se cierra) y en el pago (sin bloquear: «Seguir aquí»), con «Abrir en Chrome» en Android y la instrucción «⋯ → Abrir en el navegador» en iPhone.
    - En la orden pagada, en vez de «Descargar», «Abrir en Chrome para descargar»: un enlace firmado de pocos minutos a la misma orden, que la deja recordada en ese navegador (la cookie de 1.26), sin iniciar sesión.
    - En el log de Laravel: cuándo se abre y se usa el enlace del correo, con su estado, y cada descarga. Sin IP, correo ni firma. El log de accesos de nginx sigue apagado: guardaría las URLs firmadas.
    - Hecho (2026-11-19):
        - El servidor reconoce el navegador por el User-Agent (`InAppBrowser`) y lo comparte con todas las páginas (`inAppBrowser`).
        - La franja sale en las páginas públicas, menos en el pago y la orden, que traen su propio aviso. En el pago, «Abrir en Chrome» lleva al evento: el carrito vive en el navegador, así que allá se arma otra vez.
        - En la orden pagada, dentro de la app, las fotos se ven en grande pero no se descargan: bajarlas ahí no las guarda y cerraría el retracto. El enlace firmado (`orders.handoff`) vence en `order_handoff_minutes` (15) y solo se genera dentro de la app.
        - En iPhone no hay forma de abrir Safari desde la página: se explica el menú ⋯ de la app y se copia el enlace.
        - Quedan en el log: «Login link opened», «Login link used», «Purchased photo downloaded» y «Order opened in another browser», con la app si vino de una.
- [x] 1.30 Entregar las fotos desde la orden y verlas en grande
    - Para clientes que piden sus fotos por WhatsApp: antes había que generar a mano una URL temporal desde la consola.
    - **Admin** (Ventas → la orden pagada): «Entregar las fotos», con las que el comprador puede descargar hoy de la orden (las de su página, no las que cubría el paquete al confirmarla), cada una con su descarga del original.
    - **Organizador** (su evento → Ventas → «Entregar las fotos de una orden»): abre una orden pagada de su evento con su número y el correo del comprador, el que usó al comprar o el que tiene hoy la cuenta, con hasta 10 intentos por minuto. Los números van seguidos: sin el correo podría recorrerlos y ver qué compró cada persona. La orden queda abierta solo en su sesión (hasta 20). Ve las fotos y la fecha de pago, nada del comprador ni de lo que pagó, ni una lista de órdenes.
    - **Cuenta como entregada:** la descarga del admin o del organizador es la misma del comprador (`photo_downloads`), así que la orden ya no se puede deshacer (§9). Queda en el log quién la bajó (cuenta y rol), la orden y la foto; también cada orden que abre el organizador.
    - **Ver en grande** (la orden pagada, Mis compras, la orden del admin, la del organizador y las fotos vendidas del fotógrafo, solo las suyas): al tocar una foto se abre el visor del evento con la vista previa con marca de agua, y en la orden, con el botón de descarga debajo. Verla no cuenta como descarga, para nadie.
    - Hecho (2026-11-19).
- [x] 1.31 Página de enlaces y QR de los pendones (§8, «Detalles de la página de enlaces»)
    - Un solo QR impreso en todos los pendones (`/qr`, ya diseñado así) que lleva a una página de enlaces propia, como Linktree, en vez de un QR por evento.
    - `/qr`, `/enlaces` y las rutas de clic; `link_page_links`, `link_page_hits` y las dos columnas nuevas de `platform_settings` (cuántos eventos y el texto corto).
    - Admin → Enlaces (solo el superadmin): la página, los enlaces con su ícono y las estadísticas por día o rango.
    - La fila de la página en `/styleguide` y enlaces de ejemplo en `DemoSeeder`.
    - Hecho (2026-11-24):
        - La página va siempre en modo oscuro, como las demás páginas públicas (docs/BRAND.md §4.4), sin el layout público (`app.tsx`).
        - Los íconos de Instagram, Facebook y YouTube son los de lucide; TikTok y WhatsApp, dibujos propios en el mismo trazo (`link-row.tsx`).
        - La cookie que evita contar dos veces es `link_page_seen`, de 30 minutos y sin identificador. Las rutas públicas tienen un límite de 120 por minuto por IP.
        - En Admin → Enlaces, «Por día» es una tabla con una barra de los escaneos; los clics de un enlace o evento borrado salen como «Borrado», con su nombre.
- [ ] 1.31b Imagen opcional en los enlaces de la página de enlaces
    - Reemplaza al ícono. Se sube directo a Spaces con URL prefirmada y un job la recorta en cuadrado y la pasa a WebP, como Admin → Inicio (1.24).
- [x] 1.32 Hora de cierre de la subida y del fin de ventas (§3.1)
    - Las dos son opcionales: sin hora, el día entero, como antes. Sin migración: las columnas ya eran `timestamp`.
    - Hecho (2026-11-25):
        - Campos `upload_deadline_time` y `sales_end_time` (HH:MM) junto a su día; `App\Support\Deadline` arma el cierre y lo muestra.
        - En el frontend, `formatDeadline` agrega la hora solo si el cierre no es a las 23:59:59; los demás cierres (inscripciones, retracto) cubren siempre el día entero.
- [x] 1.33 Apertura de ventas: inmediata, programada o manual (§3.1, «Apertura de ventas», y §3.3)
    - `sales_opening` (`immediate`, `scheduled`, `manual`) y `sales_start_at`. Manual: botón «Abrir ventas» con confirmación, para el organizador y el admin; programada: también se puede abrir antes. Abrir es irreversible y no cierra la subida.
    - Antes de abrir, sin preventa: solo el aviso «Estamos preparando tus fotos», sin búsqueda. Con preventa: abre con la primera foto, se ven las fotos y solo se vende el paquete en preventa; termina al abrir las ventas, aunque sea después del cierre de la subida (en estos modos no hay `presale_ends_at`).
    - Aplica a todos: órdenes manuales del admin y eventos patrocinados. Correo al organizador si la subida cierra con las ventas manuales sin abrir.
    - Hecho (2026-11-25):
        - Migración nueva en `event_rules`: `sales_opening` (por defecto `immediate`), `sales_start_at` y `sales_opening_reminded_at`.
        - En `Event`: `salesOpen()`, `salesOpensAt()`, `showsPhotos()` y `salesOpeningLocked()`; `presaleEndsAt()` e `isPresaleOpen()` siguen al modo. `OpenEventSales` abre las ventas y la Policy `openSales` decide quién.
        - La «franja en su panel» quedó como la tarjeta «Apertura de ventas» arriba de Reglas (la misma en Admin → Ventas → el evento), con el estado y el botón. La página pública recibe `presaleOpen`, aparte de `presaleEndsAt`, porque la preventa manual sin abrir no tiene hora.
        - Sin el campo `sales_opening` en el formulario se conserva lo guardado.
- [x] 1.34 Dorsales con ceros a la izquierda (§3.1 y §5): el «6» de la pantaloneta no es el dorsal 006
    - Primera parte del plan para que no lleguen fotos ajenas a quien compra por dorsal. En la «3ra Carrera de la Mujer», la mitad de las 42 fotos del dorsal 6 eran de otras personas, leídas por el OCR con 83 % a 98 % de confianza (el «6» del «2026», el «9» de una pantaloneta para el 009).
    - Hecho (2026-11-30):
        - Migración nueva: `event_rules.bib_digits` y `bib_detections.detected_text`.
        - Las cifras salen de cómo se escribe el primer dorsal en las reglas («0001»). Sin el primero, el rango empieza en 0. Los campos del rango son de texto numérico, para no perder los ceros.
        - `BibReader` descarta las lecturas cortas y guarda el texto leído; `BibOcr` es la llamada a DetectText que comparten `DetectBibsJob` y `RereadBibsJob`.
        - `FaceBibPlanner` trata la lectura corta sin revisar como fuera del rango, salvo que la cara de su persona le dé ese dorsal. Cambiar las cifras pide otra vuelta.
        - `bibs:reread {slug}` para las lecturas de antes.
        - Los dorsales se muestran con sus ceros en todas las páginas (`bibDigits` en las props del evento). En la revisión, la lectura descartada por corta dice «Menos cifras que los dorsales».
- [x] 1.35 Asignar a mano el dorsal de una persona (§5.1, «Dorsal asignado a mano»)
    - Segunda parte del plan de dorsales mal asignados. En la revisión, el organizador o el admin le asignan su dorsal a la cara de una persona, y la identificación por cara lo toma como evidencia absoluta. El apartado «Asignados a mano» permite deshacerlo.
    - Hecho (2026-11-30):
        - Migración nueva en `face_people`: `assigned_bib_number`, `bib_assigned_by` y `bib_assigned_at`.
        - `AssignPersonBib` y `UnassignPersonBib`, con `Bibs\PersonBibController`, en las rutas del organizador y del admin.
        - `FaceBibPlanner` recibe los dorsales asignados: la persona asignada no pasa por `identify()`, y las lecturas de su dorsal en caras de otras personas cuentan como fuera del rango.
        - `GetBibReview` manda las caras de cada foto (`faces`) y el apartado `assigned`.
- [x] 1.36 La cara manda, el dorsal solo busca (§3.3, §4.3 y §7)
    - Tercera parte del plan de dorsales mal asignados. Reemplaza la idea anterior de que el comprador sugiriera su cara al admin: con más de 2000 sugerencias por cara, revisarlas a mano no alcanzaba. Ahora el comprador resuelve la duda con su propia cara y nadie tiene que revisar nada para que la venta salga bien.
    - Hecho (2026-11-30):
        - `GetBibFaces`: las personas con el dorsal leído sobre su cara (no las que lo recibieron por la cara), o las asignadas a mano. Al navegador va el id de la cara y su recorte de la vista previa con marca de agua, nunca el id de la persona.
        - Resultados por dorsal: «¿Cuál eres tú?» (con una sola cara, «¿Eres tú?»), la cara elegida en la sesión (`BibFaceChoice`, `POST/DELETE /eventos/{slug}/resultados/cara`) y «Tus fotos» con «Más fotos donde podrías salir». Quien no se ve se busca con un selfie.
        - El paquete de una persona cubre sus fotos y las de su dorsal leído sin cara (`PackagePhotos`). El selfie da el mismo paquete: ya no se convierte en el paquete del dorsal. Con caras, el paquete solo del dorsal no se vende.
        - Migración nueva: un paquete puede tener a la vez dorsal y persona (`order_items_owner_check`, `entitlements_owner_check`). La elección del comprador queda en su ítem de la orden; todavía no hay pantalla para el admin.
        - En la revisión, «Sugeridos por cara» es un apartado aparte (`face-suggested`), fuera de «Con sugerencia».
        - Los paquetes ya vendidos conservan lo que vieron al pagar (§3.3). Los de una persona sin dorsal siguen sumando fotos de su cara y, si la cara le da dorsal, las de ese dorsal sin cara.
- [x] 1.37 Separar caras de una persona (§5.1, «Separar caras»)
    - Cuarta y última parte del plan de dorsales mal asignados. El organizador o el admin ven todas las caras de una persona y separan las que no son como una persona nueva, que se puede volver a unir.
    - Hecho (2026-12-01):
        - Migración nueva en `face_people`: `split_from_id`, `split_by` y `split_at`.
        - `SplitPersonFaces` y `JoinSplitPerson`, con `Bibs\PersonSplitController`. `GetBibPeople` y `GetPersonFaces`, con `Bibs\PersonFacesController`. Rutas `events.bibs.people.index`, `.show`, `.split.store` y `.split.destroy` del organizador y del admin.
        - Páginas «Personas del dorsal» y «Caras de la persona» (`components/person-faces.tsx`), y en la revisión, «Buscar persona por dorsal» y «Ver sus caras».
        - «¿Eres tú?» (1.36) muestra la cara de la persona con el dorsal leído encima, no su cara más grande (`GetBibFaces::bestFaces`).
        - Después (2026-12-01): «Caras de la persona» también asigna y quita el dorsal a mano, y en «Personas del dorsal» la asignada va primero.
        - En «Asignar dorsal a una persona», el campo ya no trae el primer dorsal confirmado de la foto, sino el de la persona (en la DSC06776 del evento 5 sugería el 010 de un corredor del fondo).
        - «Personas del dorsal» ordena antes de cortar en 24 (la real del 026 era la 25.ª por id y no salía) y lista las mismas personas que «¿Cuál eres tú?». Ninguna de las dos cuenta a quien tiene otro dorsal asignado a mano (`GetBibFaces::readers`).
        - «Unir» varias personas en una (`MergePeople`, ruta `events.bibs.people.merge`), y la selección de caras se mantiene entre páginas.
        - «Ampliar» en cada cara de «Caras de la persona» (la foto entera con lupa, `BibPhotoZoom`).
- [x] 1.38 Subir fotos a nombre de un fotógrafo, solo el superadmin (§4.2, «Subida a nombre de un fotógrafo»)
    - Hecho (2026-12-01):
        - Migración nueva: `photos.uploaded_by`.
        - `CreatePhotoUploads` y `ConfirmPhotoUpload` reciben quién sube (`$uploadedBy`): sin la ventana de subida, con el mismo cupo. `GetAdminPhotoUploader`, `Admin\PhotoUploadController` y `EventPolicy::uploadPhotosFor`. Rutas `admin.events.photos.create`, `.upload-urls` y `.store` (estas dos con el fotógrafo en la ruta).
        - Página `admin/events/upload` con el subidor del fotógrafo (`usePhotoUploadQueue`), y el botón en Ventas → el evento.
- [x] 1.39 Costo de transferencia en las liquidaciones (§3.4, «Costo de transferencia»)
    - Hecho (2026-12-01):
        - Migración nueva: `platform_settings.transfer_fee_bps` (200) y `transfer_fee_cap` ($8.000), y `payouts.transfer_fee`.
        - `PlatformSetting::transferFee()`, `Payout::transferAmount()`; `PreparePayout` fija el costo en el borrador.
        - Comisiones: los dos campos en «Liquidaciones». Finanzas: el borrador muestra lo que hay que transferir, y el libro, lo retenido.
        - El correo `PayoutPaid` dice lo transferido y lo descontado. Los términos de fotógrafos y organizadores, con su versión nueva.
- [x] 1.40 Mínimo de fotos para el paquete (§3.1 y §3.3, «Mínimo de fotos del paquete»)
    - Hecho (2026-12-02):
        - Migración nueva: `event_rules.package_min_photos` (4 por defecto, también para los eventos que ya existían).
        - `Event::packageMinPhotosAt()`: el de las reglas, o 1 en la preventa y en el patrocinado.
        - `PriceCart` y `CreateOrder` no venden un paquete por debajo del mínimo; `SearchPhotosByBib`, `GetSelfieResults` y `GetPublicEvent` (`packageMinPhotos`) no lo ofrecen.
        - Reglas: el campo «Paquete desde» en «Precios». Resultados y selfie: `PackageMinimumNote` en lugar de la oferta (en `/styleguide`).
- [x] 1.41 Cancelar un evento publicado, solo el superadmin (§4.1, «Cancelar un evento publicado»)
    - Hecho (2026-12-05):
        - Migración nueva: `events.cancelled_at`, `cancelled_by` y `cancellation_reason`, con un CHECK que los amarra al estado `cancelled`.
        - `EventStatus::Cancelled`, `Event::isCancelled()`; `CancelEvent` borra o cancela según `CancelEvent::deletable()`. El aviso `EventCancelled` lleva el nombre y la fecha, no el evento, porque puede que ya no exista.
        - `EventPolicy`: `cancel` y `cancelAny` (superadmin); `view`, `enroll` e `identifyBibs` dan 404 con el cancelado; `update` (y lo que depende de él) y `openSales` lo niegan; `viewSales` no. `Order::canBePaid()` niega la orden de un evento cancelado.
        - Página `admin/events/index` con búsqueda y el diálogo. La insignia «Cancelado» en `EventStatusBadge` (en `/styleguide`); `EventTabs` muestra solo Ventas.
- [x] 1.42 Cortes de liquidación: el 15 y el último día del mes, y «Liquidar ahora» de un evento o de todos (§3.4, «Cortes»)
    - Hecho (2026-12-06):
        - Arreglo: «Liquidar ahora» de un evento liquidaba todo lo disponible del fotógrafo, también lo de otros eventos. Ahora el corte de un evento solo toma las partes de ese evento.
        - Migración nueva: `settlement_runs` y `payout_lines`; `payouts.settlement_run_id` y `created_by` opcional; sin el índice de un borrador por persona; `available_at` recalculado (cierre de la subida o pago) en lo que no está liquidado.
        - `RunSettlement` (automático, general y de un evento); `payouts:settle` el 15 y el último día del mes a las 8:00, una vez por día y en un solo servidor; `SettlementSchedule` y `LedgerAvailability`. Se quitaron `PreparePayout`, `ReleaseEventBalances` y los días de retención de Comisiones.
        - `PayoutPolicy::settle` (superadmin): «Liquidar ahora» en Finanzas y en Ventas → el evento. El próximo corte en Finanzas y en el libro de cada persona, con sus liquidaciones por transferir y el corte de cada una.
        - El retracto de una orden ya liquidada se hace y la plataforma lo asume (`WithdrawOrder`).
        - Términos de fotógrafos y organizadores: el 15 y el último día, y el pago dentro de los 5 días hábiles. Versión `2026-12-05`, sin aviso (se acordó por fuera).
- [x] 1.43 Pantallas de los cortes (§3.4, «Cortes»)
    - Vista previa por persona antes de «Liquidar ahora»: quién se liquida, quién espera y por qué.
    - Historial de cortes, con el resumen de cada uno por persona y por evento.
    - El próximo corte en los paneles del fotógrafo y del organizador, y lo que ya está en liquidación.
    - Hecho (2026-12-06):
        - `PreviewSettlement` comparte con `RunSettlement` la agrupación por persona (`RunSettlement::people` y `waits`). Va como prop opcional de Inertia (`settlementPreview`), solo para el superadmin, y se pide al abrir el diálogo (`SettleDialog`, con `SettlementPreviewList` en `/styleguide`).
        - Historial: `admin/finances/settlements` y `admin/finances/settlements/{run}` (`GetSettlementRuns`, `GetSettlementRun`). Las liquidaciones del libro de cada persona enlazan a su corte.
        - El próximo corte en el panel del fotógrafo y en «Tu comisión» del organizador, que ya no habla de días de retención. Sin migraciones.
        - «En liquidación» en esos dos paneles: `PhotoSales::balances` separa `settling` (partes en una liquidación sin pagar) de `available`, y `PhotoSales::settlingBy` da la fecha de llegada (5 días hábiles después del corte más reciente, con `BusinessDays`).
        - Probado en el navegador: el diálogo de «Liquidar ahora» ahora se cierra al terminar el corte.
- [x] 1.44 Correo de cada corte con el PDF del resumen, como Fotop (§3.4, «Cortes»)
    - A cada fotógrafo y organizador liquidado, en el corte automático y en «Liquidar ahora»: sus eventos y el monto de cada uno, en un PDF (barryvdh/laravel-dompdf).
    - La fecha de pago: dentro de los 5 días hábiles siguientes al corte (`BusinessDays`).
    - Un aviso corto si se cancela una liquidación. El correo de la transferencia (`PayoutPaid`) sigue igual.
    - Hecho (2026-12-06):
        - `PayoutSettled` (en la cola, tras guardar el corte) con el PDF adjunto, `liquidacion-AAAA-MM-DD.pdf`. Lo envía `RunSettlement` a cada liquidación del corte.
        - `App\Support\SettlementStatement` arma el PDF con la vista `resources/views/pdf/settlement-statement.blade.php` (DejaVu Sans, solo los caracteres usados: unos 26 KB). No se guarda en Spaces, como se pensaba: sale de `payout_lines` y siempre es igual. Sin migraciones.
        - `PayoutCancelled` desde `CancelPayout`, solo para las liquidaciones de un corte (las de antes de la 1.42 no tuvieron correo). Lleva los datos sueltos porque la liquidación se borra.
        - El admin abre el PDF desde el detalle del corte (`admin.payouts.statement`, cualquier admin). El fotógrafo y el organizador lo tienen solo en el correo (decisión del usuario).
- [x] 1.45 Pasar una compra a la cuenta que ya existe (§4.3, «El correo de compra»)
    - Pasó en producción (orden 192, 2026-12-15): el comprador tenía cuenta con su correo, pero al pagar lo escribió mal (`.col` por `.com`). El checkout creó una cuenta nueva con ese correo (`ResolveBuyer`), y «Corregir correo» (1.26) no servía porque el correo correcto ya era de otra cuenta. Se resolvió a mano con tinker.
    - Hecho (2026-12-15):
        - En «Corregir correo», si el correo ya es de otra cuenta habilitada, el diálogo dice de quién es y ofrece «Pasar la compra a esa cuenta» (`ChangeBuyerEmailRequest` devuelve `existingAccount` con su nombre), con el aviso de confirmar antes con el comprador el valor y la fecha del pago.
        - `MoveOrderToAccount`: pasa `orders.buyer_id` y `entitlements.buyer_id` de esa orden, solo si sigue siendo de la misma cuenta; deja en el log quién la pasó, de cuál cuenta a cuál, y le envía el correo de compra a la cuenta nueva. `POST admin/orders/{order}/move-to-account` (`MoveOrderToAccountRequest`).
        - `OrderPolicy::moveToAccount`: las condiciones de `changeBuyerEmail` (superadmin, orden pagada, la cuenta de la compra nunca verificó su correo). No a una cuenta deshabilitada.
        - Solo esa orden: las otras de la cuenta mal escrita se pasan una por una (decisión del usuario). La cuenta mal escrita queda como estaba, y la orden conserva el correo con que se compró (`buyer_email`). Los ZIP ya armados (`photo_archives`) no se pasan: la cuenta nueva arma el suyo. Los usos de cupones por comprador cuentan desde entonces en la cuenta nueva. Sin migraciones.
- [x] 1.46 Ver en la orden del admin qué descargó el comprador y cuándo (§ Detalles de Ventas, 1.18b)
    - Pasó en producción (2026-12-15): un comprador dijo que no pudo descargar, y no había cómo ver si lo intentó ni desde dónde. `photo_downloads` solo guarda la primera descarga de cada foto, para el retracto, y nginx no guarda los accesos del sitio.
    - Hecho (2026-12-16):
        - `photo_download_events`: una fila por cada descarga de una foto, en cada orden pagada que la cubre, con `source` (`DownloadSource`: suelta, en el ZIP, o `staff` si la bajó el admin o el organizador para entregarla) y el dispositivo en categorías (`DownloadDevice`: celular, tablet o computador; sistema; navegador; y la app, si es el navegador de Facebook, Instagram, Messenger o TikTok). Sin IP ni el User-Agent. La guardan `DownloadPhoto` y `DownloadPhotoArchive`; `photo_downloads` sigue igual.
        - En la orden del admin, junto a «Pagada», «Última descarga»: fecha y hora, si fue en el ZIP, el dispositivo y cuántas fotos de las que puede bajar ya bajó. Desde el navegador de una app avisa que el archivo pudo no guardarse. Si nunca descargó, «Sin descargas».
        - Bajo cada foto de «Entregar las fotos»: «Descargada» con la última vez y cuántas veces, «La entregó el equipo» o «Sin descargar». Lo que bajan el admin o el organizador no cuenta como del comprador.
        - Las descargas de antes de esta tarea solo tienen la primera, sin dispositivo: la orden lo dice.
        - Las métricas (paquete completo o foto por foto, ZIP o una por una, tipo de foto) quedan para otra tarea; esta tabla ya guarda lo que necesitan.
- Fuera de estas tareas, para después: «Avísame cuando estén mis fotos», solo por correo (con consentimiento y baja).

### Fase 2

- [ ] ~~2.1 pgvector y `IndexFacesJob`~~ (pasó a la Fase 1 como 1.11b, con colecciones de Rekognition en vez de pgvector)
- [ ] ~~2.2 Consentimiento biométrico y búsqueda por selfie~~ (pasó a la Fase 1 como 1.12b)
- [ ] ~~2.3 Propagación rostro ↔ dorsal~~ (pasó a la Fase 1 como 1.11c)
- [ ] ~~2.4 Expiración y borrado de datos faciales~~ (pasó a la Fase 1 como 1.11d)
- [ ] 2.5 Upgrade de fotos sueltas a paquete
- [ ] ~~2.6 Precio de preventa del paquete~~ (pasó a la Fase 1 como 1.6b)
- [ ] ~~2.7 Cupones de descuento~~ (pasó a la Fase 1 como 1.27 y 1.27b)
- [ ] 2.8 Entrega por WhatsApp
- [ ] 2.9 Fotos patrocinadas (gratis para el atleta, las paga una marca)
    - También el evento que paga el organizador (§12, decisión 20). Pasó en una carrera real: el organizador les pagó a los fotógrafos, les pidió subir las fotos a Fotop y pagó solo la comisión de la plataforma, así que los corredores descargaron sus fotos gratis. Falta definir:
        - Si el organizador paga la comisión por cada foto o paquete que se descarga, o un monto por el evento (por ejemplo, por foto subida).
        - Si a los fotógrafos les paga el organizador por fuera o la plataforma con lo que pone el organizador.
        - Cuándo y cómo paga el organizador (por adelantado o al cierre) y qué pasa si no paga.
        - Si el corredor necesita cuenta para descargar y si hay límite de descargas.
- [ ] 2.10 Superadmin: control total de la plataforma con registro de cambios
    - Va después del gestor de contenidos del inicio (ver §12, decisión 11).
    - Rol `superadmin`, por encima de `admin`: ve y modifica todo lo que el sistema contiene, incluido lo que ningún otro rol puede hacer.
    - Usuarios: editar, desactivar, banear y eliminar.
    - Eventos: aprobar, editar (también lo que el organizador ya no puede, como el slug o un evento publicado) y eliminar.
    - Registro de cambios (auditoría): cada acción del superadmin guarda quién la hizo, cuándo, sobre qué, los valores antes y después y el motivo, para que no sea arbitraria. El registro no se puede editar ni borrar desde la app.
    - Las métricas de las colas (Horizon) pasan a su panel. Hoy `/horizon` lo ve el rol `admin` (`HorizonServiceProvider`).
    - Antes de implementarla se resuelve la §12, decisión 10.
- [x] 2.11 Descargar todas las fotos de un evento en un ZIP desde «Mis compras» (1.16), armado en la cola
    - Hecho: «Descargar todas» en `/mis-compras/{slug}`, el ZIP en la cola `zips` con su correo, la descarga que cuenta para el retracto y el borrado a las 24 horas (§4.3, «Descargar todas»).
- [ ] 2.12 Borrar las fotos de los eventos de hace más de 2 años (§12, decisión 6). Se hace antes de que el primer evento los cumpla, y antes se avisa a quienes las compraron.

### Fase 3

- [ ] PWA instalable
- [ ] Video
- [ ] Importar lista de inscritos (dorsal ↔ nombre) desde CSV del organizador
- [ ] Liquidaciones automáticas (los cortes automáticos llegaron en la 1.42; la transferencia sigue siendo a mano)
- [ ] Analítica para organizadores

## 12. Decisiones pendientes

1. ~~Porcentaje de la plataforma y tope de comisión del organizador.~~ **Resuelta:** valores iniciales de 15% para la plataforma y 8% de tope para el organizador, editables por el admin (§3.1). El fotógrafo recibe al menos el 77% del neto.
2. ~~Si la comisión de la pasarela se descuenta antes del reparto o la absorbe la plataforma.~~ **Resuelta (§3.2):** se descuenta antes del reparto, como dicen los términos para fotógrafos y organizadores. Si la absorbiera la plataforma, una foto de $10.000 al 15% le dejaría unos $350 después de la pasarela, sin cubrir Rekognition ni el almacenamiento. Wompi no la informa, así que se calcula con la tarifa del contrato: 2,65% + $700 + IVA por transacción.
3. ~~Pasarela del MVP y cómo llega el dinero a los fotógrafos.~~ **Resuelta (§3.4 y §9):** Wompi, y todo se cobra en la cuenta de la plataforma; el admin les paga a fotógrafos y organizadores con lo que dice el libro contable. Se liquida el 15 y el último día de cada mes (1.42). Falta validar con el contador el dinero de terceros (decisión 4).
4. Figura legal y tributaria del dinero de terceros (mandato / ingresos para terceros). **Modelo elegido (octubre de 2026):** la plataforma actúa como intermediaria, como Fotop. El fotógrafo vende sus fotos por medio de ella, la plataforma cobra en su nombre y retiene su comisión y la del organizador, y cada uno responde por sus impuestos (§6, «Páginas legales»). Falta que el contador lo valide antes de vender, con la facturación electrónica.
5. ~~Días de retención antes de que el saldo quede disponible.~~ **Resuelta (1.42):** no hay días de retención. Se liquida por cortes, el 15 y el último día de cada mes, con lo de los eventos cuya subida cerró, y se paga dentro de los 5 días hábiles siguientes. Si después alguien pide una devolución, la plataforma decide si la hace y la asume.
6. ~~Cuánto tiempo se guardan los originales después del evento.~~ **Resuelta:** 2 años desde la fecha del evento, como Fotop. Después se pueden borrar (tarea 2.12). Los términos le piden al comprador descargar y guardar su copia.
7. ~~¿Compra como invitado o cuenta obligatoria?~~ **Resuelta:** no hay compra anónima. Cada compra crea o vincula una cuenta por correo; el comprador entra con enlace mágico y puede definir contraseña después.
8. Nombre y dominio de la plataforma.
9. Cuándo pasa un evento a `closed` (¿al llegar `sales_end_at`? ¿lo cierra el organizador o el admin?) y qué deja de permitir.
10. Superadmin (tarea 2.10):
    - ¿Cómo se asigna el rol? (¿por comando, como `app:make-admin`?) ¿El rol `admin` sigue como está?
    - Desactivar y banear: ¿qué pierde el usuario en cada caso? ¿El baneo impide registrarse de nuevo con el mismo correo o documento?
    - Eliminar un usuario o un evento con ventas: ¿borrado real o anonimizado? Las órdenes, los derechos de descarga y el libro contable tienen que conservarse.
    - «Aprobar eventos»: ¿los eventos pasan a necesitar aprobación antes de publicarse, o es solo una acción disponible para el superadmin?
11. ~~Gestor de contenidos del inicio.~~ **Resuelto (noviembre de 2026, tarea 1.24):** las fotos del hero, «Así de rápido» e «Instantes» se manejan en Admin → Inicio, con su recorte. Los textos del inicio siguen en el código. El JSON provisional (`PHOTOSPEED_HOME_CONTENT`) queda como respaldo de un bloque sin fotos en el gestor. La tarea 2.10 va después.
12. ~~Reparto de un paquete comprado en preventa.~~ **Resuelta (§3.2 y §3.3):** el reparto es proporcional a las fotos que aportó cada fotógrafo y se calcula al cerrar la subida, para todo paquete, sin importar la hora de compra ni de subida. Desde la 1.15c no se venden paquetes sin fotos (decisión 15).
13. ~~Retirar a un fotógrafo que ya subió fotos.~~ **Resuelta:** no pasa. La subida abre a la hora de inicio del evento y las inscripciones cierran a más tardar el día antes (§4.2).
14. ~~Cuándo se ven las fotos y empieza la venta normal.~~ **Resuelta:** las fotos se ven y se venden sueltas apenas algún fotógrafo las sube y la búsqueda tiene resultados, también durante la preventa. El precio de preventa es solo para el paquete (§4.3).
15. ~~Plazo del comprador de un paquete sin fotos para subir el selfie, revisar las fotos no identificadas y pedir la devolución.~~ **Reemplazada (1.15c):** ya no hay paquetes sin fotos. La preventa abre con la primera foto del evento y cierra con la subida, un paquete solo se vende a quien ya tiene fotos y conserva las que el comprador vio al confirmar. Así no hay devoluciones ni reclamos por paquetes vacíos (§3.1 y §3.3). Antes eran 30 días desde el cierre de la subida (1.15b). **Noviembre de 2026 (1.21):** el organizador puede adelantar el cierre de la preventa a una fecha y hora entre el inicio del evento y el cierre de la subida; sin ella, cierra con la subida. Pasó en una media maratón: la preventa hasta las 8 p. m. y la subida hasta la medianoche.
16. ~~Quién identifica los dorsales que el OCR no leyó o solo sugirió.~~ **Resuelta:** el organizador en sus eventos y el admin en cualquiera, no el fotógrafo, que solo se ocupa de subir y cobrar. Mientras nadie las identifica, las fotos siguen como no identificadas (§4.3) y se venden sueltas en su apartado.
17. ~~Base legal para procesar las caras de todos los participantes de un evento.~~ **Resuelta (§6):** el organizador informa y obtiene la autorización en la inscripción de la carrera, también la de los padres o acudientes de los menores, y responde por ello según los términos para organizadores (1.19). La plataforma se compromete a cuidar la información. El texto se revisa con asesoría jurídica.
18. ~~¿El reconocimiento facial se puede apagar por evento?~~ **Resuelta (§3.1):** no. Todos los eventos lo usan; el organizador recoge la autorización. Se elimina `face_search_enabled`. El selfie lo autoriza quien lo sube, según los términos de uso, con cuenta o sin ella (§6).
19. ~~Paquete de alguien que la cara encontró pero cuyo dorsal nunca se leyó.~~ **Resuelta (§3.3):** se lleva el paquete completo de su persona: si sale su cara, son sus fotos.
20. ~~Evento que paga el organizador: fotos gratis para los corredores.~~ **Resuelta:** no entra al MVP. Va con las fotos patrocinadas (2.9), con el organizador en lugar de una marca, y sus preguntas se resuelven en esa tarea.
21. ~~Comisión mínima de la plataforma por foto y por paquete.~~ **Resuelta (§3.1):** el admin fija una comisión mínima en pesos por foto y por paquete, y de ella sale el precio mínimo de cada evento: la comisión mínima ÷ el porcentaje de la plataforma del evento, redondeado hacia arriba a la centena. Valores iniciales: $1.500 por foto y $4.500 por paquete. Con 15%, la foto cuesta al menos $10.000 y el paquete, también en preventa, al menos $30.000. El reparto sigue siendo un porcentaje (§3.2). Un evento que vende poco no paga nada extra en el MVP: se revisa con datos reales (1.20b). Cálculo de octubre de 2026, con el dólar a unos $3.250 y $4.200 de margen:
    - **Costo por foto subida:** unos $30. Rekognition hace unas 4,5 llamadas por foto (DetectText, IndexFaces y un SearchFaces por cara; el evento de prueba tiene 2,5 caras por foto) a USD 0,001 cada una. Guardar la foto un año con sus versiones cuesta unos USD 0,0015. Un evento de 10.000 fotos cuesta unos $300.000, y lo cubren unos 67 paquetes con la comisión mínima.
    - **Costos fijos:** unos $2.000.000 al mes. Servidores y servicios (Forge, droplet, base de datos, Spaces, correo y monitoreo) son unos USD 100–150; el resto son contador, asesoría jurídica y soporte. Se cubren con unos 450 paquetes al mes con la comisión mínima, o menos con precios más altos.
    - **La pasarela cobra aparte,** antes del reparto (§3.2). Con Mercado Pago (3,29% + $800 + IVA, a confirmar) una orden de $10.000 paga unos $1.340, el 13%. Por debajo de ese precio el cargo fijo se come la venta.
    - **Riesgo:** un evento con muchas fotos por corredor cuesta más de lo que vende. Por ejemplo, 30 fotógrafos con 150.000 fotos para 5.000 corredores cuestan unos $4.500.000: hacen falta entre 650 y 1.000 paquetes, entre el 13% y el 20% de los corredores. Si pasa, se limita con el máximo de fotos por fotógrafo o se cobra el procesamiento al organizador, y se decide con los datos reales de la 1.20b.
22. ~~Textos legales (1.19), antes de vender.~~ **Resuelta:**
    - **Caras de los participantes:** la autorización va en la inscripción de la carrera y todos la dan: quien no autoriza no se inscribe (así funciona Fotop). Después puede borrar su cara en «Borrar mis datos» y seguir encontrando sus fotos por dorsal. El abogado revisa este punto (§6, «Páginas legales»).
    - **Selfie sin casilla:** subirlo es autorizar, con cuenta o sin ella (§6). Al crear una cuenta se aceptan los términos; sin aceptarlos no hay registro.
    - **Menores:** ~~no hay restricción de edad para tener cuenta, comprar ni subir un selfie~~. **Cambió en octubre de 2026, como Fotop:** el menor no crea cuenta, ni compra, ni sube un selfie por sí mismo; lo hace su mamá, su papá o su acudiente, y las casillas lo declaran (1.19b). Fotógrafos y organizadores son mayores de 18 años. La autorización de los padres o acudientes para las fotos y las caras la sigue obteniendo el organizador en la inscripción.
    - **Uso promocional:** la plataforma puede usar fotos de un evento para promocionarlo en su página y en sus redes, también en anuncios pagados, con el crédito del fotógrafo cuando el formato lo permita.
    - **Qué ve cada uno de las ventas** (1.17 y 1.18b): ni el organizador ni los fotógrafos ven quién compró ni sus datos; el admin ve todo. Detalle en las tareas. Para entregarle fotos a un comprador que se las pide (1.30), el organizador abre una orden de su evento con el número y el correo que le da esa persona, y ve solo sus fotos: ni lista de órdenes ni datos del comprador.
23. ~~Retracto del comprador.~~ **Resuelta:** 5 días hábiles desde el pago, si no ha descargado ninguna foto de la orden, como Fotop (allá son 7 días corridos, por la ley brasileña). Se devuelve todo lo pagado (§9, tarea 1.19c). El abogado confirma que la regla de la descarga se ajusta a la Ley 1480.
24. ~~Evento sin dorsales.~~ **Resuelta (noviembre de 2026, §4.1, tarea 1.23):** pasó con el primer festival, que no tiene dorsales. El organizador decide si el evento usa dorsales; sin ellos no se leen ni se buscan, y el competidor encuentra sus fotos con un selfie y compra fotos sueltas o el paquete de su cara (§3.3, decisión 19). Sin dorsales, la persona se une solo por la cara: algunas fotos de la misma persona (de perfil, con gafas, lejos) pueden quedar aparte, en «Más fotos donde podrías salir», y se compran sueltas. El apartado de no identificadas muestra todas las fotos del evento para revisarlas.
