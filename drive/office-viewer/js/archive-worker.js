import { inspectArchive } from './archive.js';

self.onmessage = async ({ data: { bytes, limits } }) => {
    try {
        const format = await inspectArchive(bytes, limits);
        self.postMessage({ bytes, format }, [bytes.buffer]);
    } catch {
        self.postMessage({ error: 'El contenedor está dañado, cifrado o supera el límite de expansión.' });
    }
};
