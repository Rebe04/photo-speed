import { Form, Head, router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ExternalLink,
    Link2,
    Pencil,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import LinkPageController from '@/actions/App/Http/Controllers/Admin/LinkPageController';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { LINK_ICONS, LinkIconGlyph } from '@/components/public/link-row';
import type { LinkIconName } from '@/components/public/link-row';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatShortDate, formatThousands, todayInBogota } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index } from '@/routes/admin/links';

type AdminLink = {
    id: number;
    title: string;
    url: string;
    icon: LinkIconName;
    active: boolean;
};

type Stats = {
    from: string;
    to: string;
    totals: { scans: number; visits: number; clicks: number };
    daily: { date: string; scans: number; visits: number }[];
    /** type «deleted»: un enlace o evento borrado, con su nombre copiado. */
    clicks: {
        label: string;
        type: 'link' | 'event' | 'deleted';
        clicks: number;
    }[];
};

type LinksProps = {
    settings: { eventCount: number; tagline: string | null };
    links: AdminLink[];
    icons: LinkIconName[];
    pageUrl: string;
    qrUrl: string;
    stats: Stats;
};

const EVENT_COUNTS = [0, 1, 2, 3];

/** La fecha de hace n días en Colombia (AAAA-MM-DD). */
function daysAgo(days: number): string {
    const today = new Date(`${todayInBogota()}T12:00:00Z`);
    today.setUTCDate(today.getUTCDate() - days);

    return today.toISOString().slice(0, 10);
}

/**
 * Admin → Enlaces (docs/ESPECIFICACION.md §8, tarea 1.31), solo el
 * superadmin: la página de enlaces a la que lleva el QR de los pendones,
 * sus enlaces y sus estadísticas.
 */
