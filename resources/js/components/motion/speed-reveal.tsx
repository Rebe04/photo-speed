import { m, useInView, useReducedMotionConfig } from 'motion/react';
import { Fragment, useRef } from 'react';
import { adaptTransition, speedIn, transition } from '@/lib/motion';

/** Paso entre palabras y tope: el barrido completo nunca pasa de ~0,6 s. */
const WORD_STEP = 0.05;
const MAX_STAGGERED_WORDS = 6;

type SpeedRevealProps = {
    /** Solo el titular del hero (h1) y títulos de sección destacados (h2). */
    as?: 'h1' | 'h2';
    children: string;
    className?: string;
    /** Retraso inicial en segundos. */
    delay?: number;
    /**
     * `mount` (hero): animación CSS que arranca en el primer pintado, sin
     * esperar a que cargue JavaScript; el titular es lo primero que se ve.
     * `inView`: títulos de sección que se revelan al entrar en pantalla.
     */
    trigger?: 'mount' | 'inView';
};

function wordDelay(delay: number, index: number): number {
    return delay + Math.min(index, MAX_STAGGERED_WORDS) * WORD_STEP;
}

/**
 * «Barrido de velocidad»: las palabras entran desde la izquierda, inclinadas
 * y con un leve desenfoque, como un sujeto que cruza el encuadre. Con reduced
 * motion solo se funden.
 */
export function SpeedReveal({
    as: Tag = 'h2',
    children,
    className,
    delay = 0,
    trigger = 'mount',
}: SpeedRevealProps) {
    const words = children.split(' ');

    if (trigger === 'mount') {
        return (
            <Tag className={className}>
                {words.map((word, index) => (
                    <Fragment key={index}>
                        {index > 0 && ' '}
                        <span
                            className="inline-block animate-speed-in motion-reduce:animate-fade-in"
                            style={{
                                animationDelay: `${wordDelay(delay, index)}s`,
                            }}
                        >
                            {word}
                        </span>
                    </Fragment>
                ))}
            </Tag>
        );
    }

    return (
        <InViewReveal
            as={Tag}
            words={words}
            delay={delay}
            className={className}
        />
    );
}

type InViewRevealProps = {
    as: 'h1' | 'h2';
    words: string[];
    delay: number;
    className?: string;
};

function InViewReveal({ as: Tag, words, delay, className }: InViewRevealProps) {
    const reduced = useReducedMotionConfig();
    const ref = useRef<HTMLSpanElement>(null);
    const inView = useInView(ref, { once: true, amount: 0.6 });

    return (
        <Tag className={className}>
            <span ref={ref}>
                {words.map((word, index) => (
                    <Fragment key={index}>
                        {index > 0 && ' '}
                        <m.span
                            className="inline-block"
                            variants={speedIn}
                            initial="hidden"
                            animate={inView ? 'visible' : 'hidden'}
                            transition={adaptTransition(
                                reduced,
                                transition.focus,
                                wordDelay(delay, index),
                            )}
                        >
                            {word}
                        </m.span>
                    </Fragment>
                ))}
            </span>
        </Tag>
    );
}
