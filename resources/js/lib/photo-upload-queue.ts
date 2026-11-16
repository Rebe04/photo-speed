import {
    errorStatus,
    forbiddenMessage,
    postJson,
    putFile,
    validationMessage,
} from '@/lib/direct-upload';
import type { UploadTarget } from '@/lib/direct-upload';
import { photoKey, selectPhotos } from '@/lib/photo-files';
import type { SkippedCounts } from '@/lib/photo-files';

/**
 * Cola del subidor de fotos (docs/ESPECIFICACION.md §4.2). Por cada foto:
 * pide la URL prefirmada (por lotes, a medida que avanza), sube el archivo
 * directo al disco de medios y lo confirma. Sube unas pocas en paralelo y
 * reintenta sola los errores de red; lo que no se puede subir queda con su
 * motivo y un botón para reintentar.
 *
 * Vive fuera de React: la página la lee con useSyncExternalStore.
 */

export type UploadStatus =
    | 'queued'
    | 'uploading'
    | 'confirming'
    | 'done'
    | 'failed';

export type UploadItem = {
    id: number;
    name: string;
    size: number;
    status: UploadStatus;
    /** 0 a 100. */
    progress: number;
    /** Falló una vez y se está reintentando solo. */
    retrying: boolean;
    error: string | null;
};

export type UploadQueueSnapshot = {
    items: UploadItem[];
    /** Fotos del cupo usadas, según la última confirmación. */
    used: number;
};

export type UploadQueueOptions = {
    uploadUrlsUrl: string;
    confirmUrl: string;
    mimeTypes: string[];
    maxBytes: number;
    batchSize: number;
    /** null: sin límite. */
    maxPhotos: number | null;
    used: number;
    /** Nombre y peso de las fotos que ya están en el evento. */
    uploaded: { name: string; size: number }[];
};

type ConfirmResponse = {
    photo: { id: number; name: string; status: string };
    photosLeft: number | null;
};

/** Estado interno de cada foto, que no se muestra. */
type Job = {
    file: File;
    target: UploadTarget | null;
    signedAt: number;
    /** El archivo ya está en el disco: falta confirmarlo. */
    stored: boolean;
    attempts: number;
    running: boolean;
};

/** Subidas al mismo tiempo. Más no acelera una conexión de evento. */
const PARALLEL = 3;

/** URLs por pedido: pocas, para que no venzan mientras esperan su turno. */
const SIGN_CHUNK = PARALLEL * 4;

/** Las URLs valen 15 minutos (CreatePhotoUploads); se renuevan antes. */
const URL_TTL_MS = 13 * 60 * 1000;

/** Intentos automáticos por foto antes de pedir que la reintenten. */
const MAX_ATTEMPTS = 4;

const NETWORK_ERROR = 'Revisa tu conexión y reintenta.';
const SESSION_EXPIRED = 'Tu sesión expiró. Recarga la página para seguir.';

/** Un error que no se arregla reintentando. */
class FinalError extends Error {}

/** El servidor rechazó el lote: aplica a todo lo que falta por subir. */
class BatchRefused extends FinalError {}

/**
 * Cuánto esperar tras un 429: el `Retry-After` del servidor (en segundos),
 * entre 1 s y 1 minuto; 10 s si no lo trae.
 */
function retryAfterMs(error: unknown): number {
    const headers = (
        error as { response?: { headers?: Record<string, string> } }
    ).response?.headers;
    const seconds = Number(
        headers?.['retry-after'] ?? headers?.['Retry-After'],
    );

    return Number.isFinite(seconds) && seconds > 0
        ? Math.min(Math.max(seconds, 1), 60) * 1000
        : 10_000;
}

function wait(ms: number, signal: AbortSignal): Promise<void> {
    return new Promise((resolve) => {
        const timer = window.setTimeout(resolve, ms);
        signal.addEventListener(
            'abort',
            () => {
                window.clearTimeout(timer);
                resolve();
            },
            { once: true },
        );
    });
}

export class PhotoUploadQueue {
    private snapshot: UploadQueueSnapshot;
    private jobs: Job[] = [];
    private known: Set<string>;
    private listeners = new Set<() => void>();
    private active = 0;
    private signing: Promise<void> | null = null;
    private controller = new AbortController();

    constructor(private readonly options: UploadQueueOptions) {
        this.snapshot = { items: [], used: options.used };
        this.known = new Set(
            options.uploaded.map((photo) => photoKey(photo.name, photo.size)),
        );
    }

    subscribe = (listener: () => void): (() => void) => {
        this.listeners.add(listener);

        return () => this.listeners.delete(listener);
    };

