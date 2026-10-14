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
import faceDataErasure from '@/routes/face-data-erasure';
import legal from '@/routes/legal';
import type { LegalPageProps } from '@/types/legal';

const sections = [
    { id: 'responsable', title: 'Responsable' },
    { id: 'alcance', title: 'A quién aplica' },
    { id: 'datos', title: 'Qué datos tratamos y para qué' },
    { id: 'caras', title: 'Las caras en las fotos de los eventos' },
    { id: 'selfie', title: 'Tu selfie' },
    { id: 'sensibles', title: 'Datos sensibles y menores de edad' },
    { id: 'terceros', title: 'Quién más trata tus datos' },
    { id: 'derechos', title: 'Tus derechos' },
    { id: 'procedimiento', title: 'Cómo ejercer tus derechos' },
    { id: 'conservacion', title: 'Cuánto tiempo guardamos tus datos' },
    { id: 'seguridad', title: 'Seguridad' },
    { id: 'cookies', title: 'Cookies y almacenamiento del navegador' },
    { id: 'vigencia', title: 'Vigencia y cambios' },
];

/**
 * Política de tratamiento de datos personales (§6, tarea 1.19), según la
 * Ley 1581 de 2012 y el Decreto 1074 de 2015: los dos tratamientos de
 * rostros, la transferencia a AWS, el borrado y los derechos del titular.
 * Los menores y los años de las fotos vienen de la 1.19b.
 */
