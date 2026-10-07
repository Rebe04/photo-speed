import { Minus, Plus, RotateCcw } from 'lucide-react';
import type {
    KeyboardEvent as ReactKeyboardEvent,
    PointerEvent as ReactPointerEvent,
    ReactNode,
} from 'react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

const MIN_SCALE = 1;
/** La versión para OCR tiene 1920 px: más allá de 4× solo se ven píxeles. */
const MAX_SCALE = 4;
/** Factor de los botones y del teclado. */
const STEP = 1.5;
/** Doble toque o doble clic: acerca a este nivel, o vuelve a la foto entera. */
const DOUBLE_TAP_SCALE = 2.5;

type View = { scale: number; x: number; y: number };
type Point = { x: number; y: number };

const initialView: View = { scale: 1, x: 0, y: 0 };

/** La foto nunca deja ver el fondo: el desplazamiento se limita a sus bordes. */
function clampView(element: HTMLElement | null, view: View): View {
    if (!element) {
        return view;
    }

    const { clientWidth: width, clientHeight: height } = element;
    const scale = Math.min(MAX_SCALE, Math.max(MIN_SCALE, view.scale));

    return {
        scale,
        x: Math.min(0, Math.max(width - width * scale, view.x)),
        y: Math.min(0, Math.max(height - height * scale, view.y)),
    };
}

/** Acerca o aleja dejando quieto el punto (en px del visor) que se señala. */
function zoomAt(
    element: HTMLElement | null,
    view: View,
    factor: number,
    point: Point,
): View {
    const scale = Math.min(MAX_SCALE, Math.max(MIN_SCALE, view.scale * factor));
    const ratio = scale / view.scale;

    return clampView(element, {
        scale,
        x: point.x - (point.x - view.x) * ratio,
        y: point.y - (point.y - view.y) * ratio,
    });
}

function localPoint(
    element: HTMLElement | null,
    clientX: number,
    clientY: number,
): Point {
    const rect = element?.getBoundingClientRect();

    return {
        x: clientX - (rect?.left ?? 0),
        y: clientY - (rect?.top ?? 0),
    };
}

function centerOf(element: HTMLElement | null): Point {
    return {
        x: (element?.clientWidth ?? 0) / 2,
        y: (element?.clientHeight ?? 0) / 2,
    };
}

/**
 * Lupa de la vista ampliada en la identificación de dorsales (tarea 1.11),
 * solo para el organizador y el admin: acercar y alejar con la rueda, el
 * pellizco, el doble toque, los botones o el teclado (+, −, 0 y flechas), y
 * arrastrar para moverse. `children` dibuja encima lo que acompaña a la
 * foto (los recuadros de los dorsales) y recibe la escala para que los
 * trazos no engorden al acercar.
 *
 * Solo se mueve `transform` (docs/BRAND.md §9.1). Los botones y el doble
 * toque llevan una transición corta; el arrastre, la rueda y el pellizco
 * siguen al dedo sin transición.
 */
