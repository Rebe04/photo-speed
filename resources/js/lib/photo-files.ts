/**
 * Archivos que el fotógrafo suelta o elige en el subidor: se recorren las
 * carpetas y se separa lo que se sube de lo que se salta.
 */

/** Lo que el subidor salta al elegir archivos, y por qué. */
export type SkippedCounts = {
    /** No es JPEG (RAW, vídeo, archivos de la cámara). */
    notJpeg: number;
    tooLarge: number;
    /** Ya está en el evento o ya está en la cola. */
    alreadyUploaded: number;
    /** No cabe en lo que queda del cupo. */
    overQuota: number;
};

export const noneSkipped: SkippedCounts = {
    notJpeg: 0,
    tooLarge: 0,
    alreadyUploaded: 0,
    overQuota: 0,
};

/** Clave de una foto: nombre en la cámara y peso (dos cámaras repiten nombres). */
export function photoKey(name: string, size: number): string {
    return `${name}\u0000${size}`;
}

/** Algunos sistemas no ponen el tipo; se acepta por extensión. */
function isJpeg(file: File, mimeTypes: string[]): boolean {
    return file.type
        ? mimeTypes.includes(file.type)
        : /\.jpe?g$/i.test(file.name);
}

/**
 * Separa los archivos que se suben de los que se saltan. Se suben en orden
 * de nombre, como los numera la cámara, hasta llenar el cupo.
 *
 * @param room fotos que todavía caben; null sin límite.
 */
export function selectPhotos(
    files: File[],
    options: {
        mimeTypes: string[];
        maxBytes: number;
        known: Set<string>;
        room: number | null;
    },
): { accepted: File[]; skipped: SkippedCounts } {
    const skipped = { ...noneSkipped };
    const seen = new Set(options.known);
    const accepted: File[] = [];
    const sorted = [...files].sort((a, b) =>
        a.name.localeCompare(b.name, 'es', { numeric: true }),
    );

    for (const file of sorted) {
        const key = photoKey(file.name, file.size);

        if (!isJpeg(file, options.mimeTypes)) {
            skipped.notJpeg += 1;
        } else if (file.size > options.maxBytes) {
            skipped.tooLarge += 1;
        } else if (seen.has(key)) {
            skipped.alreadyUploaded += 1;
        } else if (options.room !== null && accepted.length >= options.room) {
            skipped.overQuota += 1;
        } else {
            seen.add(key);
            accepted.push(file);
        }
    }

    return { accepted, skipped };
}

function readEntries(
    reader: FileSystemDirectoryReader,
): Promise<FileSystemEntry[]> {
    return new Promise((resolve, reject) =>
        reader.readEntries(resolve, reject),
    );
}

function entryFile(entry: FileSystemFileEntry): Promise<File> {
    return new Promise((resolve, reject) => entry.file(resolve, reject));
}

async function entryFiles(entry: FileSystemEntry): Promise<File[]> {
    if (entry.isFile) {
        // Los archivos ocultos del sistema (.DS_Store, ._IMG_0001.JPG).
        return entry.name.startsWith('.')
            ? []
            : [await entryFile(entry as FileSystemFileEntry)];
    }

    if (!entry.isDirectory) {
        return [];
    }

    const reader = (entry as FileSystemDirectoryEntry).createReader();
    const files: File[] = [];

    // readEntries entrega las entradas por tandas (unas 100 en Chrome):
    // hay que llamarlo hasta que devuelva una vacía.
    for (;;) {
        const entries = await readEntries(reader);

        if (entries.length === 0) {
            return files;
        }

        for (const child of entries) {
            files.push(...(await entryFiles(child)));
        }
    }
}

/**
 * Archivos de lo que se soltó en el subidor, recorriendo las carpetas y sus
 * subcarpetas. Las entradas se leen antes de esperar nada: el navegador
 * vacía el DataTransfer al terminar el evento.
 */
export async function droppedFiles(transfer: DataTransfer): Promise<File[]> {
    const entries = Array.from(transfer.items)
        .filter((item) => item.kind === 'file')
        .map((item) => item.webkitGetAsEntry());

    if (entries.every((entry) => entry === null)) {
        return Array.from(transfer.files);
    }

    const files = await Promise.all(
        entries.map((entry) =>
            entry ? entryFiles(entry) : Promise.resolve([]),
        ),
    );

    return files.flat();
}