export default function Privacy({
    version,
    operator,
    faceDataRetentionDays,
    photoRetentionYears,
    sessionHours,
}: LegalPageProps) {
    return (
        <>
            <Head title="Tratamiento de datos" />

            <LegalDocument
                current="privacy"
                title="Tratamiento de datos"
                version={version}
                sections={sections}
                intro={
                    <p>
                        Esta es la política de tratamiento de datos personales
                        de PhotoSpeed, según la Ley 1581 de 2012 y el Decreto
                        1074 de 2015. Dice qué datos tratamos, para qué, quién
                        más los trata, cuánto tiempo los guardamos y cómo puedes
                        conocerlos, corregirlos o pedir que los borremos.
                    </p>
                }
            >
                <LegalSection id="responsable" title="Responsable">
                    <p>
                        El responsable del tratamiento de tus datos es quien
                        opera PhotoSpeed:
                    </p>
                    <OperatorDetails operator={operator} />
                    <p>
                        Para cualquier asunto de tus datos, escríbenos a{' '}
                        <ContactEmail email={operator.email} />.
                    </p>
                </LegalSection>

                <LegalSection id="alcance" title="A quién aplica">
                    <ul>
                        <li>
                            A quienes usan PhotoSpeed: competidores y
                            compradores, fotógrafos y organizadores.
                        </li>
                        <li>
                            A quienes salen en las fotos de un evento, aunque
                            nunca entren a la plataforma.
                        </li>
                        <li>A quienes visitan las páginas públicas.</li>
                    </ul>
                </LegalSection>

                <LegalSection id="datos" title="Qué datos tratamos y para qué">
                    <ul>
                        <li>
                            <strong>Tu cuenta:</strong> nombre, correo y, si la
                            creas, tu contraseña, que guardamos de forma que
                            nadie la puede leer. Sirven para que entres, para
                            entregarte tus compras y para avisarte de lo que
                            pasa con ellas.
                        </li>
                        <li>
                            <strong>Fotógrafos y organizadores:</strong>{' '}
                            celular, tipo y número de documento, el perfil
                            público del fotógrafo (nombre, ciudad, biografía e
                            Instagram), el nombre y el NIT de la organización, y
                            la cuenta donde cobran (banco o Nequi). Sirven para
                            verificar su identidad, pagarles su parte de las
                            ventas y cumplir las obligaciones contables y
                            tributarias. El nombre público del fotógrafo sale
                            como crédito en sus fotos.
                        </li>
                        <li>
                            <strong>Las ventas de cada fotógrafo:</strong> el
                            organizador del evento ve cuántas fotos subió y
                            vendió cada fotógrafo, con su nombre, y los demás
                            fotógrafos del evento ven sus cifras y lo que ganó,
                            sin su nombre, según los{' '}
                            <LegalLink href={legal.photographers.url()}>
                                términos para fotógrafos
                            </LegalLink>
                            .
                        </li>
                        <li>
                            <strong>Tus compras:</strong> lo que compraste, el
                            precio, tu correo y el estado y la referencia del
                            pago que nos da la pasarela. Sirven para entregarte
                            las fotos, hacer devoluciones y llevar la
                            contabilidad. Los datos de tu tarjeta o tu cuenta
                            bancaria los recibe la pasarela de pagos, no
                            nosotros.
                        </li>
                        <li>
                            <strong>Las fotos de los eventos:</strong> tu imagen
                            y tu número de dorsal, y los datos de la cámara
                            (hora de la toma, exposición). Sirven para que cada
                            participante encuentre y compre sus fotos. Las
                            vistas previas, con marca de agua, se ven en la
                            página pública del evento. Las versiones públicas no
                            llevan la ubicación GPS de la cámara.
                        </li>
                        <li>
                            <strong>Promoción:</strong> podemos usar fotos de un
                            evento, en las que puedes salir, para promocionarlo
                            en nuestra página y en nuestras redes sociales,
                            también en anuncios pagados. Para eso nunca usamos
                            el reconocimiento facial.
                        </li>
                        <li>
                            <strong>Las caras</strong> en las fotos de los
                            eventos y <strong>tu selfie</strong>, si lo subes:
                            ver las dos secciones siguientes.
                        </li>
                        <li>
                            <strong>Datos técnicos:</strong> tu dirección IP y
                            tu navegador. Sirven para la seguridad (por ejemplo,
                            para limitar los intentos repetidos) y como prueba
                            de tus autorizaciones.
                        </li>
                    </ul>
                    <p>No vendemos tus datos personales a nadie.</p>
                </LegalSection>

                <LegalSection
                    id="caras"
                    title="Las caras en las fotos de los eventos"
                >
                    <ul>
                        <li>
                            <strong>Qué hacemos:</strong> en todas las fotos de
                            un evento reconocemos las caras para juntar las
                            fotos de una misma persona y unirlas a su dorsal.
                            Así encuentras también las fotos donde tu dorsal no
                            se ve.
                        </li>
                        <li>
                            <strong>Dónde:</strong> las caras se registran en
                            una colección del evento en Amazon Web Services
                            (Rekognition), en Estados Unidos. Nosotros solo
                            guardamos un identificador de cada cara, dónde está
                            en la foto y qué tan nítida es. No guardamos
                            recortes de caras.
                        </li>
                        <li>
                            <strong>Con qué autorización:</strong> el
                            organizador de cada evento informa a los
                            participantes y obtiene su autorización al
                            inscribirlos en la carrera, también la de los padres
                            o acudientes de los menores de edad, según los{' '}
                            <LegalLink href={legal.organizers.url()}>
                                términos para organizadores
                            </LegalLink>
                            .
                        </li>
                        <li>
                            <strong>Hasta cuándo:</strong> la colección del
                            evento y los datos de sus caras se borran a los{' '}
                            {faceDataRetentionDays} días del fin de ventas, o
                            del cierre de la subida si el evento no tiene fin de
                            ventas. Los dorsales que la cara ayudó a identificar
                            se conservan, porque de ellos dependen las compras.
                        </li>
                        <li>
                            <strong>Borrarla antes:</strong> en{' '}
                            <LegalLink href={faceDataErasure.show.url()}>
                                Borrar mis datos
                            </LegalLink>{' '}
                            subes un selfie y borramos tu cara de todos los
                            eventos donde sales. Tus fotos se siguen encontrando
                            por tu dorsal. Si después se suben fotos nuevas
                            tuyas, tu cara se vuelve a registrar: repite el
                            borrado.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="selfie" title="Tu selfie">
                    <ul>
                        <li>
                            <strong>Para qué:</strong> para buscar tus fotos en
                            un evento, o para encontrar tu cara y borrarla en
                            Borrar mis datos. Es opcional: la búsqueda por
                            dorsal siempre está disponible.
                        </li>
                        <li>
                            <strong>Cómo:</strong> lo comparamos con las caras
                            del evento en Amazon Web Services (Rekognition), en
                            Estados Unidos.
                        </li>
                        <li>
                            <strong>No lo guardamos:</strong> se usa solo
                            mientras procesamos tu solicitud y luego se
                            descarta. Guardamos solo el resultado de la búsqueda
                            en tu sesión, que vence a las {sessionHours}{' '}
                            {sessionHours === 1 ? 'hora' : 'horas'} sin uso.
                        </li>
                        <li>
                            <strong>Tu autorización:</strong> subir el selfie,
                            con cuenta o sin ella, es autorizar este uso, según
                            los{' '}
                            <LegalLink href={`${legal.terms.url()}#selfie`}>
                                términos de uso
                            </LegalLink>
                            . De cada selfie guardamos la prueba: la versión del
                            texto, la fecha, el evento, tu dirección IP, tu
                            navegador y tu cuenta o el correo que nos diste.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection
                    id="sensibles"
                    title="Datos sensibles y menores de edad"
                >
                    <ul>
                        <li>
                            Los rasgos de la cara son datos biométricos, que la
                            ley considera sensibles. Las caras de las fotos de
                            un evento se tratan con la autorización que das al
                            inscribirte en la carrera. Si después no quieres que
                            se usen, borra la tuya en Borrar mis datos: sigues
                            encontrando y comprando tus fotos por tu dorsal.
                        </li>
                        <li>
                            Las fotos y las caras de los menores de edad se
                            tratan con la autorización de sus padres o
                            acudientes, que el organizador obtiene al
                            inscribirlos, respetando su interés superior. Su
                            cara se usa solo para identificar sus fotos.
                        </li>
                        <li>
                            Un menor de edad no crea cuenta, ni compra, ni sube
                            un selfie por sí mismo: lo hace su mamá, su papá o
                            su acudiente, que autoriza el tratamiento de sus
                            datos, también el de su selfie para buscar sus
                            fotos.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="terceros" title="Quién más trata tus datos">
                    <p>
                        Estos proveedores tratan datos por encargo nuestro, solo
                        para prestarnos su servicio:
                    </p>
                    <ul>
                        <li>
                            <strong>Amazon Web Services</strong>, en Estados
                            Unidos: lectura de dorsales y reconocimiento de
                            caras.
                        </li>
                        <li>
                            <strong>DigitalOcean</strong>, en Estados Unidos:
                            servidores, base de datos y almacenamiento de las
                            fotos.
                        </li>
                        <li>
                            <strong>Wompi</strong> (Bancolombia), en Colombia:
                            procesa los pagos.
                        </li>
                        <li>
                            <strong>El proveedor de correo</strong>: envía los
                            correos de la plataforma.
                        </li>
                    </ul>
                    <p>
                        Como algunos están fuera de Colombia, al aceptar esta
                        política autorizas que tus datos se envíen a ellos, con
                        las garantías que exige la ley colombiana.
                    </p>
                    <p>
                        Dentro de la plataforma, el organizador y nuestro equipo
                        ven las fotos sin marca de agua para identificar los
                        dorsales.
                    </p>
                    <p>
                        Los fotógrafos y el organizador no ven quién compró ni
                        sus datos. Las ventas completas, con el comprador, solo
                        las ve nuestro equipo, para atender reclamos y llevar la
                        contabilidad.
                    </p>
                    <p>
                        Solo entregamos datos a una autoridad cuando la ley lo
                        exige.
                    </p>
                </LegalSection>

                <LegalSection id="derechos" title="Tus derechos">
                    <p>Como titular de tus datos puedes:</p>
                    <ul>
                        <li>Conocerlos, actualizarlos y corregirlos.</li>
                        <li>
                            Pedir la prueba de la autorización que nos diste.
                        </li>
                        <li>Saber para qué los hemos usado.</li>
                        <li>
                            Revocar tu autorización y pedir que los borremos,
                            cuando no tengamos un deber legal o contractual de
                            conservarlos (por ejemplo, el registro de una
                            compra).
                        </li>
                        <li>
                            Presentar una queja ante la Superintendencia de
                            Industria y Comercio, después de hacer tu consulta o
                            reclamo con nosotros.
                        </li>
                        <li>Acceder a tus datos gratis.</li>
                    </ul>
                </LegalSection>

                <LegalSection
                    id="procedimiento"
                    title="Cómo ejercer tus derechos"
                >
                    <ul>
                        <li>
                            Escríbenos a <ContactEmail email={operator.email} />{' '}
                            con tu nombre, tu correo o tu documento y lo que
                            necesitas. Lo puede hacer también tu representante
                            o, si eres menor de edad, tus padres o acudientes.
                        </li>
                        <li>
                            <strong>Consultas</strong> (qué datos tenemos y cómo
                            los usamos): te respondemos en máximo 10 días
                            hábiles. Si no alcanzamos, te avisamos y te
                            respondemos en máximo 5 días hábiles más.
                        </li>
                        <li>
                            <strong>Reclamos</strong> (corregir, actualizar o
                            borrar tus datos, o un incumplimiento de esta
                            política): incluye qué pasó y los documentos que
                            quieras hacer valer. Te respondemos en máximo 15
                            días hábiles, o en 8 días hábiles más si te avisamos
                            que no alcanzamos. Si falta información, te la
                            pedimos en los 5 días siguientes; si pasan 2 meses
                            sin que la envíes, entendemos que desististe.
                        </li>
                        <li>
                            Algunas cosas las haces tú mismo: cambiar tu nombre
                            y tu correo en Ajustes, y borrar tu cara de los
                            eventos en{' '}
                            <LegalLink href={faceDataErasure.show.url()}>
                                Borrar mis datos
                            </LegalLink>
                            .
                        </li>
                        <li>
                            Si sales en una foto y no quieres que se venda, mira
                            cómo pedirlo en los{' '}
                            <LegalLink href={`${legal.terms.url()}#reclamos`}>
                                términos de uso
                            </LegalLink>
                            .
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection
                    id="conservacion"
                    title="Cuánto tiempo guardamos tus datos"
                >
                    <ul>
                        <li>
                            <strong>El selfie:</strong> no se guarda. El
                            resultado de la búsqueda dura lo que tu sesión.
                        </li>
                        <li>
                            <strong>Las caras de un evento:</strong>{' '}
                            {faceDataRetentionDays} días desde el fin de ventas,
                            o desde el cierre de la subida si no tiene fin de
                            ventas.
                        </li>
                        <li>
                            <strong>Las fotos:</strong>{' '}
                            {photoRetentionYears === 1
                                ? '1 año'
                                : `${photoRetentionYears} años`}{' '}
                            desde la fecha del evento, para venderlas y para que
                            quienes las compraron las descarguen. Después las
                            podemos borrar.
                        </li>
                        <li>
                            <strong>Tu cuenta:</strong> mientras exista.
                        </li>
                        <li>
                            <strong>
                                Las compras, los pagos y las pruebas de
                                autorización:
                            </strong>{' '}
                            el tiempo que exige la ley, hasta 10 años para los
                            soportes contables.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="seguridad" title="Seguridad">
                    <ul>
                        <li>
                            Las fotos originales son privadas: solo las descarga
                            quien las compró, con enlaces temporales.
                        </li>
                        <li>
                            Las cuentas de pago van cifradas y solo se muestran
                            sus últimos 4 dígitos. Verlas o cambiarlas pide tu
                            contraseña y te avisamos por correo.
                        </li>
                        <li>
                            La conexión va cifrada, cada rol ve solo lo que le
                            corresponde y limitamos los intentos repetidos.
                        </li>
                        <li>
                            Si ocurre un incidente que afecte tus datos, lo
                            informamos a la Superintendencia de Industria y
                            Comercio, como exige la ley, y te avisamos.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection
                    id="cookies"
                    title="Cookies y almacenamiento del navegador"
                >
                    <p>
                        Usamos solo lo necesario para que la plataforma
                        funcione. No usamos cookies de publicidad ni de rastreo.
                    </p>
                    <ul>
                        <li>
                            <strong>Sesión y seguridad:</strong> mantienen tu
                            sesión abierta y protegen los formularios.
                        </li>
                        <li>
                            <strong>Preferencias:</strong> el modo claro u
                            oscuro y el menú lateral de los paneles.
                        </li>
                        <li>
                            <strong>Carrito:</strong> vive en tu navegador
                            mientras la pestaña esté abierta.
                        </li>
                    </ul>
                </LegalSection>

                <LegalSection id="vigencia" title="Vigencia y cambios">
                    <ul>
                        <li>
                            Esta política rige desde la fecha que ves arriba.
                            Tratamos tus datos mientras dure la finalidad para
                            la que los recogimos y el deber legal de
                            conservarlos.
                        </li>
                        <li>
                            Si la cambiamos en algo importante, te avisamos por
                            correo antes de que empiece a regir.
                        </li>
                    </ul>
                </LegalSection>
            </LegalDocument>
        </>
    );
}
