import { Form, Head } from '@inertiajs/react';
import { CircleCheck, CircleSlash } from 'lucide-react';
import SportController from '@/actions/App/Http/Controllers/Admin/SportController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/admin/sports';

type Sport = {
    id: number;
    name: string;
    isActive: boolean;
    eventsCount: number;
};

/**
 * Lista de deportes que los organizadores eligen al crear un evento
 * (SportController). Desactivar uno solo lo saca de esa lista.
 */
export default function Sports({ sports }: { sports: Sport[] }) {
    return (
        <>
            <Head title="Deportes" />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <div className="grid gap-1.5">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        Deportes
                    </h1>
                    <p className="text-muted-foreground">
                        Los organizadores eligen uno de esta lista al crear un
                        evento. Un deporte desactivado ya no aparece, pero los
                        eventos que lo usan lo conservan.
                    </p>
                </div>

                <Form
                    {...SportController.store.form()}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="grid gap-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <Label htmlFor="new-sport">Nuevo deporte</Label>
                            <div className="flex flex-col gap-3 sm:flex-row">
                                <Input
                                    id="new-sport"
                                    name="name"
                                    required
                                    maxLength={60}
                                    autoComplete="off"
                                    placeholder="Duatlón"
                                    aria-invalid={
                                        errors.name ? true : undefined
                                    }
                                    className="h-11 sm:h-9"
                                />
                                <Button
                                    disabled={processing}
                                    className="h-11 sm:h-9"
                                >
                                    Agregar
                                </Button>
                            </div>
                            <InputError message={errors.name} />
                        </>
                    )}
                </Form>

                <ul className="divide-y rounded-lg border bg-card">
                    {sports.map((sport) => (
                        <li
                            key={sport.id}
                            className="flex flex-wrap items-center justify-between gap-3 p-4"
                        >
                            <div className="grid gap-1">
                                <p className="font-medium">{sport.name}</p>
                                <div className="flex flex-wrap items-center gap-2">
                                    <SportStatus active={sport.isActive} />
                                    <span className="text-exif text-muted-foreground">
                                        {sport.eventsCount === 1
                                            ? '1 evento'
                                            : `${sport.eventsCount} eventos`}
                                    </span>
                                </div>
                            </div>
                            <div className="flex gap-2">
                                <RenameSport sport={sport} />
                                <Form
                                    {...SportController.update.form(sport.id)}
                                    options={{ preserveScroll: true }}
                                >
                                    {({ processing }) => (
                                        <>
                                            <input
                                                type="hidden"
                                                name="name"
                                                value={sport.name}
                                            />
                                            <input
                                                type="hidden"
                                                name="is_active"
                                                value={
                                                    sport.isActive ? '0' : '1'
                                                }
                                            />
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                disabled={processing}
                                            >
                                                {sport.isActive
                                                    ? 'Desactivar'
                                                    : 'Activar'}
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </div>
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}

function SportStatus({ active }: { active: boolean }) {
    const Icon = active ? CircleCheck : CircleSlash;

    return (
        <Badge variant="outline" className="gap-1.5">
            <Icon
                aria-hidden
                className={active ? 'text-success-foreground' : undefined}
            />
            {active ? 'Activo' : 'Inactivo'}
        </Badge>
    );
}

function RenameSport({ sport }: { sport: Sport }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="ghost" size="sm">
                    Renombrar
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Renombrar «{sport.name}»</DialogTitle>
                <DialogDescription>
                    El nombre cambia también en los eventos que ya lo usan.
                </DialogDescription>
                <Form
                    {...SportController.update.form(sport.id)}
                    options={{ preserveScroll: true }}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor={`sport-${sport.id}`}>
                                    Nombre
                                </Label>
                                <Input
                                    id={`sport-${sport.id}`}
                                    name="name"
                                    defaultValue={sport.name}
                                    required
                                    maxLength={60}
                                    autoComplete="off"
                                    aria-invalid={
                                        errors.name ? true : undefined
                                    }
                                />
                                <InputError message={errors.name} />
                            </div>
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancelar
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>Guardar</Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

Sports.layout = {
    breadcrumbs: [{ title: 'Deportes', href: index() }],
};