export default function Links({
    settings,
    links,
    icons,
    pageUrl,
    qrUrl,
    stats,
}: LinksProps) {
    const [adding, setAdding] = useState(false);
    const [editing, setEditing] = useState<number | null>(null);

    return (
        <>
            <Head title="Enlaces" />
            <div className="flex max-w-4xl flex-col gap-10 p-4 lg:p-6">
                <section>
                    <Heading
                        title="Página de enlaces"
                        description={`El QR de los pendones (${qrUrl}) lleva aquí. Los eventos públicos más recientes van primero, solos; después, tus enlaces.`}
                    />
                    <Form
                        {...LinkPageController.updateSettings.form()}
                        options={{ preserveScroll: true }}
                        className="grid gap-4 sm:grid-cols-[auto_1fr_auto] sm:items-end"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="event-count">
                                        Eventos a mostrar
                                    </Label>
                                    <select
                                        id="event-count"
                                        name="event_count"
                                        defaultValue={settings.eventCount}
                                        className="h-10 rounded-md border bg-transparent px-3 text-sm"
                                    >
                                        {EVENT_COUNTS.map((count) => (
                                            <option key={count} value={count}>
                                                {count === 0
                                                    ? 'Ninguno'
                                                    : count}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.event_count} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="tagline">
                                        Texto bajo el logo (opcional)
                                    </Label>
                                    <Input
                                        id="tagline"
                                        name="tagline"
                                        defaultValue={settings.tagline ?? ''}
                                        maxLength={120}
                                        placeholder="Encuentra tus fotos del evento"
                                    />
                                    <InputError message={errors.tagline} />
                                </div>
                                <div className="flex gap-2">
                                    <Button type="submit" disabled={processing}>
                                        Guardar
                                    </Button>
                                    <Button variant="outline" asChild>
                                        <a
                                            href={pageUrl}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <ExternalLink aria-hidden />
                                            Ver página
                                        </a>
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </section>

                <section>
                    <div className="mb-6 flex items-start justify-between gap-4">
                        <Heading
                            title="Enlaces"
                            description="Las redes sociales también van aquí, con su ícono. Se muestran en este orden."
                        />
                        {!adding && (
                            <Button
                                onClick={() => {
                                    setAdding(true);
                                    setEditing(null);
                                }}
                            >
                                Agregar enlace
                            </Button>
                        )}
                    </div>

                    {adding && (
                        <LinkForm
                            icons={icons}
                            onDone={() => setAdding(false)}
                            className="mb-4"
                        />
                    )}

                    {links.length === 0 && !adding ? (
                        <EmptyState
                            icon={Link2}
                            title="Todavía no hay enlaces"
                            description="Agrega tu Instagram, tu WhatsApp o cualquier página que quieras mostrar debajo de los eventos."
                        />
                    ) : (
                        <ul className="flex flex-col gap-2">
                            {links.map((link, position) =>
                                editing === link.id ? (
                                    <li key={link.id}>
                                        <LinkForm
                                            link={link}
                                            icons={icons}
                                            onDone={() => setEditing(null)}
                                        />
                                    </li>
                                ) : (
                                    <LinkItem
                                        key={link.id}
                                        link={link}
                                        first={position === 0}
                                        last={position === links.length - 1}
                                        onEdit={() => {
                                            setEditing(link.id);
                                            setAdding(false);
                                        }}
                                    />
                                ),
                            )}
                        </ul>
                    )}
                </section>

                <StatsSection stats={stats} />
            </div>
        </>
    );
}

function LinkItem({
    link,
    first,
    last,
    onEdit,
}: {
    link: AdminLink;
    first: boolean;
    last: boolean;
    onEdit: () => void;
}) {
    const [confirming, setConfirming] = useState(false);
    const move = (direction: 'up' | 'down') =>
        router.post(
            LinkPageController.move.url(link.id),
            { direction },
            { preserveScroll: true },
        );

    return (
        <li
            className={cn(
                'flex flex-wrap items-center gap-3 rounded-xl border p-2 pr-3',
                !link.active && 'opacity-60',
            )}
        >
            <span className="grid size-10 shrink-0 place-items-center rounded-lg bg-muted">
                <LinkIconGlyph icon={link.icon} />
            </span>
            <span className="min-w-0 flex-1">
                <span className="flex items-center gap-2 font-medium">
                    <span className="truncate">{link.title}</span>
                    {!link.active && <Badge variant="outline">Oculto</Badge>}
                </span>
                <span className="block truncate text-sm text-muted-foreground">
                    {link.url}
                </span>
            </span>
            <span className="flex items-center gap-1">
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label="Subir"
                    disabled={first}
                    onClick={() => move('up')}
                >
                    <ArrowUp aria-hidden />
                </Button>
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label="Bajar"
                    disabled={last}
                    onClick={() => move('down')}
                >
                    <ArrowDown aria-hidden />
                </Button>
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label="Editar"
                    onClick={onEdit}
                >
                    <Pencil aria-hidden />
                </Button>
                {confirming ? (
                    <>
                        <Button
                            variant="destructive"
                            size="sm"
                            onClick={() =>
                                router.delete(
                                    LinkPageController.destroy.url(link.id),
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Borrar
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => setConfirming(false)}
                        >
                            No
                        </Button>
                    </>
                ) : (
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label="Borrar"
                        onClick={() => setConfirming(true)}
                    >
                        <Trash2 aria-hidden />
                    </Button>
                )}
            </span>
        </li>
    );
}

function LinkForm({
    link,
    icons,
    onDone,
    className,
}: {
    link?: AdminLink;
    icons: LinkIconName[];
    onDone: () => void;
    className?: string;
}) {
    const [icon, setIcon] = useState<LinkIconName>(link?.icon ?? 'link');
    const [active, setActive] = useState(link?.active ?? true);
    const id = link ? `link-${link.id}` : 'link-new';

    return (
        <Form
            {...(link
                ? LinkPageController.update.form(link.id)
                : LinkPageController.store.form())}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className={cn('grid gap-4 rounded-xl border p-4', className)}
        >
            {({ processing, errors }) => (
                <>
                    <input type="hidden" name="icon" value={icon} />
                    <input
                        type="hidden"
                        name="is_active"
                        value={active ? '1' : '0'}
                    />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor={`${id}-title`}>Título</Label>
                            <Input
                                id={`${id}-title`}
                                name="title"
                                defaultValue={link?.title}
                                required
                                maxLength={80}
                                placeholder="Síguenos en Instagram"
                            />
                            <InputError message={errors.title} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor={`${id}-url`}>Enlace</Label>
                            <Input
                                id={`${id}-url`}
                                name="url"
                                type="url"
                                inputMode="url"
                                defaultValue={link?.url}
                                required
                                maxLength={2048}
                                placeholder="https://instagram.com/photospeed"
                            />
                            <InputError message={errors.url} />
                        </div>
                    </div>
                    <fieldset className="grid gap-2">
                        <legend className="mb-2 text-sm font-medium">
                            Ícono
                        </legend>
                        <div className="flex flex-wrap gap-2">
                            {icons.map((name) => (
                                <button
                                    key={name}
                                    type="button"
                                    aria-pressed={icon === name}
                                    aria-label={LINK_ICONS[name].label}
                                    title={LINK_ICONS[name].label}
                                    onClick={() => setIcon(name)}
                                    className={cn(
                                        'grid size-11 place-items-center rounded-lg border transition-colors duration-(--motion-instant)',
                                        icon === name
                                            ? 'border-foreground bg-foreground text-background'
                                            : 'hover:border-foreground/60',
                                    )}
                                >
                                    <LinkIconGlyph icon={name} />
                                </button>
                            ))}
                        </div>
                        <InputError message={errors.icon} />
                    </fieldset>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={active}
                            onChange={(event) =>
                                setActive(event.target.checked)
                            }
                            className="size-4"
                        />
                        Mostrar en la página
                    </label>
                    <div className="flex gap-2">
                        <Button type="submit" disabled={processing}>
                            {link ? 'Guardar' : 'Agregar'}
                        </Button>
                        <Button type="button" variant="ghost" onClick={onDone}>
                            Cancelar
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

const PRESETS = [
    { label: 'Hoy', days: 1 },
    { label: '7 días', days: 7 },
    { label: '30 días', days: 30 },
];

function StatsSection({ stats }: { stats: Stats }) {
    const [from, setFrom] = useState(stats.from);
    const [to, setTo] = useState(stats.to);
    const today = todayInBogota();
    const show = (range: { from: string; to: string }) =>
        router.get(index({ query: range }).url, {}, { preserveScroll: true });
    const peak = Math.max(
        1,
        ...stats.daily.map((day) => Math.max(day.scans, day.visits)),
    );
    const tiles = [
        { label: 'Escaneos del QR', value: stats.totals.scans },
        { label: 'Visitas directas', value: stats.totals.visits },
        { label: 'Clics', value: stats.totals.clicks },
    ];
    const typeLabel = { link: 'Enlace', event: 'Evento', deleted: 'Borrado' };

    return (
        <section>
            <Heading
                title="Estadísticas"
                description="El QR es el mismo en todos los pendones: filtra por la fecha del evento para ver cuánta gente llegó de él, y mira en qué tocó después. En hora de Colombia."
            />
            <div className="flex flex-wrap items-end gap-3">
                <div className="flex gap-2">
                    {PRESETS.map((preset) => {
                        const range = {
                            from: daysAgo(preset.days - 1),
                            to: today,
                        };
                        const current =
                            stats.from === range.from && stats.to === range.to;

                        return (
                            <Button
                                key={preset.label}
                                variant={current ? 'default' : 'outline'}
                                size="sm"
                                onClick={() => show(range)}
                            >
                                {preset.label}
                            </Button>
                        );
                    })}
                </div>
                <form
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        show({ from, to });
                    }}
                >
                    <div className="grid gap-1">
                        <Label htmlFor="stats-from" className="text-xs">
                            Desde
                        </Label>
                        <Input
                            id="stats-from"
                            type="date"
                            value={from}
                            max={today}
                            onChange={(event) => setFrom(event.target.value)}
                            className="h-9"
                        />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="stats-to" className="text-xs">
                            Hasta
                        </Label>
                        <Input
                            id="stats-to"
                            type="date"
                            value={to}
                            max={today}
                            onChange={(event) => setTo(event.target.value)}
                            className="h-9"
                        />
                    </div>
                    <Button type="submit" variant="outline" size="sm">
                        Ver
                    </Button>
                </form>
            </div>

            <dl className="mt-6 grid grid-cols-3 gap-3">
                {tiles.map((tile) => (
                    <div key={tile.label} className="rounded-xl border p-4">
                        <dt className="text-sm text-muted-foreground">
                            {tile.label}
                        </dt>
                        <dd className="mt-1 text-2xl font-semibold tabular-nums">
                            {formatThousands(tile.value)}
                        </dd>
                    </div>
                ))}
            </dl>

            <div className="mt-8 grid gap-8 lg:grid-cols-2">
                <div>
                    <h3 className="mb-3 font-medium">Por día</h3>
                    <table className="w-full text-sm">
                        <thead className="text-left text-muted-foreground">
                            <tr>
                                <th className="py-1 font-normal">Día</th>
                                <th className="py-1 text-right font-normal">
                                    Escaneos
                                </th>
                                <th className="py-1 text-right font-normal">
                                    Visitas
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {[...stats.daily].reverse().map((day) => (
                                <tr key={day.date} className="border-t">
                                    <td className="py-1.5">
                                        <span className="flex items-center gap-2">
                                            <span className="w-14 shrink-0">
                                                {formatShortDate(day.date)}
                                            </span>
                                            <span
                                                aria-hidden
                                                className="h-1.5 rounded-full bg-primary"
                                                style={{
                                                    width: `${(day.scans / peak) * 100}%`,
                                                    maxWidth: '6rem',
                                                }}
                                            />
                                        </span>
                                    </td>
                                    <td className="py-1.5 text-right tabular-nums">
                                        {formatThousands(day.scans)}
                                    </td>
                                    <td className="py-1.5 text-right tabular-nums">
                                        {formatThousands(day.visits)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <div>
                    <h3 className="mb-3 font-medium">Clics por enlace</h3>
                    {stats.clicks.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Nadie tocó un enlace en estas fechas.
                        </p>
                    ) : (
                        <table className="w-full text-sm">
                            <tbody>
                                {stats.clicks.map((row, position) => (
                                    <tr
                                        key={`${row.type}-${row.label}-${position}`}
                                        className="border-t first:border-t-0"
                                    >
                                        <td className="py-1.5">
                                            <span className="block truncate">
                                                {row.label}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {typeLabel[row.type]}
                                            </span>
                                        </td>
                                        <td className="py-1.5 text-right tabular-nums">
                                            {formatThousands(row.clicks)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </div>
            </div>
        </section>
    );
}

Links.layout = {
    breadcrumbs: [{ title: 'Enlaces', href: index() }],
};
