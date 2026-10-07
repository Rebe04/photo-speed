import { useEffect, useState, useSyncExternalStore } from 'react';
import { PhotoUploadQueue } from '@/lib/photo-upload-queue';
import type { UploadQueueOptions } from '@/lib/photo-upload-queue';

/**
 * Cola del subidor de fotos para una página. Las opciones se leen al montar;
 * al salir de la página se cortan las subidas en curso.
 */
export function usePhotoUploadQueue(options: UploadQueueOptions) {
    const [queue] = useState(() => new PhotoUploadQueue(options));
    const snapshot = useSyncExternalStore(queue.subscribe, queue.getSnapshot);

    useEffect(() => {
        queue.attach();

        return queue.detach;
    }, [queue]);

    return {
        ...snapshot,
        add: queue.add,
        retry: queue.retry,
        retryAll: queue.retryAll,
    };
}
