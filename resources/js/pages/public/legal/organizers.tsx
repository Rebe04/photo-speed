import { Head } from '@inertiajs/react';
import { ContactEmail } from '@/components/legal/legal-contact';
import {
    LegalDocument,
    LegalLink,
    LegalSection,
} from '@/components/legal/legal-document';
import { formatBps, formatCop } from '@/lib/format';
import faceDataErasure from '@/routes/face-data-erasure';
import legal from '@/routes/legal';
import type { LegalPageProps } from '@/types/legal';

const sections = [
    { id: 'alcance', title: 'Quién acepta estos términos' },
    { id: 'eventos', title: 'Tus eventos' },
    { id: 'autorizacion', title: 'La autorización de los participantes' },
    { id: 'texto-sugerido', title: 'Texto sugerido para la inscripción' },
    { id: 'fotografos', title: 'Los fotógrafos de tu evento' },
    { id: 'dorsales', title: 'Identificación de dorsales' },
    { id: 'comision', title: 'Tu comisión y tus pagos' },
    { id: 'responsabilidad', title: 'Responsabilidad' },
    { id: 'cambios', title: 'Cambios y contacto' },
];

/**
 * Términos para organizadores (tarea 1.19): se aceptan al pedir el rol. Lo
 * central es la autorización de los participantes para el reconocimiento
 * facial, también la de los padres o acudientes de los menores (§6, §12,
 * decisión 17), con un texto sugerido para la inscripción de la carrera.
 */
