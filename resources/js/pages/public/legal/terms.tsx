import { Head } from '@inertiajs/react';
import {
    ContactEmail,
    OperatorDetails,
} from '@/components/legal/legal-contact';
import {
    LegalDocument,
    LegalLink,
    LegalSection,
} from '@/components/legal/legal-document';
import { formatBps, formatCop } from '@/lib/format';
import legal from '@/routes/legal';
import faceDataErasure from '@/routes/face-data-erasure';
import type { LegalPageProps } from '@/types/legal';

const sections = [
    { id: 'aceptacion', title: 'Quién acepta estos términos' },
    { id: 'plataforma', title: 'Cómo funciona PhotoSpeed' },
    { id: 'cuenta', title: 'Tu cuenta' },
    { id: 'compras', title: 'Compras y precios' },
    { id: 'preventa', title: 'La preventa y el paquete sin fotos' },
    { id: 'entrega', title: 'Entrega de tus fotos' },
    { id: 'devoluciones', title: 'Devoluciones' },
    { id: 'licencia', title: 'Qué puedes hacer con tus fotos' },
    { id: 'selfie', title: 'Búsqueda por selfie' },
    { id: 'uso', title: 'Uso correcto' },
    { id: 'responsabilidad', title: 'Responsabilidad' },
    { id: 'cambios', title: 'Cambios a estos términos' },
    { id: 'contacto', title: 'Ley aplicable y contacto' },
];

/**
 * Términos y condiciones de uso (tarea 1.19): cuentas, compras, la preventa
 * y el paquete sin fotos (§3.3) y el selfie (§6). Se aceptan al crear la
 * cuenta y, sin cuenta, al subir un selfie.
 */
