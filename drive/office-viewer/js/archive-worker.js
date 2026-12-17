import { OfficeArchive } from './archive.js';

class OfficeArchiveWorker {
    async inspect({ data: { bytes, limits } }) {
        try {
            const format = await OfficeArchive.inspect(bytes, limits);
            self.postMessage({ bytes, format }, [bytes.buffer]);
        } catch {
            self.postMessage({ error: 'El contenedor está dañado, cifrado o supera el límite de expansión.' });
        }
    }
}

self.addEventListener('message', event => new OfficeArchiveWorker().inspect(event));
