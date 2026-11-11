import { Form, Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Ban,
    KeyRound,
    MailCheck,
    ShieldOff,
    UserCheck,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import InputError from '@/components/input-error';
import { StatusNotice } from '@/components/status-notice';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { formatCop, formatDateTime, formatEventDate } from '@/lib/format';
import { roleLabel } from '@/lib/roles';
import { show as beneficiary } from '@/routes/admin/finances/beneficiaries';
import { show as adminOrder } from '@/routes/admin/orders';
import { index as users } from '@/routes/admin/users';

type UserDetailProps = {
    user: {
        id: number;
        name: string;
        email: string;
        phone: string | null;
        document: string | null;
        roles: string[];
        createdAt: string | null;
        emailVerifiedAt: string | null;
        hasPassword: boolean;
        twoFactor: boolean;
        termsVersion: string | null;
        disabled: {
            at: string | null;
            reason: string | null;
            by: string | null;
        } | null;
    };
    photographer: {
        status: 'draft' | 'submitted' | 'rejected' | 'verified';
        enrollments: number;
        photos: number;
    } | null;
    organizer: {
        status: 'pending' | 'approved' | 'rejected';
        organization: string;
        events: number;
    } | null;
    orders: {
        total: number;
        latest: {
            id: number;
            event: string;
            paidAt: string | null;
            subtotal: number;
        }[];
    };
    hasBalance: boolean;
    can: { support: boolean; disable: boolean };
};

const photographerStatus = {
    draft: 'Sin solicitud',
    submitted: 'Por verificar',
    rejected: 'Rechazado',
    verified: 'Verificado',
} as const;

const organizerStatus = {
    pending: 'Por aprobar',
    approved: 'Aprobado',
    rejected: 'Rechazado',
} as const;

function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="break-words">{children}</dd>
        </div>
    );
}

function Card({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="grid gap-4 rounded-lg border p-4 sm:p-5">
            <h2 className="text-lg font-semibold">{title}</h2>
            {children}
        </section>
    );
}

/** Una acción de soporte que no pide datos: un clic y queda hecha. */
function SupportAction({
    icon,
    label,
    description,
    onRun,
}: {
    icon: ReactNode;
    label: string;
    description: string;
    onRun: (done: () => void) => void;
}) {
    const [running, setRunning] = useState(false);

    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            <p className="max-w-md text-sm text-muted-foreground">
                {description}
            </p>
            <Button
                type="button"
                variant="outline"
                disabled={running}
                className="h-11 sm:h-9"
                onClick={() => {
                    setRunning(true);
                    onRun(() => setRunning(false));
                }}
            >
                {running ? <Spinner /> : icon}
                {label}
            </Button>
        </div>
    );
}

