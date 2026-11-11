import { Form, Head, Link } from '@inertiajs/react';
import { ChevronRight, Search, Users, X } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatEventDate } from '@/lib/format';
import { roleLabel, roleOptions } from '@/lib/roles';
import { index, show } from '@/routes/admin/users';
import type { FinancePagination } from '@/types';

type UserRow = {
    id: number;
    name: string;
    email: string;
    roles: string[];
    createdAt: string | null;
    emailVerified: boolean;
    disabled: boolean;
};

type UsersProps = {
    filters: { q: string; role: string | null; status: string | null };
    total: number;
    users: UserRow[];
    pagination: FinancePagination;
};

const ALL = 'all';

const statusOptions: [string, string][] = [
    ['unverified', 'Sin verificar el correo'],
    ['disabled', 'Deshabilitadas'],
];

/**
 * Usuarios del admin (UserController@index, tarea 1.25): búsqueda y
 * filtros por rol y estado, el más reciente primero.
 */
export default function UsersIndex({
    filters,
    total,
    users,
    pagination,
}: UsersProps) {
    const filtered =
        filters.q !== '' || filters.role !== null || filters.status !== null;

    return (
        <>
            <Head title="Usuarios" />

            <div className="flex w-full max-w-4xl flex-col gap-8 p-4 lg:p-6">
                <div className="grid gap-1.5">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        Usuarios
                    </h1>
                    <p className="text-muted-foreground">
                        Las cuentas registradas, para dar soporte. No se borran:
                        se deshabilitan.
                    </p>
                </div>

                <Form
                    {...index.form()}
                    className="grid gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end"
                >
                    <div className="grid gap-2">
                        <Label htmlFor="user-search">
                            Nombre, correo, celular o documento
                        </Label>
                        <Input
                            key={filters.q}
                            id="user-search"
                            name="q"
                            type="search"
                            autoComplete="off"
                            enterKeyHint="search"
                            maxLength={100}
                            defaultValue={filters.q}
                            className="h-11 sm:h-9"
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="user-role">Rol</Label>
                        <Select name="role" defaultValue={filters.role ?? ALL}>
                            <SelectTrigger
                                id="user-role"
                                className="h-11 w-full sm:h-9"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>Todos</SelectItem>
                                {roleOptions.map(([value, label]) => (
                                    <SelectItem key={value} value={value}>
                                        {label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="user-status">Estado</Label>
                        <Select
                            name="status"
                            defaultValue={filters.status ?? ALL}
                        >
                            <SelectTrigger
                                id="user-status"
                                className="h-11 w-full sm:h-9"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>Todos</SelectItem>
                                {statusOptions.map(([value, label]) => (
                                    <SelectItem key={value} value={value}>
                                        {label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <Button variant="secondary" className="h-11 sm:h-9">
                        <Search aria-hidden />
                        Buscar
                    </Button>
                </Form>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm text-muted-foreground">
                        <span className="font-mono text-foreground tabular-nums">
                            {total.toLocaleString('es-CO')}
                        </span>{' '}
                        {total === 1 ? 'usuario' : 'usuarios'}
                    </p>
                    {filtered && (
                        <Link
                            href={index()}
                            className="inline-flex min-h-11 items-center gap-1 text-sm underline underline-offset-4 sm:min-h-9"
                        >
                            <X aria-hidden className="size-4" />
                            Quitar filtros
                        </Link>
                    )}
                </div>

                {users.length === 0 ? (
                    <EmptyState
                        icon={filtered ? Search : Users}
                        title={
                            filtered
                                ? 'Ningún usuario coincide'
                                : 'Todavía no hay usuarios'
                        }
                        description={
                            filtered
                                ? 'Busca por nombre, correo, celular o documento, o cambia los filtros.'
                                : 'Cuando alguien cree su cuenta, aparece aquí.'
                        }
                    />
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {users.map((user) => (
                            <li key={user.id}>
                                <Link
                                    href={show(user.id)}
                                    className="flex items-center gap-3 p-4 hover:bg-muted/50"
                                >
                                    <div className="grid min-w-0 flex-1 gap-1.5">
                                        <p className="truncate font-medium">
                                            {user.name}
                                        </p>
                                        <p className="truncate text-sm text-muted-foreground">
                                            {user.email}
                                        </p>
                                        <div className="flex flex-wrap gap-1.5">
                                            {user.roles.map((role) => (
                                                <Badge
                                                    key={role}
                                                    variant="secondary"
                                                >
                                                    {roleLabel(role)}
                                                </Badge>
                                            ))}
                                            {!user.emailVerified && (
                                                <Badge variant="outline">
                                                    Correo sin verificar
                                                </Badge>
                                            )}
                                            {user.disabled && (
                                                <Badge variant="destructive">
                                                    Deshabilitada
                                                </Badge>
                                            )}
                                        </div>
                                    </div>
                                    {user.createdAt && (
                                        <p className="hidden shrink-0 text-sm text-muted-foreground sm:block">
                                            Desde{' '}
                                            {formatEventDate(
                                                user.createdAt.slice(0, 10),
                                            )}
                                        </p>
                                    )}
                                    <ChevronRight
                                        aria-hidden
                                        className="size-4 shrink-0 text-muted-foreground"
                                    />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                {pagination.lastPage > 1 && (
                    <nav aria-label="Páginas" className="flex gap-2">
                        {pagination.prevUrl && (
                            <Button
                                asChild
                                variant="outline"
                                className="h-11 sm:h-9"
                            >
                                <Link href={pagination.prevUrl}>Anterior</Link>
                            </Button>
                        )}
                        {pagination.nextUrl && (
                            <Button
                                asChild
                                variant="outline"
                                className="h-11 sm:h-9"
                            >
                                <Link href={pagination.nextUrl}>Siguiente</Link>
                            </Button>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}
