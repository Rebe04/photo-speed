import type {
    BezierDefinition,
    TargetAndTransition,
    Transition,
    Variants,
} from 'motion/react';

/**
 * Sistema de movimiento de PhotoSpeed: el movimiento imita a la cámara.
 * Rápido y preciso como un obturador; cada animación guía la mirada,
 * confirma una acción o conecta dos pantallas. Guía completa: docs/BRAND.md §9.
 *
 * Solo se animan transform, opacity y filter. Las curvas tienen su par en CSS
 * (--ease-* en resources/css/app.css) para las transiciones sin JavaScript.
 */

/** Duraciones en segundos (Motion trabaja en segundos). */
export const duration = {
    /** Respuesta inmediata: hover, press, cierre del obturador. */
    instant: 0.12,
    /** Cambios de estado y entradas pequeñas. */
    fast: 0.2,
    /** Entradas de contenido: enfoque de una foto, títulos. */
    normal: 0.32,
    /** Solo para momentos de marca: foto del hero, confirmación de compra. */
    reveal: 0.6,
} as const;

export const ease = {
    /** In-out marcado: abrir o cerrar el obturador. */
    shutter: [0.7, 0, 0.3, 1],
    /** Expo-out: llega rápido y asienta suave. Es la curva de entrada por defecto. */
    focus: [0.16, 1, 0.3, 1],
    /** Acelera al salir: lo que se va no compite con lo que llega. */
    exit: [0.4, 0, 1, 1],
} as const satisfies Record<string, BezierDefinition>;

export const spring = {
    /** Sin rebote: corchetes de enfoque, controles, elementos que encajan. */
    precise: { type: 'spring', visualDuration: duration.fast, bounce: 0 },
    /** Sin rebote, más largo: hojas, paneles, elementos grandes. */
    smooth: { type: 'spring', visualDuration: duration.normal, bounce: 0 },
    /** Rebote mínimo: cifras que ruedan y confirmaciones. Nunca más de 0.15. */
    settle: { type: 'spring', visualDuration: duration.normal, bounce: 0.12 },
} as const satisfies Record<string, Transition>;

/** En grillas grandes solo se animan los primeros elementos (los visibles al cargar). */
export const MAX_ANIMATED_ITEMS = 12;

/** Paso entre elementos escalonados. Con MAX_ANIMATED_ITEMS, la última entrada empieza a los 0,44 s. */
export const STAGGER_STEP = 0.04;

export function shouldAnimateItem(
    index: number,
    max: number = MAX_ANIMATED_ITEMS,
): boolean {
    return index < max;
}

export function staggerDelay(
    index: number,
    step: number = STAGGER_STEP,
    max: number = MAX_ANIMATED_ITEMS,
): number {
    return Math.min(index, max - 1) * step;
}

/** Transiciones con nombre. Se pasan por la prop `transition`, no dentro de las variantes. */
export const transition = {
    /** Entradas de contenido («Enfoque», «Barrido de velocidad»). */
    focus: { duration: duration.normal, ease: ease.focus },
    /** Momentos de marca: foto del hero, foto ampliada. */
    reveal: { duration: duration.reveal, ease: ease.focus },
    /** Fundidos y cambios de estado. */
    fade: { duration: duration.fast, ease: ease.focus },
    /** Salidas. */
    exit: { duration: duration.instant, ease: ease.exit },
} as const satisfies Record<string, Transition>;

/**
 * Adapta una transición a la preferencia de movimiento reducido: transform y
 * filter saltan a su valor final y solo la opacidad se funde.
 *
 * Las variantes son las mismas con y sin reduced motion; solo cambia la
 * transición. Así el HTML del servidor (SSR, donde no se conoce la
 * preferencia) coincide con el del cliente y nada queda a medio animar.
 */
export function adaptTransition(
    reduced: boolean | null,
    full: Transition,
    delay: number = 0,
): Transition {
    if (reduced) {
        return {
            default: { duration: 0, delay },
            opacity: { ...transition.fade, delay },
        };
    }

    return { ...full, delay };
}

/** Fundido simple. */
export const fade = {
    hidden: { opacity: 0 },
    visible: { opacity: 1 },
    exit: { opacity: 0 },
} satisfies Variants;

/** «Enfoque»: de desenfocado y levemente ampliado a nítido. */
export const focusIn = {
    hidden: { opacity: 0, scale: 1.04, filter: 'blur(10px)' },
    visible: { opacity: 1, scale: 1, filter: 'blur(0px)' },
} satisfies Variants;

/** «Barrido de velocidad»: entra desde la izquierda, inclinado y con estela. */
export const speedIn = {
    hidden: { opacity: 0, x: '-0.5em', skewX: -10, filter: 'blur(6px)' },
    visible: { opacity: 1, x: 0, skewX: 0, filter: 'blur(0px)' },
} satisfies Variants;

/*
 * Movimientos de interfaz (docs/BRAND.md §9.5). Reutilizan las duraciones y
 * curvas de arriba; no agregan valores nuevos.
 */

/** Pulso de confirmación (contador del carrito): sube 15 % y vuelve. */
export const pulse: TargetAndTransition = {
    scale: [1, 1.15, 1],
    transition: { duration: duration.normal, ease: ease.focus },
};

/**
 * Parallax del hero: la foto se amplía 1 + PARALLAX_SHIFT y recorre esa misma
 * fracción de su alto (de −2 % a +2 %), así nunca deja ver bordes vacíos.
 */
export const PARALLAX_SHIFT = 0.04;

/** Entrada escalonada al hacer scroll (tarjetas, grillas): sube 12 px y aparece. */
export const rise = {
    hidden: { opacity: 0, y: 12 },
    visible: { opacity: 1, y: 0 },
} satisfies Variants;

/** Umbrales del visor en móvil: deslizar entre fotos y hacia abajo para cerrar. */
export const SWIPE = {
    /** Fracción del ancho que hay que arrastrar para pasar de foto. */
    distance: 0.2,
    /** Velocidad (px/s) que pasa de foto aunque la distancia sea corta (inercia). */
    velocity: 500,
    /** Distancia (px) hacia abajo que cierra el visor. */
    dismissDistance: 120,
    dismissVelocity: 600,
} as const;

/**
 * Hojas del obturador: `closed` cubre, `open` descubre. Son decorativas: con
 * reduced motion se ocultan por CSS (motion-reduce:hidden).
 */
export const shutterBlade = {
    closed: {
        scaleY: 1,
        transition: { duration: duration.instant, ease: ease.shutter },
    },
    open: {
        scaleY: 0,
        transition: {
            duration: duration.fast,
            ease: ease.shutter,
            delay: 0.04,
        },
    },
} satisfies Variants;