export default function Terms({
    version,
    operator,
    fees,
    faceDataRetentionDays,
    emptyPackageDays,
    sessionHours,
}: LegalPageProps) {
    const platformFee = formatBps(fees.platformBps);

    return (
        <>
            <Head title="Términos de uso" />

            <LegalDocument
                current="terms"
                title="Términos de uso"
                version={version}
                sections={sections}
                intro={
                    <p>
                        Estas son las reglas para usar PhotoSpeed: cómo compras
                        tus fotos, qué recibes, cuándo te devolvemos el dinero y
                        cómo usamos tu selfie si decides buscarte con él. Cómo
                        cuidamos tus datos está en la{' '}
                        <LegalLink href={legal.privacy.url()}>
                            política de tratamiento de datos
                        </LegalLink>
                        , que hace parte de estos términos.
                    </p>
                }
            >
                <LegalSection
                    id="aceptacion"
                    title="Quién acepta estos términos"
                >
                    <ul>
                        <li>
                            Los aceptas al crear tu cuenta, ya sea al
                            registrarte o al comprar con tu correo.
                        </li>
                        <li>
                            Si buscas tus fotos con un selfie sin tener cuenta,
                            subirlo es aceptar lo que dice la sección{' '}
                            <LegalLink href="#selfie">
                                Búsqueda por selfie
                            </LegalLink>
                            .
                        </li>
                        <li>
                            Los fotógrafos aceptan además los{' '}
                            <LegalLink href={legal.photographers.url()}>
                                términos para fotógrafos
                            </LegalLink>
                            , y los organizadores, los{' '}
                            <LegalLink href={legal.organizers.url()}>
                                términos para organizadores
                            </LegalLink>
                            .
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="plataforma" title="Cómo funciona PhotoSpeed">
                    <ul>
                        <li>
                            Los organizadores publican sus eventos deportivos y
                            fijan los precios. Fotógrafos independientes se
                            inscriben, toman las fotos y las suben.
                        </li>
                        <li>
                            Tú buscas tus fotos por tu número de dorsal o con un
                            selfie, y compras fotos sueltas o el paquete con
                            todas tus fotos del evento.
                        </li>
                        <li>
                            PhotoSpeed no toma las fotos: sus autores son los
                            fotógrafos. Nosotros las mostramos, las vendemos por
                            medio de la plataforma y te las entregamos.
                        </li>
                        <li>
                            Para encontrar tus fotos leemos los dorsales y
                            reconocemos las caras de manera automática, y el
                            organizador revisa lo que queda en duda. Aun así
                            puede haber errores: una foto tuya que no aparece al
                            buscarte, o una foto de otra persona que sí. Antes
                            de comprar una foto suelta, mira bien su vista
                            previa.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="cuenta" title="Tu cuenta">
                    <ul>
                        <li>
                            Si compras sin cuenta, la creamos con tu correo. Si
                            el correo ya tenía cuenta, la compra queda en ella.
                            Entras con un enlace que te llega al correo, sin
                            contraseña, y puedes crear una después.
                        </li>
                        <li>
                            Usamos lo que va antes de la @ de tu correo como
                            nombre provisional. Puedes cambiarlo en tu cuenta.
                        </li>
                        <li>
                            Tus datos tienen que ser verdaderos y tu correo,
                            tuyo: ahí llegan tus fotos. Cuida el acceso a tu
                            correo y a tu cuenta.
                        </li>
                        <li>
                            Para eliminar tu cuenta, ve a Ajustes. Si tiene
                            compras, o no tiene contraseña, escríbenos y te
                            ayudamos.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="compras" title="Compras y precios">
                    <ul>
                        <li>
                            Los precios están en pesos colombianos. Los fija el
                            organizador de cada evento, sobre un mínimo que fija
                            PhotoSpeed (hoy {formatCop(fees.minPhotoPrice)} por
                            foto y {formatCop(fees.minPackagePrice)} por paquete
                            en los eventos nuevos).
                        </li>
                        <li>
                            <strong>Foto suelta:</strong> la foto que elegiste.
                        </li>
                        <li>
                            <strong>Paquete por dorsal:</strong> todas las fotos
                            del evento donde está confirmado tu dorsal, también
                            las que se suban o se identifiquen después de
                            comprarlo, sin costo extra.
                        </li>
                        <li>
                            <strong>Paquete por cara:</strong> si te buscaste
                            con un selfie y nunca se leyó tu dorsal, el paquete
                            trae todas las fotos donde sale tu cara. Si después
                            aparece tu dorsal, también las de tu dorsal. Solo lo
                            puede comprar quien se buscó con el selfie, en esa
                            misma sesión.
                        </li>
                        <li>
                            Si en una foto salen varias personas, cada una la
                            puede comprar por su lado.
                        </li>
                        <li>
                            Antes de confirmar ves lo que vas a comprar y el
                            total. La orden guarda ese precio. Si algo cambia
                            antes de confirmar (por ejemplo, cerró la preventa),
                            te mostramos el resumen de nuevo en vez de cobrarte
                            otra cosa.
                        </li>
                        <li>
                            El pago lo procesa una pasarela de pagos. Nosotros
                            no vemos ni guardamos los datos de tu tarjeta o tu
                            cuenta bancaria. La compra queda hecha cuando la
                            pasarela nos confirma el pago.
                        </li>
                        <li>
                            Después del fin de ventas de un evento ya no se
                            puede comprar, aunque las fotos sigan a la vista.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection
                    id="preventa"
                    title="La preventa y el paquete sin fotos"
                >
                    <p>
                        Algunos eventos venden el paquete en preventa, más
                        barato, antes de que haya fotos. Ese precio tiene un
                        riesgo: puede que ningún fotógrafo te capture. Si al
                        cerrar la subida de fotos del evento tu paquete no tiene
                        ninguna foto, en preventa o no, te ayudamos así:
                    </p>
                    <ol>
                        <li>
                            Te pedimos un selfie para buscarte por
                            reconocimiento facial, si lo autorizas.
                        </li>
                        <li>
                            Si aun así no apareces, puedes revisar las fotos sin
                            identificar del evento y elegir hasta 20 en las que
                            sales. Quedan en tu paquete.
                        </li>
                        <li>
                            Si tampoco hay fotos tuyas, te devolvemos lo que
                            pagaste menos la comisión de PhotoSpeed de ese
                            evento, calculada sobre lo que pagaste (hoy el{' '}
                            {platformFee} en los eventos nuevos), porque el
                            servicio sí se prestó. La comisión de la pasarela de
                            pagos no se te descuenta.
                        </li>
                    </ol>
                    <p>
                        Cuando cierre la subida te avisamos por correo, con el
                        enlace a tu paquete. Tienes {emptyPackageDays} días
                        desde el cierre de la subida para hacer estos pasos y
                        pedir la devolución. Lo que elijas es definitivo: con
                        eso repartimos lo que pagaste entre los fotógrafos. Si
                        dentro del plazo aparecen fotos con tu dorsal, quedan en
                        tu paquete y ya no hay devolución. Si el plazo pasa sin
                        que hagas nada, pierdes el derecho a la devolución; las
                        fotos tuyas que aparezcan después siguen entrando en tu
                        paquete.
                    </p>
                    <p>
                        Si pides la devolución, tu paquete se cancela: ya no te
                        da acceso a ninguna foto, aunque aparezcan después. La
                        devolución la hacemos a mano y te escribimos al correo
                        de tu compra para coordinarla.
                    </p>
                    <p>
                        Las fotos sueltas se venden siempre a su precio normal,
                        también durante la preventa.
                    </p>
                </LegalSection>

                <LegalSection id="entrega" title="Entrega de tus fotos">
                    <ul>
                        <li>
                            Cuando se confirma el pago te llega un correo con el
                            enlace a Mis compras, donde descargas tus fotos
                            originales, en alta resolución y sin marca de agua.
                        </li>
                        <li>
                            Las descargas usan enlaces temporales y personales:
                            solo tu cuenta puede descargar lo que compraste.
                        </li>
                        <li>
                            Descarga tus fotos y guarda una copia. Así no
                            dependes de la plataforma para tenerlas.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="devoluciones" title="Devoluciones">
                    <ul>
                        <li>
                            Las fotos son contenido digital que recibes apenas
                            se confirma el pago. Revisa la vista previa con
                            marca de agua antes de comprar.
                        </li>
                        <li>
                            Si lo que descargas no corresponde a la vista previa
                            o el archivo está dañado, escríbenos: te entregamos
                            el archivo correcto y, si no es posible, te
                            devolvemos lo que pagaste por esa foto.
                        </li>
                        <li>
                            El paquete sin fotos tiene su propia devolución (ver{' '}
                            <LegalLink href="#preventa">
                                La preventa y el paquete sin fotos
                            </LegalLink>
                            ).
                        </li>
                        <li>
                            Nada de esto limita los derechos que te da el
                            Estatuto del Consumidor (Ley 1480 de 2011),
                            incluidos el retracto y la reversión del pago cuando
                            apliquen.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection
                    id="licencia"
                    title="Qué puedes hacer con tus fotos"
                >
                    <ul>
                        <li>
                            El fotógrafo sigue siendo el autor y dueño de los
                            derechos de la foto. Al comprarla recibes una
                            licencia personal, sin límite de tiempo, para
                            guardarla, imprimirla y compartirla en tus redes y
                            mensajes. Te pedimos dar el crédito al fotógrafo.
                        </li>
                        <li>
                            No la puedes usar con fines comerciales (publicidad,
                            venta, promoción de una marca o patrocinador) sin la
                            autorización del fotógrafo.
                        </li>
                        <li>
                            No uses las vistas previas sin comprarlas ni les
                            quites la marca de agua.
                        </li>
                        <li>
                            En tus fotos pueden salir otras personas. Respeta su
                            imagen al compartirlas.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="selfie" title="Búsqueda por selfie">
                    <p>
                        Puedes buscar tus fotos con un selfie. Es opcional: la
                        búsqueda por dorsal siempre está disponible.
                    </p>
                    <ul>
                        <li>
                            <strong>Qué autorizas:</strong> al subir tu selfie,
                            con cuenta o sin ella, aceptas que lo usemos para
                            buscar tus fotos en ese evento. En{' '}
                            <LegalLink href={faceDataErasure.show.url()}>
                                Borrar mis datos
                            </LegalLink>
                            , para buscar tu cara en los eventos y borrarla.
                        </li>
                        <li>
                            <strong>Qué hacemos con él:</strong> los rasgos de
                            tu cara son un dato biométrico, que la ley trata
                            como sensible. Comparamos tu selfie con las caras de
                            las fotos del evento usando Amazon Web Services
                            (Rekognition), en Estados Unidos, fuera de Colombia.
                            No estás obligado a autorizarlo.
                        </li>
                        <li>
                            <strong>No lo guardamos:</strong> el selfie se usa
                            solo mientras procesamos tu búsqueda y luego se
                            descarta. Guardamos el resultado (qué fotos
                            encontramos) en tu sesión, que vence a las{' '}
                            {sessionHours}{' '}
                            {sessionHours === 1 ? 'hora' : 'horas'} sin uso, y
                            el registro de tu autorización: la versión de estos
                            términos, la fecha, el evento, tu dirección IP, tu
                            navegador y tu cuenta o el correo que nos diste.
                        </li>
                        <li>
                            <strong>Solo tu cara:</strong> sube un selfie tuyo.
                            No subas la cara de otra persona.
                        </li>
                        <li>
                            <strong>Las caras del evento</strong> se borran a
                            los {faceDataRetentionDays} días del fin de ventas,
                            o del cierre de la subida si el evento no tiene fin
                            de ventas. Antes de eso puedes borrar la tuya en{' '}
                            <LegalLink href={faceDataErasure.show.url()}>
                                Borrar mis datos
                            </LegalLink>
                            .
                        </li>
                    </ul>
                    <p>
                        Los detalles están en la{' '}
                        <LegalLink href={`${legal.privacy.url()}#selfie`}>
                            política de tratamiento de datos
                        </LegalLink>
                        .
                    </p>
                </LegalSection>

                <LegalSection id="uso" title="Uso correcto">
                    <p>No está permitido:</p>
                    <ul>
                        <li>
                            Descargar o copiar las vistas previas de forma
                            masiva, o quitarles la marca de agua.
                        </li>
                        <li>
                            Buscar o comprar fotos para acosar, seguir o exponer
                            a otra persona.
                        </li>
                        <li>
                            Hacerte pasar por otra persona o usar un correo que
                            no es tuyo.
                        </li>
                        <li>
                            Intentar entrar a fotos, cuentas o datos que no son
                            tuyos, o saltarse los límites de la plataforma.
                        </li>
                    </ul>
                    <p>
                        Si alguien lo hace, podemos suspender su cuenta y avisar
                        a las autoridades cuando corresponda.
                    </p>
                </LegalSection>

                <LegalSection id="responsabilidad" title="Responsabilidad">
                    <ul>
                        <li>
                            Cada fotógrafo responde por sus fotos y cada
                            organizador por la información de su evento.
                        </li>
                        <li>
                            No podemos garantizar que todos los participantes
                            salgan en las fotos, ni que la identificación
                            automática acierte siempre. Por eso existen la
                            revisión de la foto antes de comprar y la devolución
                            del paquete sin fotos.
                        </li>
                        <li>
                            Hacemos lo posible por que la plataforma esté
                            siempre disponible, pero puede haber interrupciones
                            por mantenimiento o fallas.
                        </li>
                        <li>
                            Nada en estos términos limita la responsabilidad que
                            la ley colombiana no permite limitar.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="cambios" title="Cambios a estos términos">
                    <ul>
                        <li>
                            Arriba ves desde cuándo rige esta versión. Si la
                            cambiamos en algo que te afecta, te avisamos por
                            correo antes de que empiece a regir.
                        </li>
                        <li>
                            Cada compra se rige por los términos vigentes el día
                            en que la hiciste.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="contacto" title="Ley aplicable y contacto">
                    <p>Quién opera PhotoSpeed:</p>
                    <OperatorDetails operator={operator} />
                    <ul>
                        <li>Estos términos se rigen por la ley colombiana.</li>
                        <li>
                            Si tienes una duda, una queja o un reclamo,
                            escríbenos a <ContactEmail email={operator.email} />
                            . También puedes acudir a la Superintendencia de
                            Industria y Comercio, que protege a los consumidores
                            en Colombia.
                        </li>
                    </ul>
                </LegalSection>
            </LegalDocument>
        </>
    );
}