/** Deshabilitar con su motivo, que le llega al usuario por correo. */
function DisableDialog({
    userId,
    open,
    onOpenChange,
}: {
    userId: number;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogTitle>Deshabilitar la cuenta</DialogTitle>
                <DialogDescription>
                    No podrá entrar de ninguna forma y se cierra su sesión. Sus
                    fotos y eventos siguen a la venta y su saldo sigue en el
                    libro. Le llega un correo con el motivo.
                </DialogDescription>
                <Form
                    {...UserController.disable.form(userId)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="disable-reason">Motivo</Label>
                                <Textarea
                                    id="disable-reason"
                                    name="reason"
                                    required
                                    maxLength={255}
                                    rows={3}
                                    placeholder="Incumplió la política de uso: subió fotos de otro fotógrafo."
                                    aria-invalid={
                                        errors.reason ? true : undefined
                                    }
                                />
                                <InputError message={errors.reason} />
                            </div>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="h-11 sm:h-9"
                                    >
                                        Cancelar
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={processing}
                                    className="h-11 sm:h-9"
                                >
                                    {processing && <Spinner />}
                                    Deshabilitar
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Ficha de un usuario (UserController@show, tarea 1.25): sus datos, su
 * estado y las acciones de soporte. El admin nunca ve ni escribe la
 * contraseña: le envía el enlace para cambiarla.
 */
export default function UserDetail({
    user,
    photographer,
    organizer,
    orders,
    hasBalance,
    can,
}: UserDetailProps) {
    const [disabling, setDisabling] = useState(false);
    const run =
        (url: string, method: 'post' | 'delete' = 'post') =>
        (done: () => void) =>
            router.visit(url, {
                method,
                preserveScroll: true,
                onFinish: done,
            });

    return (
        <>
            <Head title={user.name} />

            <div className="flex w-full max-w-3xl flex-col gap-6 p-4 lg:p-6">
                <Link
                    href={users()}
                    className="inline-flex min-h-11 items-center gap-1 self-start text-sm text-muted-foreground hover:text-foreground sm:min-h-9"
                >
                    <ArrowLeft aria-hidden className="size-4" />
                    Usuarios
                </Link>

                <header className="grid gap-2">
                    <h1 className="font-display text-3xl font-bold break-words font-stretch-semi-expanded">
                        {user.name}
                    </h1>
                    <div className="flex flex-wrap gap-1.5">
                        {user.roles.map((role) => (
                            <Badge key={role} variant="secondary">
                                {roleLabel(role)}
                            </Badge>
                        ))}
                        {user.disabled && (
                            <Badge variant="destructive">Deshabilitada</Badge>
                        )}
                    </div>
                </header>

                {user.disabled && (
                    <StatusNotice tone="error" title="Cuenta deshabilitada">
                        {user.disabled.at &&
                            `Desde ${formatDateTime(user.disabled.at)}`}
                        {user.disabled.by && `, por ${user.disabled.by}`}.
                        {user.disabled.reason &&
                            ` Motivo: ${user.disabled.reason}`}
                    </StatusNotice>
                )}

                <Card title="Cuenta">
                    <dl className="grid gap-4 sm:grid-cols-2">
                        <Field label="Correo">{user.email}</Field>
                        <Field label="Celular">{user.phone ?? '—'}</Field>
                        <Field label="Documento">{user.document ?? '—'}</Field>
                        <Field label="Registro">
                            {user.createdAt
                                ? formatDateTime(user.createdAt)
                                : '—'}
                        </Field>
                        <Field label="Correo verificado">
                            {user.emailVerifiedAt
                                ? formatDateTime(user.emailVerifiedAt)
                                : 'No'}
                        </Field>
                        <Field label="Contraseña">
                            {user.hasPassword
                                ? 'Tiene'
                                : 'No tiene: entra con enlace al correo'}
                        </Field>
                        <Field label="Verificación en dos pasos">
                            {user.twoFactor ? 'Activa' : 'No'}
                        </Field>
                        <Field label="Términos aceptados">
                            {user.termsVersion ?? '—'}
                        </Field>
                    </dl>
                </Card>

                {(photographer || organizer || hasBalance) && (
                    <Card title="En la plataforma">
                        <dl className="grid gap-4 sm:grid-cols-2">
                            {photographer && (
                                <>
                                    <Field label="Fotógrafo">
                                        {
                                            photographerStatus[
                                                photographer.status
                                            ]
                                        }
                                    </Field>
                                    <Field label="Inscripciones y fotos">
                                        <span className="font-mono tabular-nums">
                                            {photographer.enrollments}
                                        </span>{' '}
                                        eventos ·{' '}
                                        <span className="font-mono tabular-nums">
                                            {photographer.photos.toLocaleString(
                                                'es-CO',
                                            )}
                                        </span>{' '}
                                        fotos
                                    </Field>
                                </>
                            )}
                            {organizer && (
                                <>
                                    <Field label="Organizador">
                                        {organizerStatus[organizer.status]} ·{' '}
                                        {organizer.organization}
                                    </Field>
                                    <Field label="Eventos creados">
                                        <span className="font-mono tabular-nums">
                                            {organizer.events}
                                        </span>
                                    </Field>
                                </>
                            )}
                        </dl>
                        {hasBalance && (
                            <Link
                                href={beneficiary(user.id)}
                                className="self-start text-sm underline underline-offset-4"
                            >
                                Ver su saldo en Finanzas
                            </Link>
                        )}
                    </Card>
                )}

                <Card title="Compras">
                    {orders.total === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No tiene órdenes pagadas.
                        </p>
                    ) : (
                        <>
                            <p className="text-sm text-muted-foreground">
                                <span className="font-mono text-foreground tabular-nums">
                                    {orders.total}
                                </span>{' '}
                                {orders.total === 1
                                    ? 'orden pagada'
                                    : 'órdenes pagadas'}
                                {orders.total > orders.latest.length &&
                                    `; estas son las ${orders.latest.length} más recientes`}
                                .
                            </p>
                            <ul className="divide-y rounded-md border">
                                {orders.latest.map((order) => (
                                    <li key={order.id}>
                                        <Link
                                            href={adminOrder(order.id)}
                                            className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm hover:bg-muted/50"
                                        >
                                            <span className="min-w-0">
                                                <span className="font-mono tabular-nums">
                                                    #{order.id}
                                                </span>{' '}
                                                · {order.event}
                                                {order.paidAt &&
                                                    ` · ${formatEventDate(order.paidAt.slice(0, 10))}`}
                                            </span>
                                            <span className="font-mono tabular-nums">
                                                {formatCop(order.subtotal)}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </Card>

                {can.support && (
                    <Card title="Soporte">
                        <div className="grid gap-4">
                            <SupportAction
                                icon={<KeyRound aria-hidden />}
                                label="Enviar enlace"
                                description="Le llega el correo de «olvidé mi contraseña» para que elija una nueva. Nadie más la ve."
                                onRun={run(
                                    UserController.sendPasswordReset.url(
                                        user.id,
                                    ),
                                )}
                            />
                            {!user.emailVerifiedAt && (
                                <SupportAction
                                    icon={<MailCheck aria-hidden />}
                                    label="Reenviar verificación"
                                    description="Le llega otra vez el correo para verificar su cuenta."
                                    onRun={run(
                                        UserController.resendVerification.url(
                                            user.id,
                                        ),
                                    )}
                                />
                            )}
                            {user.twoFactor && (
                                <SupportAction
                                    icon={<ShieldOff aria-hidden />}
                                    label="Quitar dos pasos"
                                    description="Para quien perdió el celular: entra solo con su contraseña y la puede activar de nuevo."
                                    onRun={run(
                                        UserController.resetTwoFactor.url(
                                            user.id,
                                        ),
                                        'delete',
                                    )}
                                />
                            )}
                        </div>
                    </Card>
                )}

                {can.disable && (
                    <Card title="Acceso">
                        {user.disabled ? (
                            <SupportAction
                                icon={<UserCheck aria-hidden />}
                                label="Habilitar la cuenta"
                                description="Puede volver a entrar. Le llega un correo avisándole."
                                onRun={run(UserController.enable.url(user.id))}
                            />
                        ) : (
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <p className="max-w-md text-sm text-muted-foreground">
                                    Si incumple la política de uso. No se borra:
                                    se puede habilitar de nuevo.
                                </p>
                                <Button
                                    type="button"
                                    variant="destructive"
                                    className="h-11 sm:h-9"
                                    onClick={() => setDisabling(true)}
                                >
                                    <Ban aria-hidden />
                                    Deshabilitar la cuenta
                                </Button>
                                <DisableDialog
                                    userId={user.id}
                                    open={disabling}
                                    onOpenChange={setDisabling}
                                />
                            </div>
                        )}
                    </Card>
                )}
            </div>
        </>
    );
}
