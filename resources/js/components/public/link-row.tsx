import {
    Calendar,
    Camera,
    Facebook,
    Globe,
    Info,
    Instagram,
    Link as LinkIcon,
    Mail,
    MapPin,
    Phone,
    Star,
    Store,
    Youtube,
} from 'lucide-react';
import type { ComponentType, SVGProps } from 'react';
import { cn } from '@/lib/utils';

/** Los íconos de App\Enums\LinkIcon. */
export type LinkIconName =
    | 'link'
    | 'camera'
    | 'calendar'
    | 'info'
    | 'store'
    | 'mail'
    | 'phone'
    | 'map_pin'
    | 'globe'
    | 'star'
    | 'instagram'
    | 'facebook'
    | 'tiktok'
    | 'whatsapp'
    | 'youtube';

type IconComponent = ComponentType<SVGProps<SVGSVGElement>>;

/** TikTok no está en lucide: la nota musical de su logo, en trazo como los demás. */
function TiktokIcon(props: SVGProps<SVGSVGElement>) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={2}
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden
            {...props}
        >
            <path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5" />
            <path d="M14 3c.4 2.9 2.4 4.8 5.5 5" />
        </svg>
    );
}

/** WhatsApp tampoco: el globo de conversación con el teléfono adentro. */
function WhatsappIcon(props: SVGProps<SVGSVGElement>) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={2}
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden
            {...props}
        >
            <path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z" />
            <path
                d="M9.2 8.6c.2 3 3.2 6 6.2 6.2l1-1.4-1.8-1-.9.7a4 4 0 0 1-2.3-2.3l.7-.9-1-1.8Z"
                strokeWidth={1.5}
            />
        </svg>
    );
}

export const LINK_ICONS: Record<
    LinkIconName,
    { label: string; Icon: IconComponent }
> = {
    link: { label: 'Enlace', Icon: LinkIcon },
    camera: { label: 'Cámara', Icon: Camera },
    calendar: { label: 'Calendario', Icon: Calendar },
    info: { label: 'Información', Icon: Info },
    store: { label: 'Tienda', Icon: Store },
    mail: { label: 'Correo', Icon: Mail },
    phone: { label: 'Teléfono', Icon: Phone },
    map_pin: { label: 'Ubicación', Icon: MapPin },
    globe: { label: 'Sitio web', Icon: Globe },
    star: { label: 'Estrella', Icon: Star },
    instagram: { label: 'Instagram', Icon: Instagram },
    facebook: { label: 'Facebook', Icon: Facebook },
    tiktok: { label: 'TikTok', Icon: TiktokIcon },
    whatsapp: { label: 'WhatsApp', Icon: WhatsappIcon },
    youtube: { label: 'YouTube', Icon: Youtube },
};

export function LinkIconGlyph({
    icon,
    className,
}: {
    icon: LinkIconName;
    className?: string;
}) {
    const { Icon } = LINK_ICONS[icon] ?? LINK_ICONS.link;

    return <Icon aria-hidden className={cn('size-5', className)} />;
}

/**
 * Una fila de la página de enlaces (tarea 1.31): todas iguales, como en
 * Linktree. A la izquierda, una miniatura cuadrada pequeña: la portada del
 * evento o el ícono del enlace; sin portada, el color de la marca.
 */
export function LinkRow({
    href,
    title,
    subtitle,
    icon = 'link',
    thumbnail,
    className,
}: {
    href: string;
    title: string;
    subtitle?: string;
    icon?: LinkIconName;
    /** La portada del evento. null: el evento no tiene portada. */
    thumbnail?: string | null;
    className?: string;
}) {
    return (
        <a
            href={href}
            className={cn(
                'flex min-h-16 items-center gap-3 rounded-xl border bg-card p-2 pr-4 text-card-foreground transition-colors duration-(--motion-instant) hover:border-foreground/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                className,
            )}
        >
            <span
                className={cn(
                    'grid size-12 shrink-0 place-items-center overflow-hidden rounded-lg',
                    thumbnail === undefined
                        ? 'bg-muted text-foreground'
                        : 'bg-primary text-primary-foreground',
                )}
            >
                {thumbnail ? (
                    <img
                        src={thumbnail}
                        alt=""
                        loading="lazy"
                        className="size-full object-cover"
                    />
                ) : (
                    <LinkIconGlyph
                        icon={thumbnail === undefined ? icon : 'camera'}
                    />
                )}
            </span>
            <span className="min-w-0 flex-1">
                <span className="line-clamp-2 font-medium">{title}</span>
                {subtitle && (
                    <span className="block truncate text-sm text-muted-foreground">
                        {subtitle}
                    </span>
                )}
            </span>
        </a>
    );
}