    getSnapshot = (): UploadQueueSnapshot => this.snapshot;

    /** Agrega a la cola lo que se puede subir y dice qué se saltó. */
    add = (files: File[]): SkippedCounts => {
        const { maxPhotos } = this.options;
        const pending = this.snapshot.items.filter(
            (item) => item.status !== 'done' && item.status !== 'failed',
        ).length;
        const { accepted, skipped } = selectPhotos(files, {
            mimeTypes: this.options.mimeTypes,
            maxBytes: this.options.maxBytes,
            known: this.known,
            room:
                maxPhotos === null
                    ? null
                    : Math.max(0, maxPhotos - this.snapshot.used - pending),
        });

        if (accepted.length > 0) {
            const first = this.snapshot.items.length;
            const items = accepted.map((file, index): UploadItem => ({
                id: first + index,
                name: file.name,
                size: file.size,
                status: 'queued',
                progress: 0,
                retrying: false,
                error: null,
            }));

            accepted.forEach((file) => {
                this.known.add(photoKey(file.name, file.size));
                this.jobs.push({
                    file,
                    target: null,
                    signedAt: 0,
                    stored: false,
                    attempts: 0,
                    running: false,
                });
            });
            this.publish({ items: [...this.snapshot.items, ...items] });
            this.pump();
        }

        return skipped;
    };

    retry = (id: number): void => {
        this.requeue([id]);
    };

    retryAll = (): void => {
        this.requeue(
            this.snapshot.items
                .filter((item) => item.status === 'failed')
                .map((item) => item.id),
        );
    };

    /** Al montar la página (React puede montarla dos veces en desarrollo). */
    attach = (): void => {
        if (this.controller.signal.aborted) {
            this.controller = new AbortController();
            this.pump();
        }
    };

    /** Al salir de la página: corta las subidas en curso. */
    detach = (): void => {
        this.controller.abort();
    };

    private requeue(ids: number[]): void {
        const items = this.snapshot.items.slice();

        ids.forEach((id) => {
            if (items[id]?.status !== 'failed') {
                return;
            }

            // Una URL nueva: el archivo pudo quedar a medias o borrado.
            Object.assign(this.jobs[id], {
                target: null,
                stored: false,
                attempts: 0,
            });
            items[id] = {
                ...items[id],
                status: 'queued',
                progress: 0,
                retrying: false,
                error: null,
            };
        });

        this.publish({ items });
        this.pump();
    }

    private publish(changes: Partial<UploadQueueSnapshot>): void {
        this.snapshot = { ...this.snapshot, ...changes };
        this.listeners.forEach((listener) => listener());
    }

    private update(id: number, changes: Partial<UploadItem>): void {
        const items = this.snapshot.items.slice();
        items[id] = { ...items[id], ...changes };
        this.publish({ items });
    }

    private pump(): void {
        if (this.controller.signal.aborted) {
            return;
        }

        while (this.active < PARALLEL) {
            const next = this.snapshot.items.find(
                (item) =>
                    item.status === 'queued' && !this.jobs[item.id].running,
            );

            if (!next) {
                return;
            }

            this.active += 1;
            this.jobs[next.id].running = true;
            this.update(next.id, { status: 'uploading', progress: 0 });

            void this.run(next.id).finally(() => {
                this.jobs[next.id].running = false;
                this.active -= 1;
                this.pump();
            });
        }
    }

    private async run(id: number): Promise<void> {
        const job = this.jobs[id];
        const { signal } = this.controller;

        // Si un lote rechazado la dio por fallida mientras esperaba, se queda así.
        while (!signal.aborted && this.snapshot.items[id].status !== 'failed') {
            try {
                if (!job.stored) {
                    const target = await this.targetFor(id);
                    let progress = 0;

                    await putFile(
                        target,
                        job.file,
                        (percent) => {
                            // Una actualización por punto, no por evento.
                            if (percent !== progress) {
                                progress = percent;
                                this.update(id, { progress: percent });
                            }
                        },
                        signal,
                    );
                    job.stored = true;
                }

                this.update(id, { status: 'confirming', progress: 100 });
                await this.confirm(id);

                return;
            } catch (error) {
                if (signal.aborted) {
                    return;
                }

                if (error instanceof BatchRefused) {
                    this.failUnsigned(error.message);

                    return;
                }

                // Demasiados pedidos seguidos: espera lo que pide el
                // servidor y sigue, sin gastar un intento.
                if (errorStatus(error) === 429) {
                    this.update(id, { retrying: true });
                    await wait(retryAfterMs(error), signal);

                    continue;
                }

                const message = this.failure(error, job);

                if (message !== null) {
                    this.update(id, {
                        status: 'failed',
                        retrying: false,
                        error: message,
                    });

                    return;
                }

                job.attempts += 1;

                if (job.attempts >= MAX_ATTEMPTS) {
                    this.update(id, {
                        status: 'failed',
                        retrying: false,
                        error: NETWORK_ERROR,
                    });

                    return;
                }

                this.update(id, {
                    status: 'uploading',
                    progress: job.stored ? 100 : 0,
                    retrying: true,
                });
                // 1 s, 3 s, 9 s.
                await wait(1000 * 3 ** (job.attempts - 1), signal);
            }
        }
    }

