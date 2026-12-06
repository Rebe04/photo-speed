import type { SettlementRunSummary } from '@/types';

/** «Corte automático», «Liquidar ahora: todos los eventos» o el del evento (1.43). */
export function settlementTitle(
    run: Pick<SettlementRunSummary, 'kind' | 'event'>,
): string {
    if (run.kind === 'scheduled') {
        return 'Corte automático';
    }

    return run.event
        ? `Liquidar ahora: ${run.event.name}`
        : 'Liquidar ahora: todos los eventos';
}

/** «3 liquidaciones · 1 persona esperó · 1 cancelada». */
export function settlementCounts(run: SettlementRunSummary): string {
    return [
        run.payouts === 0
            ? 'Nada que liquidar'
            : run.payouts === 1
              ? '1 liquidación'
              : `${run.payouts} liquidaciones`,
        run.waiting > 0 &&
            (run.waiting === 1
                ? '1 persona esperó'
                : `${run.waiting} personas esperaron`),
        run.cancelled > 0 &&
            (run.cancelled === 1
                ? '1 cancelada'
                : `${run.cancelled} canceladas`),
    ]
        .filter(Boolean)
        .join(' · ');
}
