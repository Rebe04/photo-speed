import { Head, Link } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as verifications } from '@/routes/admin/verifications';

/**
 * Solo el admin tiene panel aquí: /dashboard lleva al organizador a sus
 * eventos y al competidor a sus compras (1.16).
 */
type Panel = 'admin';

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
 * Panel del admin: qué va a encontrar aquí y su siguiente paso. Las
 * secciones llegan con su tarea (1.18).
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
