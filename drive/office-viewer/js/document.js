const zipExtensions = new Set(['docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp']);
const textFormats = new Map([['csv', 'csv'], ['tsv', 'csv'], ['txt', 'text'], ['md', 'text'], ['markdown', 'text']]);
const imageMimes = new Map([
    ['png', 'image/png'], ['jpg', 'image/jpeg'], ['jpeg', 'image/jpeg'], ['gif', 'image/gif'],
    ['webp', 'image/webp'], ['bmp', 'image/bmp'], ['svg', 'image/svg+xml']
]);

class OfficeDocument {
    constructor(limits) {
        this.limits = limits;
    }

    async readBytes(response) {
        const maxBytes = this.limits.bytes;
        const length = Number(response.headers.get('Content-Length'));
        if (!response.body || !Number.isSafeInteger(length) || length < 1 || length > maxBytes) {
            await response.body?.cancel();
            throw new Error('El tamaño del documento está vacío o supera el límite de vista previa.');
        }
        const reader = response.body.getReader();
        const bytes = new Uint8Array(length);
        let offset = 0;
        try {
            while (true) {
                const { done, value } = await reader.read();
                if (done) break;
                if (offset + value.length > length) throw new Error('Tamaño del documento no verificable.');
                bytes.set(value, offset);
                offset += value.length;
            }
            if (offset !== length) throw new Error('La descarga del documento quedó incompleta.');
        } finally {
            await reader.cancel().catch(() => {});
        }
        return bytes;
    }

    inspectZip(bytes, signal) {
        const limits = this.limits;
        signal.throwIfAborted();
        return new Promise((resolve, reject) => {
            const worker = new Worker(new URL('../worker.php?engine=archive', import.meta.url), { type: 'module' });
            const finish = (error, result) => {
                signal.removeEventListener('abort', cancel);
                worker.terminate();
                if (error) reject(error);
                else resolve(result);
            };
            const cancel = () => finish(signal.reason);
            signal.addEventListener('abort', cancel, { once: true });
            worker.onmessage = ({ data }) => finish(data.error ? new Error(data.error) : null, data);
            worker.onerror = () => finish(new Error('No se pudo verificar el contenedor en este navegador.'));
            worker.postMessage({ bytes, limits }, [bytes.buffer]);
        });
    }

    async checkImageSize(bytes, mime, signal) {
        const url = URL.createObjectURL(new Blob([bytes], { type: mime }));
        const img = new Image();
        try {
            await new Promise((resolve, reject) => {
                signal.throwIfAborted();
                const cancel = () => reject(signal.reason);
                const finish = error => {
                    signal.removeEventListener('abort', cancel);
                    if (error) reject(error);
                    else resolve();
                };
                img.onload = () => finish();
                img.onerror = () => finish(new Error('El navegador no pudo decodificar esta imagen.'));
                signal.addEventListener('abort', cancel, { once: true });
                img.src = url;
            });
            if (img.naturalWidth * img.naturalHeight > this.limits.pixels) {
                throw new Error('La resolución de la imagen supera el límite del visor.');
            }
        } finally {
            img.removeAttribute('src');
            URL.revokeObjectURL(url);
        }
    }

    async check({ bytes, name, mime, formats, shrimp, sniffImage, signal }) {
        const ext = name.split('.').pop()?.toLowerCase();
        const invalid = () => { throw new Error('El contenido y los metadatos no corresponden a un formato compatible.'); };
        const allowed = Object.hasOwn(formats, ext) && formats[ext];
        if (!allowed || (mime && !['application/octet-stream', 'binary/octet-stream', 'application/zip'].includes(mime)
            && !allowed.includes(mime))) invalid();
        if (mime === 'application/zip' && !zipExtensions.has(ext)) invalid();

        let format = shrimp.sniffFormat(bytes);
        if (zipExtensions.has(ext)) {
            if (format !== 'zip') invalid();
            const result = await this.inspectZip(bytes, signal);
            if (result.format !== ext) invalid();
            return result;
        }
        if (imageMimes.has(ext)) {
            const expected = imageMimes.get(ext);
            if (format !== 'image' || sniffImage(bytes) !== expected) invalid();
            await this.checkImageSize(bytes, expected, signal);
        } else if (textFormats.has(ext)) {
            let text;
            const encoding = bytes[0] === 255 && bytes[1] === 254 ? 'utf-16le'
                : bytes[0] === 254 && bytes[1] === 255 ? 'utf-16be' : 'utf-8';
            try {
                text = new TextDecoder(encoding, { fatal: true }).decode(bytes);
            } catch {
                throw new Error('El archivo de texto requiere UTF-8 o UTF-16 con BOM.');
            }
            if (/[\x00-\x08\x0b\x0c\x0e-\x1f]/.test(text) || !['text', 'csv', 'unknown'].includes(format)) invalid();
            if (encoding !== 'utf-8') bytes = new TextEncoder().encode(text);
            format = textFormats.get(ext);
        } else if (format !== ext) invalid();
        return { bytes, format };
    }
}

export { OfficeDocument };
