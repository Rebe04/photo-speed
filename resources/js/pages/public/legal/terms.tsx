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
import { formatCop } from '@/lib/format';
import legal from '@/routes/legal';
import faceDataErasure from '@/routes/face-data-erasure';
import type { LegalPageProps } from '@/types/legal';

const sections = [
    { id: 'aceptacion', title: 'Quién acepta estos términos' },
    { id: 'plataforma', title: 'Cómo funciona PhotoSpeed' },
    { id: 'cuenta', title: 'Tu cuenta' },
    { id: 'compras', title: 'Compras y precios' },
    { id: 'preventa', title: 'El paquete y la preventa' },
    { id: 'entrega', title: 'Entrega de tus fotos' },
    { id: 'devoluciones', title: 'Devoluciones' },
    { id: 'retracto', title: 'Retracto' },
    { id: 'licencia', title: 'Qué puedes hacer con tus fotos' },
    { id: 'reclamos', title: 'Reclamos por una foto' },
    { id: 'selfie', title: 'Búsqueda por selfie' },
    { id: 'uso', title: 'Uso correcto' },
    { id: 'responsabilidad', title: 'Responsabilidad' },
    { id: 'cambios', title: 'Cambios a estos términos' },
    { id: 'contacto', title: 'Ley aplicable y contacto' },
];

/**
 * Términos y condiciones de uso (tarea 1.19): cuentas, compras, el paquete
 * y la preventa (§3.1 y §3.3) y el selfie (§6). Se aceptan al crear la
 * cuenta y, sin cuenta, al subir un selfie. Los menores, el intermediario,
 * los años de las fotos y los reclamos vienen de la 1.19b.
 */
export default function Terms({
    version,
    operator,
    fees,
    faceDataRetentionDays,
    photoRetentionYears,
    sessionHours,
}: LegalPageProps) {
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
                            <strong>Menores de edad:</strong> para crear una
                            cuenta, comprar o subir un selfie tienes que ser
                            mayor de edad. Si eres menor, lo hace por ti tu
                            mamá, tu papá o tu acudiente, que acepta estos
                            términos en tu nombre. Al aceptarlos declaras que
                            eres mayor de edad o que eres el padre, la madre o
                            el acudiente del menor.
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
                            PhotoSpeed es un intermediario: no toma ni vende
                            fotos propias. Los fotógrafos son los autores y
                            venden sus fotos por medio de la plataforma.
                            Nosotros las mostramos, recibimos tu pago en su
                            nombre y te las entregamos.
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

                <LegalSection id="preventa" title="El paquete y la preventa">
                    <p>
                        El paquete reúne todas tus fotos de un evento: las de tu
                        dorsal o, si te buscaste con un selfie, las de tu cara.
                        Solo se vende cuando ya tienes al menos una foto en el
                        evento, así que siempre sabes qué estás comprando.
                    </p>
                    <ul>
                        <li>
                            Las fotos que ves al confirmar tu orden quedan en tu
                            paquete, aunque después corrijamos el dorsal de
                            alguna. Las que los fotógrafos suban después con tu
                            dorsal, o donde salga tu cara, se suman solas hasta
                            que cierra la subida de fotos del evento.
                        </li>
                        <li>
                            Algunos eventos venden el paquete en preventa, más
                            barato. La preventa abre con la primera foto del
                            evento y cierra en la fecha y hora que fija el
                            organizador o, si no fija ninguna, cuando cierra la
                            subida de fotos. La ves junto al precio del paquete.
                            Al cerrar, el paquete vuelve a su precio normal.
                        </li>
                        <li>
                            Las fotos sueltas se venden siempre a su precio
                            normal, también durante la preventa.
                        </li>
                    </ul>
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
                            Puedes descargar tus fotos durante{' '}
                            {photoRetentionYears === 1
                                ? '1 año'
                                : `${photoRetentionYears} años`}{' '}
                            desde la fecha del evento. Después las podemos
                            borrar, así que descárgalas y guarda una copia:
                            PhotoSpeed no es un servicio de copias de seguridad.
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
                            Nada de esto limita los derechos que te da el
                            Estatuto del Consumidor (Ley 1480 de 2011),
                            incluidos el retracto (en la sección siguiente) y la
                            reversión del pago cuando apliquen.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="retracto" title="Retracto">
                    <ul>
                        <li>
                            Puedes deshacer una compra durante los 5 días
                            hábiles siguientes al pago (de lunes a viernes, sin
                            contar los festivos de Colombia), siempre que no
                            hayas descargado ninguna foto de esa orden. Lo haces
                            tú mismo al final de la página de la orden, con el
                            enlace «Deshacer la compra».
                        </li>
                        <li>
                            Al descargar la primera foto de una orden empiezas a
                            usar el contenido digital que compraste, así que esa
                            orden ya no se puede deshacer.
                        </li>
                        <li>
                            Te devolvemos todo lo que pagaste, sin descuentos,
                            por el mismo medio de pago y en máximo 30 días
                            calendario. Te escribimos cuando esté hecho.
                        </li>
                        <li>
                            Al deshacer la compra, las fotos de esa orden dejan
                            de estar disponibles para ti. Si las quieres de
                            nuevo, las compras otra vez.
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

                <LegalSection id="reclamos" title="Reclamos por una foto">
                    <ul>
                        <li>
                            Si sales en una foto y no quieres que se venda, o
                            eres el autor de una foto que otra persona subió,
                            escríbenos a <ContactEmail email={operator.email} />{' '}
                            con el nombre del evento y el número de la foto, que
                            ves al ampliarla (por ejemplo, «Foto N.º 1234»).
                        </li>
                        <li>
                            Si el reclamo es fundado, ocultamos la foto: deja de
                            verse en el evento y de venderse. Quien ya la compró
                            la conserva.
                        </li>
                        <li>
                            Para que tu cara deje de usarse en las búsquedas,
                            bórrala en{' '}
                            <LegalLink href={faceDataErasure.show.url()}>
                                Borrar mis datos
                            </LegalLink>
                            .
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
                            No subas la cara de otra persona, salvo la de tu
                            hijo o hija menor de edad, o la del menor del que
                            eres acudiente, para buscar sus fotos.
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
                            automática acierte siempre. Por eso ves las fotos
                            antes de comprar, y el paquete solo se vende cuando
                            ya tienes fotos.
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
