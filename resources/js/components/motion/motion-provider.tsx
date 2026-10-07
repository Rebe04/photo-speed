import { LazyMotion, MotionConfig, domAnimation } from 'motion/react';
import type { ReactNode } from 'react';

/**
 * Carga solo las funciones de animación del DOM (domAnimation) en lugar del
 * paquete completo. `strict` hace fallar cualquier uso de `motion.*`: dentro
 * de la app se usa siempre `m.*`.
 *
 * `reducedMotion="user"` desactiva las animaciones de transform cuando el
 * sistema pide menos movimiento; los componentes de components/motion
 * además cambian a fundidos con useReducedMotion.
 */
export function MotionProvider({ children }: { children: ReactNode }) {
    return (
        <LazyMotion features={domAnimation} strict>
            <MotionConfig reducedMotion="user">{children}</MotionConfig>
        </LazyMotion>
    );
}
