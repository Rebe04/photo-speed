import { Head, Link, usePage } from '@inertiajs/react';
import { ViewfinderHero } from '@/components/marketing/viewfinder-hero';
import { Button } from '@/components/ui/button';
import { heroConfig } from '@/config/hero';
import { dashboard, login, register } from '@/routes';

const navLinkClass =
    'rounded-md px-3 py-2 text-sm font-medium text-foreground/85 transition-colors duration-(--motion-instant) hover:text-foreground';

export default function Welcome() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Tus fotos del evento" />
            <ViewfinderHero
                photo={heroConfig.photo}
                showStats={heroConfig.showStats}
                nav={
                    <nav className="flex items-center gap-1">
                        {auth.user ? (
                            <Link href={dashboard()} className={navLinkClass}>
                                Mi panel
                            </Link>
                        ) : (
                            <Link href={login()} className={navLinkClass}>
                                Iniciar sesión
                            </Link>
                        )}
                    </nav>
                }
                actions={
                    auth.user ? (
                        <Button
                            asChild
                            size="lg"
                            className="h-12 px-6 text-base"
                        >
                            <Link href={dashboard()}>Ir a mi panel</Link>
                        </Button>
                    ) : (
                        <>
                            <Button
                                asChild
                                size="lg"
                                className="h-12 px-6 text-base"
                            >
                                <Link href={register()}>Busco mis fotos</Link>
                            </Button>
                            <Button
                                asChild
                                size="lg"
                                variant="outline"
                                className="h-12 bg-transparent px-6 text-base"
                            >
                                <Link
                                    href={register({
                                        query: { como: 'fotografo' },
                                    })}
                                >
                                    Vende tus fotos
                                </Link>
                            </Button>
                        </>
                    )
                }
            />
        </>
    );
}