export default function Organizers({
    version,
    appUrl,
    operator,
    fees,
    faceDataRetentionDays,
}: LegalPageProps) {
    return (
        <>
            <Head title="Términos para organizadores" />

            <LegalDocument
                current="organizers"
                title="Términos para organizadores"
                version={version}
                sections={sections}
                intro={
                    <p>
                        Estas reglas aplican cuando publicas eventos en
                        PhotoSpeed. Lo más importante: como organizador, eres
                        quien informa a los participantes y obtiene su
                        autorización para las fotos y el reconocimiento facial.
                        Se suman a los{' '}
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
                    <ul>
                        <li>
                            Los aceptas al pedir el rol de organizador, en tu
                            nombre y en el de la organización que representas.
                            Tienes que ser mayor de 18 años. Nuestro equipo
                            revisa la solicitud y te avisa por correo.
                        </li>
                        <li>
                            Tus datos y los de la organización tienen que ser
                            verdaderos. Después de la aprobación, el documento y
                            el NIT ya no se cambian desde la app.
                        </li>
                        <li>
                            Tu parte de las ventas la recibes en una cuenta a tu
                            nombre, aunque la organización tenga NIT.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="eventos" title="Tus eventos">
                    <ul>
                        <li>
                            La información del evento (nombre, fecha, hora,
                            lugar, portada) tiene que ser cierta. La portada
                            lleva el crédito de su autor y necesitas su permiso
                            para usarla.
                        </li>
                        <li>
                            Tú fijas los precios, sobre un mínimo que fija
                            PhotoSpeed (hoy {formatCop(fees.minPhotoPrice)} por
                            foto y {formatCop(fees.minPackagePrice)} por paquete
                            en los eventos nuevos), y las demás reglas:
                            preventa, cupo de fotógrafos, fechas y rango de
                            dorsales.
                        </li>
                        <li>
                            Un evento publicado no se despublica ni se borra,
                            porque de él dependen las compras. Su dirección
                            queda fija y la comisión de PhotoSpeed también.
                        </li>
                        <li>
                            Todos los eventos usan el reconocimiento facial para
                            identificar las fotos. Por eso la autorización de la
                            sección siguiente es obligatoria.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection
                    id="autorizacion"
                    title="La autorización de los participantes"
                >
                    <p>
                        En la inscripción de la carrera, antes del evento,
                        tienes que informar a cada participante y obtener su
                        autorización previa, expresa e informada. Todos los
                        participantes la tienen que dar al inscribirse, porque
                        procesamos las caras de todas las fotos del evento. La
                        autorización es para:
                    </p>
                    <ol>
                        <li>Ser fotografiado durante el evento.</li>
                        <li>
                            Que PhotoSpeed publique las fotos con marca de agua
                            en la página del evento y las venda.
                        </li>
                        <li>
                            Que PhotoSpeed trate su imagen y los rasgos de su
                            cara (un dato biométrico, sensible) con
                            reconocimiento facial, junto con su número de
                            dorsal, solo para identificar las fotos en las que
                            sale.
                        </li>
                        <li>
                            Que PhotoSpeed use fotos del evento en las que sale
                            para promocionar el evento en su página y en sus
                            redes sociales, también en anuncios pagados.
                        </li>
                        <li>
                            Que sus fotos y los datos de su cara se procesen y
                            se guarden en servidores fuera de Colombia, en
                            Estados Unidos (Amazon Web Services y DigitalOcean).
                        </li>
                    </ol>
                    <p>Además:</p>
                    <ul>
                        <li>
                            <strong>Menores de edad:</strong> la inscripción de
                            un menor lleva la autorización de su mamá, su papá o
                            su acudiente, que incluye el uso de su cara solo
                            para el reconocimiento facial de sus fotos.
                        </li>
                        <li>
                            <strong>Datos sensibles:</strong> informa que los
                            rasgos de la cara son un dato sensible, y que
                            después cualquiera puede borrar su cara en Borrar
                            mis datos y seguir encontrando sus fotos por el
                            dorsal.
                        </li>
                        <li>
                            <strong>Prueba:</strong> guarda la prueba de cada
                            autorización y entréganosla si te la pedimos, por
                            ejemplo, para responder un reclamo.
                        </li>
                        <li>
                            <strong>Responsabilidad:</strong> respondes por
                            obtener estas autorizaciones. Si no las obtienes,
                            respondes por los reclamos y las sanciones que eso
                            cause, también ante PhotoSpeed.
                        </li>
                    </ul>
                    <p>
                        Por nuestra parte, nos comprometemos a cuidar esos datos
                        como dice la{' '}
                        <LegalLink href={legal.privacy.url()}>
                            política de tratamiento de datos
                        </LegalLink>
                        : las caras se borran a los {faceDataRetentionDays} días
                        del fin de ventas, o del cierre de la subida si el
                        evento no tiene fin de ventas, y nunca guardamos
                        recortes de caras.
                    </p>
                </LegalSection>

                <LegalSection
                    id="texto-sugerido"
                    title="Texto sugerido para la inscripción"
                >
                    <p>
                        Puedes usar este texto en el formulario de inscripción,
                        con una casilla que el participante marque. Cambia lo
                        que va entre corchetes y revísalo con tu asesor
                        jurídico.
                    </p>
                    <blockquote className="rounded-lg border border-border bg-card p-4 text-sm text-foreground">
                        Autorizo a los fotógrafos de [nombre del evento] para
                        que me fotografíen durante el evento, y a [nombre del
                        organizador] y a PhotoSpeed, la plataforma por medio de
                        la cual se venden las fotos, para que publiquen las
                        fotos con marca de agua en la página del evento para
                        venderlas, usen fotos del evento en las que salgo para
                        promocionarlo en su página y en sus redes sociales,
                        también en anuncios pagados, y traten mi imagen y los
                        rasgos de mi cara, un dato biométrico y sensible, junto
                        con mi número de dorsal, solo para identificar las fotos
                        en las que salgo. Sé que las fotos y las caras se
                        procesan en servidores en Estados Unidos (Amazon Web
                        Services y DigitalOcean); que las caras se borran a los{' '}
                        {faceDataRetentionDays} días del fin de ventas del
                        evento, o del cierre de la subida de fotos si no tiene
                        fin de ventas; que puedo borrar mi cara antes en{' '}
                        {appUrl}
                        {faceDataErasure.show.url()} y seguir encontrando mis
                        fotos por el dorsal, y que puedo conocer la política de
                        tratamiento de datos de PhotoSpeed en {appUrl}
                        {legal.privacy.url()}. Si inscribo a un menor de edad,
                        como su madre, padre o acudiente autorizo lo mismo para
                        él o ella.
                    </blockquote>
                </LegalSection>

                <LegalSection
                    id="fotografos"
                    title="Los fotógrafos de tu evento"
                >
                    <ul>
                        <li>
                            Decides si las inscripciones se aprueban solas o si
                            las apruebas tú, y puedes rechazar o retirar a un
                            fotógrafo mientras las inscripciones sigan abiertas.
                        </li>
                        <li>
                            Tus instrucciones para los fotógrafos tienen que ser
                            claras y no pueden incluir pagos: lo que gana cada
                            fotógrafo lo define la plataforma.
                        </li>
                        <li>
                            En el panel del evento ves qué fotógrafos subieron
                            fotos, cuántas subió y cuántas vendió cada uno. No
                            ves lo que gana cada fotógrafo ni quién compró.
                        </li>
                        <li>
                            Los fotógrafos son independientes. No son empleados
                            tuyos ni de PhotoSpeed, salvo que tú los contrates
                            por tu cuenta.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="dorsales" title="Identificación de dorsales">
                    <ul>
                        <li>
                            En tus eventos puedes confirmar, corregir y agregar
                            los dorsales que la lectura automática no resolvió.
                            Para eso ves las fotos sin marca de agua.
                        </li>
                        <li>
                            Usa esas fotos y los datos de los participantes solo
                            para identificar los dorsales. No las descargues, no
                            las compartas y no las uses para otro fin.
                        </li>
                        <li>
                            El último cambio de cada dorsal queda registrado con
                            quién lo hizo y cuándo.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="comision" title="Tu comisión y tus pagos">
                    <ul>
                        <li>
                            Los fotógrafos venden sus fotos por medio de la
                            plataforma y PhotoSpeed actúa como intermediario:
                            recibe el pago del comprador, retiene su comisión y
                            la tuya, y les paga el resto a los fotógrafos.
                        </li>
                        <li>
                            Recibes la comisión que fijes en cada evento, de 0%
                            hasta el {formatBps(fees.maxOrganizerBps)} del neto
                            de cada venta (el precio menos la comisión de la
                            pasarela de pagos).
                        </li>
                        <li>
                            En el panel del evento ves cuánto llevas de
                            comisión.
                        </li>
                        <li>
                            Liquidamos dos veces al mes, el 15 y el último día
                            de cada mes, lo de los eventos que ya cerraron la
                            subida de fotos, y te transferimos a tu cuenta
                            registrada dentro de los 5 días hábiles siguientes,
                            como a los fotógrafos.
                        </li>
                        {fees.transferFeeBps > 0 && (
                            <li>
                                De cada pago descontamos un costo de
                                transferencia y gestión del pago: el{' '}
                                {formatBps(fees.transferFeeBps)} de lo que te
                                pagamos, hasta {formatCop(fees.transferFeeCap)}{' '}
                                por pago. En el correo de cada pago te contamos
                                cuánto fue.
                            </li>
                        )}
                        <li>
                            Eres responsable de tus impuestos. Si la ley nos
                            obliga a hacer una retención, la hacemos y te damos
                            el certificado.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="responsabilidad" title="Responsabilidad">
                    <ul>
                        <li>
                            Respondes por la información de tus eventos, por tus
                            instrucciones a los fotógrafos y por las
                            autorizaciones de los participantes.
                        </li>
                        <li>
                            Si no cumples estos términos, podemos suspender tu
                            rol de organizador o tu cuenta. Las compras de tus
                            eventos se siguen entregando.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="cambios" title="Cambios y contacto">
                    <ul>
                        <li>
                            Arriba ves desde cuándo rige esta versión. Si la
                            cambiamos en algo que te afecta, te avisamos por
                            correo antes de que empiece a regir.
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
