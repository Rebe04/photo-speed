import { Head } from '@inertiajs/react';
import { ContactEmail } from '@/components/legal/legal-contact';
import {
    LegalDocument,
    LegalLink,
    LegalSection,
} from '@/components/legal/legal-document';
import { formatBps, formatCop } from '@/lib/format';
import legal from '@/routes/legal';
import type { LegalPageProps } from '@/types/legal';

const sections = [
    { id: 'alcance', title: 'Quién acepta estos términos' },
    { id: 'verificacion', title: 'Verificación' },
    { id: 'eventos', title: 'Inscripción a los eventos' },
    { id: 'fotos', title: 'Tus fotos' },
    { id: 'licencia', title: 'La licencia que nos das' },
    { id: 'ganancias', title: 'Cuánto ganas' },
    { id: 'panel', title: 'Qué ves tú y qué ven los demás' },
    { id: 'pagos', title: 'Cómo y cuándo te pagamos' },
    { id: 'retiro', title: 'Fotos retiradas y cierre de la cuenta' },
    { id: 'cambios', title: 'Cambios y contacto' },
];

/** Ejemplo del reparto de un paquete (§3.2), con las comisiones de hoy. */
function packageExample(platformBps: number, maxOrganizerBps: number) {
    const price = 45000;
    const gatewayFee = 1300;
    const organizerBps = Math.min(500, maxOrganizerBps);
    const net = price - gatewayFee;
    const organizer = Math.floor((net * organizerBps) / 10000);
    const photographers =
        net - Math.floor((net * platformBps) / 10000) - organizer;
    const a = Math.floor((photographers * 6) / 8);
    const b = Math.floor((photographers * 2) / 8);

    return {
        price,
        gatewayFee,
        net,
        organizerBps,
        organizer,
        // El residuo del redondeo va a la plataforma (§3.2).
        platform: net - organizer - a - b,
        a,
        b,
    };
}

/**
 * Términos para fotógrafos (tarea 1.19): verificación, inscripción, la
 * licencia de venta de sus fotos, el reparto (§3.2) y las liquidaciones
 * (§3.4). Se aceptan al registrarse como fotógrafo o al pedir el rol desde
 * la cuenta (1.3b). La mayoría de edad, el intermediario y los años de las
 * fotos vienen de la 1.19b.
 */
