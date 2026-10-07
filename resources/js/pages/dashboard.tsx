import { Head, Link } from '@inertiajs/react';
import { CalendarPlus, Images, ShieldCheck } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import { dashboard, home } from '@/routes';
import { index as verifications } from '@/routes/admin/verifications';
import { edit as editOrganizerProfile } from '@/routes/organizer-profile';

type Panel = 'athlete' | 'organizer' | 'admin';

type DashboardProps = {
    /** Panel que corresponde al rol principal del usuario (DashboardController). */
    panel: Panel;
};

const panels: Record<
    Panel,
    {
        title: string;
        icon: LucideIcon;
        empty: { title: string; description: string };
        actions: ReactNode;
    }
> = {
    athlete: {
        title: 'Mis fotos',
        icon: Images,
        empty: {
            title: 'Todavía no tienes fotos',
            description:
                'Cuando compres fotos de un evento, aquí vas a poder verlas y descargarlas sin marca de agua.',
        },
        actions: (
            <Button asChild className="h-11">
                <Link href={`${home.url()}#eventos`}>Buscar mis fotos</Link>
            </Button>
        ),
    },
    organizer: {
        title: 'Mis eventos',
        icon: CalendarPlus,
        empty: {
            title: 'Aún no tienes eventos',
            description:
                'Aquí vas a crear tus eventos, fijar sus reglas y ver las ventas de las fotos. Mientras tanto, deja listo tu perfil y tu cuenta de pago.',
        },
        actions: (
            <Button asChild variant="outline" className="h-11">
                <Link href={editOrganizerProfile()}>Ver mi perfil</Link>
            </Button>
        ),
    },
    admin: {
        title: 'Administración',
        icon: ShieldCheck,
        empty: {
            title: 'Sin movimientos todavía',
            description:
                'Aquí vas a ver el libro contable, los saldos de fotógrafos y organizadores y el registro de liquidaciones.',
        },
        actions: (
            <Button asChild variant="outline" className="h-11">
                <Link href={verifications()}>Revisar verificaciones</Link>
            </Button>
        ),
    },
};

/**
 * Panel de quien no es fotógrafo. Cada rol ve qué va a encontrar aquí y su
 * siguiente paso; las secciones llegan con sus tareas (1.4, 1.16, 1.18).
 */
export default function Dashboard({ panel }: DashboardProps) {
    const { title, icon, empty, actions } = panels[panel];

    return (
        <>
            <Head title={title} />

            <div className="flex flex-1 flex-col gap-6 p-4 lg:p-6">
                <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                    {title}
                </h1>
                <EmptyState
                    icon={icon}
                    title={empty.title}
                    description={empty.description}
                    actions={actions}
                />
            </div>
        </>
    );
}

// La miga lleva el nombre del panel del rol («Mis fotos», «Mis eventos»…).
Dashboard.layout = (props: DashboardProps) => ({
    breadcrumbs: [{ title: panels[props.panel].title, href: dashboard() }],
});
