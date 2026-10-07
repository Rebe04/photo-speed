import { http } from '@inertiajs/react';

/**
 * Subida directa al disco de medios (Spaces) con URL prefirmada: la usan la
 * portada del evento y el subidor de fotos. El servidor nunca recibe el
 * archivo, solo la confirmación.
 */

export type UploadTarget = {
    path: string;
    url: string;
    headers: Record<string, string | string[]>;
};

/** Error de una subida PUT; status 0 es un error de red. */
export class PutError extends Error {
    constructor(readonly status: number) {
        super(status === 0 ? 'PUT network error' : `PUT ${status}`);
    }
}

/** Sube el archivo directo al disco de medios con la URL prefirmada. */
export function putFile(
    target: UploadTarget,
    file: File,
    onProgress: (percent: number) => void,
    signal?: AbortSignal,
): Promise<void> {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('PUT', target.url);

        Object.entries(target.headers).forEach(([name, value]) => {
            // El navegador pone Host por su cuenta y no deja cambiarlo.
            if (name.toLowerCase() !== 'host') {
                xhr.setRequestHeader(
                    name,
                    Array.isArray(value) ? value.join(', ') : value,
                );
            }
        });

        xhr.upload.onprogress = (event) => {
            if (event.lengthComputable) {
                onProgress(Math.round((event.loaded / event.total) * 100));
            }
        };
        xhr.onload = () =>
            xhr.status >= 200 && xhr.status < 300
                ? resolve()
                : reject(new PutError(xhr.status));
        xhr.onerror = () => reject(new PutError(0));
        xhr.onabort = () => reject(new PutError(0));
        signal?.addEventListener('abort', () => xhr.abort(), { once: true });
        xhr.send(file);
    });
}

/** POST JSON al backend con el cliente de Inertia (lleva el token CSRF). */
export async function postJson<T>(url: string, data: unknown): Promise<T> {
    const response = await http.getClient().request({
        method: 'post',
        url,
        data,
        headers: { Accept: 'application/json' },
    });

    return JSON.parse(response.data) as T;
}

/** Código HTTP de un error del cliente de Inertia; 0 si no hubo respuesta. */
export function errorStatus(error: unknown): number {
    if (error instanceof PutError) {
        return error.status;
    }

    return (error as { response?: { status?: number } }).response?.status ?? 0;
}

/** Primer mensaje de un error de validación de Laravel (422), si lo hay. */
export function validationMessage(error: unknown): string | null {
    const response = (error as { response?: { status: number; data: unknown } })
        .response;

    if (response?.status !== 422) {
        return null;
    }

    try {
        const { errors } = (
            typeof response.data === 'string'
                ? JSON.parse(response.data)
                : response.data
        ) as { errors?: Record<string, string[]> };

        return Object.values(errors ?? {})[0]?.[0] ?? null;
    } catch {
        return null;
    }
}

/** Mensaje de un error 403 de Laravel (la política lo explica), si lo hay. */
export function forbiddenMessage(error: unknown): string | null {
    const response = (error as { response?: { status: number; data: unknown } })
        .response;

    if (response?.status !== 403) {
        return null;
    }

    try {
        const { message } = (
            typeof response.data === 'string'
                ? JSON.parse(response.data)
                : response.data
        ) as { message?: string };

        return message || null;
    } catch {
        return null;
    }
}