    /**
     * Motivo final de un error, o null si se reintenta. Una URL vencida
     * (403 de Spaces) se renueva en el siguiente intento.
     */
    private failure(error: unknown, job: Job): string | null {
        if (error instanceof FinalError) {
            return error.message;
        }

        const status = errorStatus(error);

        if (status === 403 && !job.stored) {
            job.target = null;

            return null;
        }

        if (status === 401 || status === 419) {
            return SESSION_EXPIRED;
        }

        if (status === 0 || status === 429 || status >= 500) {
            return null;
        }

        return (
            validationMessage(error) ?? forbiddenMessage(error) ?? NETWORK_ERROR
        );
    }

    private async confirm(id: number): Promise<void> {
        const job = this.jobs[id];

        let response: ConfirmResponse;

        try {
            response = await postJson<ConfirmResponse>(
                this.options.confirmUrl,
                {
                    path: job.target?.path,
                    name: job.file.name,
                },
            );
        } catch (error) {
            // El servidor rechazó la foto (cupo, cierre) y borró el archivo.
            const message = validationMessage(error);

            if (message !== null) {
                throw new FinalError(message);
            }

            throw error;
        }

        const { maxPhotos } = this.options;

        this.publish({
            used:
                maxPhotos !== null && response.photosLeft !== null
                    ? maxPhotos - response.photosLeft
                    : this.snapshot.used + 1,
        });
        this.update(id, { status: 'done', progress: 100, retrying: false });
    }

    /** URL vigente para la foto; pide un lote si no la tiene. */
    private async targetFor(id: number): Promise<UploadTarget> {
        const job = this.jobs[id];

        for (;;) {
            if (job.target && Date.now() - job.signedAt < URL_TTL_MS) {
                return job.target;
            }

            if (this.signing) {
                // Otro lote en camino; puede traer la de esta foto.
                await this.signing;

                continue;
            }

            this.signing = this.sign(id).finally(() => {
                this.signing = null;
            });
            await this.signing;
        }
    }

    /** Pide URLs para esta foto y las siguientes de la cola que no tienen. */
    private async sign(id: number): Promise<void> {
        const now = Date.now();
        const ids = [
            id,
            ...this.snapshot.items
                .filter(
                    (item) =>
                        item.id !== id &&
                        item.status === 'queued' &&
                        !(
                            this.jobs[item.id].target &&
                            now - this.jobs[item.id].signedAt < URL_TTL_MS
                        ),
                )
                .map((item) => item.id),
        ].slice(0, Math.min(SIGN_CHUNK, this.options.batchSize));

        let uploads: UploadTarget[];

        try {
            ({ uploads } = await postJson<{ uploads: UploadTarget[] }>(
                this.options.uploadUrlsUrl,
                {
                    files: ids.map((jobId) => ({
                        name: this.jobs[jobId].file.name,
                        // Sin tipo se aceptó por extensión (selectPhotos).
                        content_type:
                            this.jobs[jobId].file.type || 'image/jpeg',
                        size: this.jobs[jobId].file.size,
                    })),
                },
            ));
        } catch (error) {
            // Subida cerrada, cupo lleno o ya no está aprobado.
            const message = validationMessage(error) ?? forbiddenMessage(error);

            if (message !== null) {
                throw new BatchRefused(message);
            }

            throw error;
        }

        uploads.forEach((target, index) => {
            Object.assign(this.jobs[ids[index]], { target, signedAt: now });
        });
    }

    /** Falla todo lo que espera URL: el servidor no recibe más fotos. */
    private failUnsigned(message: string): void {
        const items = this.snapshot.items.map((item) =>
            (item.status === 'queued' || item.status === 'uploading') &&
            !this.jobs[item.id].stored &&
            !this.jobs[item.id].target
                ? {
                      ...item,
                      status: 'failed' as const,
                      retrying: false,
                      error: message,
                  }
                : item,
        );

        this.publish({ items });
    }
}