export default function Photographers({
    version,
    operator,
    fees,
    photoRetentionYears,
}: LegalPageProps) {
    const example = packageExample(fees.platformBps, fees.maxOrganizerBps);

    return (
        <>
            <Head title="Términos para fotógrafos" />

            <LegalDocument
                current="photographers"
                title="Términos para fotógrafos"
                version={version}
                sections={sections}
                intro={
                    <p>
                        Estas reglas aplican cuando vendes tus fotos en
                        PhotoSpeed: cómo te inscribes a los eventos, qué hacemos
                        con tus fotos, cuánto ganas y cuándo te pagamos. Se
                        suman a los{' '}
                        <LegalLink href={legal.terms.url()}>
                            términos de uso
                        </LegalLink>{' '}
                        y a la{' '}
                        <LegalLink href={legal.privacy.url()}>
                            política de tratamiento de datos
                        </LegalLink>
                        .
                    </p>
                }
            >
                <LegalSection id="alcance" title="Quién acepta estos términos">
                    <p>
                        Los aceptas al crear tu cuenta como fotógrafo o al pedir
                        desde tu cuenta vender tus fotos. Eres un fotógrafo
                        independiente: no tienes una relación laboral con
                        PhotoSpeed ni con los organizadores, y decides a qué
                        eventos te inscribes. Para vender tus fotos tienes que
                        ser mayor de 18 años.
                    </p>
                </LegalSection>

                <LegalSection id="verificacion" title="Verificación">
                    <ul>
                        <li>
                            Para inscribirte a eventos tienes que estar
                            verificado: con tu perfil completo, tu documento, tu
                            celular y una cuenta de pago registrada, envías tu
                            postulación. Nuestro equipo revisa tus datos y te
                            avisa por correo. Si no podemos verificarla, te
                            decimos por qué para que la corrijas y la envíes de
                            nuevo.
                        </li>
                        <li>
                            La cuenta de pago tiene que estar a tu nombre. No
                            pagamos a cuentas de terceros.
                        </li>
                        <li>
                            Tus datos tienen que ser verdaderos. Después de la
                            verificación, el documento ya no se cambia desde la
                            app: escríbenos.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="eventos" title="Inscripción a los eventos">
                    <ul>
                        <li>
                            Cada organizador fija las reglas de su evento: el
                            cupo de fotógrafos, el máximo de fotos por
                            fotógrafo, si aprueba las inscripciones y la fecha
                            límite de subida.
                        </li>
                        <li>
                            Si el evento tiene instrucciones (chaleco, zonas
                            permitidas, qué subir), las aceptas al inscribirte y
                            las tienes que cumplir.
                        </li>
                        <li>
                            Mientras las inscripciones estén abiertas, el
                            organizador puede rechazarte o retirarte, y tú
                            puedes retirarte si no has subido fotos.
                        </li>
                        <li>
                            Subes fotos desde la hora de inicio del evento hasta
                            el final del día límite de subida.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="fotos" title="Tus fotos">
                    <ul>
                        <li>
                            Solo subes fotos tomadas por ti en ese evento, de
                            las que tienes todos los derechos.
                        </li>
                        <li>
                            No subas fotos que afecten la dignidad o la
                            intimidad de alguien: desnudos, zonas de cambio de
                            ropa, emergencias médicas o situaciones humillantes.
                        </li>
                        <li>
                            Al subirlas autorizas que hagamos de cada foto
                            versiones más pequeñas, con marca de agua para la
                            venta; que leamos la hora y los datos de la cámara;
                            que leamos los dorsales y que reconozcamos las caras
                            para identificar a cada participante, como dice la{' '}
                            <LegalLink href={legal.privacy.url()}>
                                política de tratamiento de datos
                            </LegalLink>
                            .
                        </li>
                        <li>
                            Las versiones públicas no llevan la ubicación GPS de
                            la cámara. Los originales son privados: solo los
                            descarga quien los compró, tal como los subiste, con
                            los datos de la cámara (también la ubicación, si tu
                            cámara la guarda).
                        </li>
                        <li>
                            Si subes dos veces la misma foto, descartamos la
                            repetida y te devolvemos su cupo.
                        </li>
                        <li>
                            Guardamos tus fotos{' '}
                            {photoRetentionYears === 1
                                ? '1 año'
                                : `${photoRetentionYears} años`}{' '}
                            desde la fecha del evento; después las podemos
                            borrar. Guarda tú los originales: PhotoSpeed no es
                            un servicio de copias de seguridad.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="licencia" title="La licencia que nos das">
                    <ul>
                        <li>
                            Sigues siendo el autor y el dueño de los derechos de
                            tus fotos (Ley 23 de 1982). Tu nombre público sale
                            como crédito en cada foto.
                        </li>
                        <li>
                            Nos das una licencia no exclusiva, por internet y
                            mientras tus fotos estén en la plataforma, para
                            mostrarlas con marca de agua en la página del
                            evento, venderlas en tu nombre y entregarle el
                            original a quien la compra. Puedes vender tus fotos
                            también en otros lugares.
                        </li>
                        <li>
                            También podemos usar fotos tuyas de un evento para
                            promocionarlo en nuestra página (por ejemplo, en el
                            inicio) y en nuestras redes sociales, también en
                            anuncios pagados, con tu crédito cuando el formato
                            lo permita.
                        </li>
                        <li>
                            Quien compra una foto recibe una licencia personal y
                            sin límite de tiempo para guardarla, imprimirla y
                            compartirla. No la puede usar con fines comerciales
                            sin tu autorización. Una vez vendida, esa licencia
                            no se revoca.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="ganancias" title="Cuánto ganas">
                    <p>
                        Tú vendes tus fotos por medio de la plataforma y
                        PhotoSpeed actúa como intermediario: recibe el pago del
                        comprador en tu nombre, retiene su comisión y la del
                        organizador, y te paga el resto.
                    </p>
                    <p>
                        Los precios los fija el organizador. De cada venta se
                        descuenta primero la comisión de la pasarela de pagos;
                        de lo que queda (el neto) salen:
                    </p>
                    <ul>
                        <li>
                            <strong>La comisión de PhotoSpeed:</strong> hoy el{' '}
                            {formatBps(fees.platformBps)} del neto. Queda fija
                            en cada evento cuando se publica.
                        </li>
                        <li>
                            <strong>La comisión del organizador:</strong> la que
                            fija para su evento, de 0% hasta el{' '}
                            {formatBps(fees.maxOrganizerBps)}. La ves antes de
                            inscribirte.
                        </li>
                        <li>
                            <strong>El resto es tuyo.</strong> En una foto
                            suelta, todo el resto. En un paquete, el resto se
                            reparte entre los fotógrafos según cuántas fotos
                            aportó cada uno a ese dorsal (o a esa cara).
                        </li>
                    </ul>
                    <p>
                        El reparto de un paquete se calcula al cerrar la subida,
                        con todas las fotos de ese dorsal en ese momento, sin
                        importar si se subieron antes o después de la compra.
                        Así, toda foto que aportes cuenta. Los cálculos son en
                        pesos enteros; el residuo del redondeo queda para
                        PhotoSpeed.
                    </p>
                    <div className="rounded-lg border border-border bg-card p-4 text-sm">
                        <p className="text-exif text-muted-foreground">
                            Ejemplo, con valores ilustrativos
                        </p>
                        <p className="mt-2">
                            Un paquete de{' '}
                            <span className="text-figure">
                                {formatCop(example.price)}
                            </span>
                            . La pasarela cobra{' '}
                            <span className="text-figure">
                                {formatCop(example.gatewayFee)}
                            </span>{' '}
                            y el neto es{' '}
                            <span className="text-figure">
                                {formatCop(example.net)}
                            </span>
                            . PhotoSpeed recibe{' '}
                            <span className="text-figure">
                                {formatCop(example.platform)}
                            </span>{' '}
                            y el organizador, con el{' '}
                            {formatBps(example.organizerBps)},{' '}
                            <span className="text-figure">
                                {formatCop(example.organizer)}
                            </span>
                            . El fotógrafo A aportó 6 fotos y recibe{' '}
                            <span className="text-figure">
                                {formatCop(example.a)}
                            </span>
                            ; el B aportó 2 y recibe{' '}
                            <span className="text-figure">
                                {formatCop(example.b)}
                            </span>
                            .
                        </p>
                    </div>
                    <p>
                        Si una venta se devuelve o el comprador revierte el
                        pago, tu parte de esa venta también se devuelve. Un
                        paquete, también en preventa, solo se vende a quien ya
                        tiene fotos, así que siempre se reparte entre los
                        fotógrafos que las tomaron (ver los{' '}
                        <LegalLink href={`${legal.terms.url()}#preventa`}>
                            términos de uso
                        </LegalLink>
                        ).
                    </p>
                </LegalSection>

                <LegalSection id="panel" title="Qué ves tú y qué ven los demás">
                    <ul>
                        <li>
                            En tu panel ves cuánto has vendido y ganado, y la
                            galería de tus fotos vendidas, con cuántas veces se
                            vendió cada una. No ves quién las compró ni sus
                            datos.
                        </li>
                        <li>
                            En cada evento ves el ranking de sus fotógrafos por
                            fotos vendidas, con las fotos subidas, las vendidas
                            y lo ganado en cada puesto. Solo ves tu nombre: los
                            demás salen como «Fotógrafo 1», «Fotógrafo 2». Los
                            demás fotógrafos ven tus cifras igual, sin tu
                            nombre.
                        </li>
                        <li>
                            El organizador del evento ve cuántas fotos subiste y
                            cuántas vendiste, con tu nombre, pero no lo que
                            ganas.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="pagos" title="Cómo y cuándo te pagamos">
                    <ul>
                        <li>
                            Liquidamos dos veces al mes, el 15 y el último día
                            de cada mes: lo que ganaste en los eventos que ya
                            cerraron la subida de fotos. Te transferimos dentro
                            de los 5 días hábiles siguientes.
                        </li>
                        <li>
                            Recibes tu liquidación en la cuenta que registraste,
                            a tu nombre. Cada pago queda registrado con su
                            referencia.
                        </li>
                        {fees.transferFeeBps > 0 && (
                            <li>
                                De cada pago descontamos un costo de
                                transferencia y gestión del pago: el{' '}
                                {formatBps(fees.transferFeeBps)} de lo que te
                                pagamos, hasta {formatCop(fees.transferFeeCap)}{' '}
                                por pago. Se cobra por pago, no por venta, y en
                                el correo de cada pago te contamos cuánto fue.
                            </li>
                        )}
                        <li>
                            Eres responsable de tus impuestos y de declarar lo
                            que recibes. Si la ley nos obliga a hacer una
                            retención, la hacemos y te damos el certificado.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection
                    id="retiro"
                    title="Fotos retiradas y cierre de la cuenta"
                >
                    <ul>
                        <li>
                            Podemos ocultar una foto que no cumpla estos
                            términos o que reciba un reclamo fundado, por
                            ejemplo, de la persona que sale en ella.
                        </li>
                        <li>
                            Si no cumples estos términos o las instrucciones de
                            un evento, podemos suspender tu cuenta. Lo que ya
                            ganaste de forma legítima se te paga.
                        </li>
                        <li>
                            Las fotos que ya vendiste siguen disponibles para
                            quienes las compraron. Por eso una cuenta con fotos
                            no se elimina desde la app: escríbenos.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="cambios" title="Cambios y contacto">
                    <ul>
                        <li>
                            Arriba ves desde cuándo rige esta versión. Si la
                            cambiamos en algo que te afecta, te avisamos por
                            correo antes de que empiece a regir. Las ventas ya
                            hechas se reparten con las reglas del día en que se
                            hicieron.
                        </li>
                        <li>
                            Estos términos se rigen por la ley colombiana.
                            Escríbenos a <ContactEmail email={operator.email} />
                            .
                        </li>
                    </ul>
                </LegalSection>
            </LegalDocument>
        </>
    );
}
