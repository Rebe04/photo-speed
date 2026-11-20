import { Check, Copy, ExternalLink, Smartphone, X } from 'lucide-react';
import { useState, useSyncExternalStore } from 'react';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import {
    appName,
    chromeIntentUrl,
    systemBrowserName,
} from '@/lib/in-app-browser';
import type { InAppBrowser } from '@/lib/in-app-browser';
import { cn } from '@/lib/utils';

type InAppBrowserNoticeProps = {
    browser: InAppBrowser;
    /**
     * - `banner`: la franja de las páginas públicas; se cierra y no vuelve en
     *   esa visita.
     * - `checkout`: en el pago, sin bloquear («Seguir aquí»).
     * - `order`: en la orden pagada, en vez de las descargas.
     */
    variant: 'banner' | 'checkout' | 'order';
    /** La página que se abre en el otro navegador; por omisión, esta. */
    url?: string;
    className?: string;
};

const DISMISSED_KEY = 'photospeed.in-app-notice';

/**
 * El aviso del navegador de Facebook, Instagram, Messenger o TikTok (tarea
 * 1.29): ahí las fotos no se guardan en el teléfono y la orden sin cuenta
 * se queda en ese navegador. En Android, «Abrir en Chrome» la abre allá con
 * un enlace `intent://`; en iPhone no hay forma de hacerlo desde la página,
 * así que se explica el menú de la app y se puede copiar el enlace.
 */
export function InAppBrowserNotice({
    browser,
    variant,
    url,
    className,
}: InAppBrowserNoticeProps) {
    const [hidden, setHidden] = useState(false);
    const dismissed = useSyncExternalStore(
        subscribe,
        () => variant === 'banner' && readDismissed(),
        () => false,
    );

    if (hidden || dismissed) {
        return null;
    }

    const app = appName(browser);
    const target = systemBrowserName(browser);

    if (variant === 'banner') {
        return (
            <div
                role="status"
                className={cn(
                    'border-b border-border bg-card px-4 py-3 text-sm',
                    className,
                )}
            >
                <div className="mx-auto flex max-w-6xl items-start gap-3">
                    <Smartphone
                        aria-hidden
                        className="mt-0.5 size-4 shrink-0 text-warning-foreground"
                    />
                    <div className="grid min-w-0 flex-1 gap-3 sm:flex sm:items-center sm:gap-4">
                        <p className="text-muted-foreground sm:flex-1">
                            <span className="text-foreground">
                                Estás en el navegador de {app}.
                            </span>{' '}
                            Para pagar y descargar tus fotos sin problemas, abre
                            esta página en {target}.
                        </p>
                        <OpenElsewhere browser={browser} url={url} size="sm" />
                    </div>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="-mt-2 -mr-2 size-11 shrink-0 sm:mt-0 sm:mr-0 sm:size-8"
                        aria-label="Cerrar el aviso"
                        onClick={() => {
                            writeDismissed();
                            setHidden(true);
                        }}
                    >
                        <X aria-hidden className="size-4" />
                    </Button>
                </div>
            </div>
        );
    }

    if (variant === 'checkout') {
        return (
            <StatusNotice
                tone="warning"
                title={`Mejor paga desde ${target}`}
                className={className}
            >
                <p>
                    En el navegador de {app} las fotos no se guardan en tu
                    celular, y al cerrar la app puedes perder tu orden. Si abres
                    esta página en {target}, arma el carrito allá otra vez: este
                    no pasa.
                </p>
                <div className="mt-3 flex flex-wrap gap-2">
                    <OpenElsewhere browser={browser} url={url} />
                    <Button
                        variant="ghost"
                        className="h-11 sm:h-9"
                        onClick={() => setHidden(true)}
                    >
                        Seguir aquí
                    </Button>
                </div>
            </StatusNotice>
        );
    }

    return (
        <StatusNotice
            tone="warning"
            title={`Abre tus fotos en ${target} para descargarlas`}
            className={className}
        >
            <p>
                El navegador de {app} no guarda las fotos en tu celular. Ábrelas
                en {target}: tu orden pasa con ellas, sin iniciar sesión. El
                enlace vence en unos minutos; si vence, vuelve a esta página.
            </p>
            <div className="mt-3">
                <OpenElsewhere browser={browser} url={url} />
            </div>
        </StatusNotice>
    );
}

/**
 * Android: abre la página en Chrome. iPhone y lo demás: el menú de la app y
 * el botón para copiar el enlace, que se pega en Safari.
 */
function OpenElsewhere({
    browser,
    url,
    size = 'default',
}: {
    browser: InAppBrowser;
    url?: string;
    size?: 'default' | 'sm';
}) {
    const [copied, setCopied] = useState(false);
    const height = size === 'sm' ? 'h-11 sm:h-8' : 'h-11 sm:h-9';

    if (browser.os === 'android') {
        return (
            <Button
                className={height}
                onClick={() => {
                    window.location.href = chromeIntentUrl(
                        url ?? window.location.href,
                    );
                }}
            >
                <ExternalLink aria-hidden />
                Abrir en Chrome
            </Button>
        );
    }

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(url ?? window.location.href);
            setCopied(true);
        } catch {
            setCopied(false);
        }
    };

    return (
        <div className="grid gap-2">
            <p className="text-sm text-muted-foreground">
                Toca el menú <span aria-hidden>⋯</span> de {appName(browser)} y
                elige «Abrir en el navegador», o copia el enlace y pégalo en{' '}
                {systemBrowserName(browser)}.
            </p>
            <Button
                variant="outline"
                className={cn(height, 'justify-self-start bg-transparent')}
                onClick={() => void copy()}
            >
                {copied ? <Check aria-hidden /> : <Copy aria-hidden />}
                {copied ? 'Enlace copiado' : 'Copiar enlace'}
            </Button>
        </div>
    );
}

const subscribe = () => () => {};

function readDismissed(): boolean {
    try {
        return window.sessionStorage.getItem(DISMISSED_KEY) === '1';
    } catch {
        return false;
    }
}

function writeDismissed(): void {
    try {
        window.sessionStorage.setItem(DISMISSED_KEY, '1');
    } catch {
        // Sin almacenamiento, el aviso solo se cierra en esta página.
    }
}