export function BibPhotoZoom({
    src,
    alt,
    ratio,
    children,
}: {
    src: string;
    alt: string;
    /** Ancho entre alto de la foto. */
    ratio: number;
    children?: (scale: number) => ReactNode;
}) {
    const viewportRef = useRef<HTMLDivElement>(null);
    const [view, setView] = useState<View>(initialView);
    const [animated, setAnimated] = useState(false);
    const pointers = useRef(new Map<number, Point>());
    const pinch = useRef<{ distance: number; middle: Point } | null>(null);
    const press = useRef<{ time: number; point: Point; moved: boolean } | null>(
        null,
    );
    const lastTap = useRef<{ time: number; point: Point } | null>(null);

    // La rueda necesita un listener activo para poder cancelar el scroll.
    useEffect(() => {
        const element = viewportRef.current;

        if (!element) {
            return;
        }

        const onWheel = (event: WheelEvent) => {
            event.preventDefault();
            const point = localPoint(element, event.clientX, event.clientY);
            setAnimated(false);
            setView((current) =>
                zoomAt(
                    element,
                    current,
                    Math.exp(-event.deltaY * 0.0015),
                    point,
                ),
            );
        };

        // Si cambia el tamaño del visor, se vuelve a la foto entera.
        const observer = new ResizeObserver(() => setView(initialView));

        element.addEventListener('wheel', onWheel, { passive: false });
        observer.observe(element);

        return () => {
            element.removeEventListener('wheel', onWheel);
            observer.disconnect();
        };
    }, []);

    const zoomBy = (factor: number) => {
        const element = viewportRef.current;
        setAnimated(true);
        setView((current) =>
            zoomAt(element, current, factor, centerOf(element)),
        );
    };

    const reset = () => {
        setAnimated(true);
        setView(initialView);
    };

    const pinchState = () => {
        const [a, b] = [...pointers.current.values()];

        return {
            distance: Math.hypot(a.x - b.x, a.y - b.y),
            middle: localPoint(
                viewportRef.current,
                (a.x + b.x) / 2,
                (a.y + b.y) / 2,
            ),
        };
    };

    const onPointerDown = (event: ReactPointerEvent<HTMLDivElement>) => {
        event.currentTarget.setPointerCapture(event.pointerId);
        pointers.current.set(event.pointerId, {
            x: event.clientX,
            y: event.clientY,
        });
        setAnimated(false);

        if (pointers.current.size === 2) {
            pinch.current = pinchState();
            press.current = null;
        } else if (pointers.current.size === 1) {
            press.current = {
                time: event.timeStamp,
                point: { x: event.clientX, y: event.clientY },
                moved: false,
            };
        }
    };

    const onPointerMove = (event: ReactPointerEvent<HTMLDivElement>) => {
        const previous = pointers.current.get(event.pointerId);

        if (!previous) {
            return;
        }

        const element = viewportRef.current;
        pointers.current.set(event.pointerId, {
            x: event.clientX,
            y: event.clientY,
        });

        if (
            press.current &&
            Math.hypot(
                event.clientX - press.current.point.x,
                event.clientY - press.current.point.y,
            ) > 8
        ) {
            press.current.moved = true;
        }

        if (pointers.current.size >= 2 && pinch.current) {
            const before = pinch.current;
            const now = pinchState();
            pinch.current = now;
            setView((current) => {
                const zoomed = zoomAt(
                    element,
                    current,
                    now.distance / before.distance,
                    now.middle,
                );

                return clampView(element, {
                    ...zoomed,
                    x: zoomed.x + now.middle.x - before.middle.x,
                    y: zoomed.y + now.middle.y - before.middle.y,
                });
            });

            return;
        }

        const dx = event.clientX - previous.x;
        const dy = event.clientY - previous.y;
        setView((current) =>
            clampView(element, {
                ...current,
                x: current.x + dx,
                y: current.y + dy,
            }),
        );
    };

    const onPointerEnd = (event: ReactPointerEvent<HTMLDivElement>) => {
        if (!pointers.current.delete(event.pointerId)) {
            return;
        }

        if (pointers.current.size < 2) {
            pinch.current = null;
        }

        const tap = press.current;
        press.current = null;

        // Un toque corto y quieto; dos seguidos alternan entre acercar y la foto entera.
        if (
            event.type !== 'pointerup' ||
            !tap ||
            tap.moved ||
            event.timeStamp - tap.time > 300
        ) {
            return;
        }

        const previous = lastTap.current;

        if (
            previous &&
            event.timeStamp - previous.time < 350 &&
            Math.hypot(
                tap.point.x - previous.point.x,
                tap.point.y - previous.point.y,
            ) < 30
        ) {
            lastTap.current = null;
            const element = viewportRef.current;
            const point = localPoint(element, event.clientX, event.clientY);
            setAnimated(true);
            setView((current) =>
                current.scale > 1
                    ? initialView
                    : zoomAt(
                          element,
                          current,
                          DOUBLE_TAP_SCALE / current.scale,
                          point,
                      ),
            );

            return;
        }

        lastTap.current = { time: event.timeStamp, point: tap.point };
    };

    const onKeyDown = (event: ReactKeyboardEvent<HTMLDivElement>) => {
        const element = viewportRef.current;
        const panX = (element?.clientWidth ?? 0) * 0.1;
        const panY = (element?.clientHeight ?? 0) * 0.1;
        const pans: Partial<Record<string, Point>> = {
            ArrowLeft: { x: panX, y: 0 },
            ArrowRight: { x: -panX, y: 0 },
            ArrowUp: { x: 0, y: panY },
            ArrowDown: { x: 0, y: -panY },
        };

        if (event.key === '+' || event.key === '=') {
            zoomBy(STEP);
        } else if (event.key === '-') {
            zoomBy(1 / STEP);
        } else if (event.key === '0') {
            reset();
        } else if (pans[event.key]) {
            const pan = pans[event.key] as Point;
            setAnimated(true);
            setView((current) =>
                clampView(element, {
                    ...current,
                    x: current.x + pan.x,
                    y: current.y + pan.y,
                }),
            );
        } else {
            return;
        }

        event.preventDefault();
    };

    const zoomed = view.scale > 1.001;

    return (
        <div className="grid gap-3">
            <div
                ref={viewportRef}
                role="img"
                aria-label={`${alt}. Acerca y aleja con + y −, muévete con las flechas y vuelve a la foto entera con 0.`}
                tabIndex={0}
                onPointerDown={onPointerDown}
                onPointerMove={onPointerMove}
                onPointerUp={onPointerEnd}
                onPointerCancel={onPointerEnd}
                onKeyDown={onKeyDown}
                className={cn(
                    'relative w-full touch-none overflow-hidden rounded-sm bg-muted outline-none select-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                    zoomed
                        ? 'cursor-grab active:cursor-grabbing'
                        : 'cursor-zoom-in',
                )}
                style={{ aspectRatio: ratio }}
            >
                <div
                    className={cn(
                        'size-full origin-top-left',
                        animated &&
                            'transition-transform duration-(--motion-fast) ease-focus motion-reduce:transition-none',
                    )}
                    style={{
                        transform: `translate(${view.x}px, ${view.y}px) scale(${view.scale})`,
                    }}
                >
                    <img
                        src={src}
                        alt=""
                        draggable={false}
                        className="block size-full"
                    />
                    {children?.(view.scale)}
                </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-1">
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        onClick={() => zoomBy(1 / STEP)}
                        disabled={!zoomed}
                        aria-label="Alejar"
                        title="Alejar"
                        className="size-11 sm:size-9"
                    >
                        <Minus />
                    </Button>
                    <output
                        aria-live="polite"
                        className="w-14 text-center text-figure text-sm"
                    >
                        {Math.round(view.scale * 100)}%
                    </output>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        onClick={() => zoomBy(STEP)}
                        disabled={view.scale >= MAX_SCALE}
                        aria-label="Acercar"
                        title="Acercar"
                        className="size-11 sm:size-9"
                    >
                        <Plus />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={reset}
                        disabled={!zoomed}
                        className="h-11 sm:h-9"
                    >
                        <RotateCcw aria-hidden />
                        Foto entera
                    </Button>
                </div>
                <p className="text-xs text-muted-foreground">
                    Pellizca o usa la rueda para acercar; arrastra para moverte.
                    Doble toque para alternar.
                </p>
            </div>
        </div>
    );
}
