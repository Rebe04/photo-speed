import { usePage } from '@inertiajs/react';
import {
    useCallback,
    useEffect,
    useImperativeHandle,
    useRef,
    useState,
} from 'react';
import type { Ref } from 'react';
import InputError from '@/components/input-error';
import { cn } from '@/lib/utils';

/** El campo que revisa App\Rules\Turnstile. */
export const TURNSTILE_FIELD = 'cf-turnstile-response';

const SCRIPT_URL =
    'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

type TurnstileOptions = {
    sitekey: string;
    action?: string;
    theme: 'auto' | 'light' | 'dark';
    language: string;
    appearance: 'always' | 'execute' | 'interaction-only';
    size: 'normal' | 'flexible' | 'compact';
    callback: (token: string) => void;
    'expired-callback': () => void;
    'error-callback': () => void;
    'before-interactive-callback': () => void;
    'after-interactive-callback': () => void;
};

type TurnstileApi = {
    render: (
        container: HTMLElement,
        options: TurnstileOptions,
    ) => string | undefined;
    reset: (widgetId: string) => void;
    remove: (widgetId: string) => void;
};

declare global {
    interface Window {
        turnstile?: TurnstileApi;
    }
}

let loading: Promise<TurnstileApi> | null = null;

/** Carga el script de Cloudflare una sola vez para toda la app. */
function loadTurnstile(): Promise<TurnstileApi> {
    if (window.turnstile) {
        return Promise.resolve(window.turnstile);
    }

    loading ??= new Promise<TurnstileApi>((resolve, reject) => {
        const script = document.createElement('script');
        script.src = SCRIPT_URL;
        script.async = true;
        script.onload = () =>
            window.turnstile
                ? resolve(window.turnstile)
                : reject(new Error('Turnstile did not load.'));
        script.onerror = () => {
            // Para intentarlo de nuevo en la próxima página.
            loading = null;
            script.remove();
            reject(new Error('Turnstile did not load.'));
        };
        document.head.appendChild(script);
    });

    return loading;
}

export type TurnstileHandle = {
    /** Pide un token nuevo: cada uno sirve para un solo envío. */
    reset: () => void;
    /**
     * El token, apenas Cloudflare lo entregue: en el celular la revisión
     * invisible tarda unos segundos, y un envío inmediato saldría sin él.
     * Vacío si no llega en TOKEN_WAIT_MS (el servidor pide intentarlo de
     * nuevo) o si no hay llave.
     */
    token: () => Promise<string>;
};

/** Lo que se espera el token antes de enviar sin él. */
const TOKEN_WAIT_MS = 15_000;

/**
 * Protección contra bots de Cloudflare Turnstile (tarea 1.22). Casi nadie la
 * ve: solo aparece si Cloudflare necesita que la persona confirme. Dentro de
 * un `<Form>` deja el token en el campo `cf-turnstile-response`; fuera de él,
 * lo entrega en `onToken`. Después de cada envío hay que llamar a `reset()`.
 * Va justo antes del botón, sin espacio entre los dos: el espacio lo pone el
 * widget cuando aparece. Sin la llave (`turnstileSiteKey` en null) no
 * muestra nada.
 */
export function Turnstile({
    ref,
    action,
    onToken,
    className,
}: {
    ref?: Ref<TurnstileHandle>;
    /** Nombre del formulario en las estadísticas de Cloudflare. */
    action?: string;
    onToken?: (token: string) => void;
    className?: string;
}) {
    const { turnstileSiteKey: siteKey, errors } = usePage().props;
    const error = errors?.[TURNSTILE_FIELD];
    const container = useRef<HTMLDivElement>(null);
    const widget = useRef<string | null>(null);
    const tokenListener = useRef(onToken);
    // El token vigente y quienes lo esperan (token() antes de que llegue).
    const current = useRef('');
    const waiting = useRef<((token: string) => void)[]>([]);
    // Solo ocupa lugar cuando Cloudflare le pide algo a la persona.
    const [interactive, setInteractive] = useState(false);

    useEffect(() => {
        tokenListener.current = onToken;
    });

    const receive = useCallback((token: string) => {
        current.current = token;
        tokenListener.current?.(token);

        if (token !== '') {
            waiting.current.splice(0).forEach((resolve) => resolve(token));
        }
    }, []);

    useImperativeHandle(
        ref,
        () => ({
            reset: () => {
                receive('');
                setInteractive(false);

                if (widget.current !== null) {
                    window.turnstile?.reset(widget.current);
                }
            },
            token: () => {
                if (!siteKey || current.current !== '') {
                    return Promise.resolve(current.current);
                }

                return new Promise<string>((resolve) => {
                    waiting.current.push(resolve);
                    window.setTimeout(() => {
                        waiting.current = waiting.current.filter(
                            (waiter) => waiter !== resolve,
                        );
                        resolve(current.current);
                    }, TOKEN_WAIT_MS);
                });
            },
        }),
        [siteKey, receive],
    );

    useEffect(() => {
        const element = container.current;

        if (!siteKey || !element) {
            return;
        }

        let cancelled = false;

        loadTurnstile()
            .then((turnstile) => {
                if (cancelled) {
                    return;
                }

                widget.current =
                    turnstile.render(element, {
                        sitekey: siteKey,
                        ...(action ? { action } : {}),
                        theme: 'auto',
                        language: 'es',
                        appearance: 'interaction-only',
                        size: 'flexible',
                        callback: (token) => receive(token),
                        'expired-callback': () => receive(''),
                        'error-callback': () => receive(''),
                        'before-interactive-callback': () =>
                            setInteractive(true),
                        'after-interactive-callback': () =>
                            setInteractive(false),
                    }) ?? null;
            })
            .catch(() => {
                // Sin el script no hay token: el servidor pide intentarlo de nuevo.
            });

        return () => {
            cancelled = true;

            if (widget.current !== null) {
                window.turnstile?.remove(widget.current);
                widget.current = null;
            }
        };
    }, [siteKey, action, receive]);

    if (!siteKey) {
        return null;
    }

    return (
        <div className={className}>
            <div ref={container} className={cn(interactive && 'mb-3')} />
            <InputError message={error} role="alert" className="mb-3" />
        </div>
    );
}
