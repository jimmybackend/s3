export const MiB = 1024 * 1024;
export const byteLength = value => encoder.encode(value).length;
const encoder = new TextEncoder();

class EditorApi {
    static async request(url, options) {
        const response = await fetch(url, { cache: 'no-store', ...options });
        let result;
        try { result = await response.json(); } catch (_) {
            throw Object.assign(new Error('El servidor no devolvió una respuesta del editor.'), { status: response.status });
        }
        if (!response.ok || result.estado !== 'ok') {
            throw Object.assign(new Error(result.mensaje || result.error || 'Operación no disponible.'), { status: response.status });
        }
        return result.data ?? result;
    }

    static async readBlock(doc, block, signal) {
        const query = new URLSearchParams({ archivo: doc.key, bloque: String(block) });
        const page = doc.page;
        if (page) {
            query.set('etag', page.etag);
            query.set('version', page.versionId);
            query.set('bytesBloque', page.bytesBloque);
        }
        query.set('codificacion', doc.encoding === 'auto' ? (doc.detected || 'auto') : doc.encoding);
        const data = await EditorApi.request('../leer_texto.php?' + query, { signal });
        const info = data.paginacion;
        if (!info || info.bloque !== block || info.total < block || !Number.isSafeInteger(info.inicioByte)
            || !Number.isSafeInteger(info.finByte) || info.inicioByte < 0 || info.finByte < info.inicioByte
            || typeof data.contenido !== 'string' || !info.etag) throw new Error('El servidor devolvió un bloque incompleto.');
        return data;
    }

    static post(url, fields) {
        const body = new FormData();
        for (const [name, value] of Object.entries(fields)) body.set(name, value);
        return EditorApi.request('../' + url, {
            method: 'POST',
            headers: { 'X-Text-Editor-CSRF': document.body.dataset.csrf },
            body
        });
    }

    static saveDocument(doc, patches, destination = {}) {
        const json = JSON.stringify(patches);
        if (byteLength(json) > 4 * MiB || patches.length > 10000) throw new Error('El límite por guardado es de 4 MiB y 10 000 cambios.');
        return EditorApi.post('guardar_bloques_texto.php', {
            archivo: doc?.key || '', etag: doc?.page?.etag || '', version: doc?.page?.versionId || '',
            parches: json, ...destination
        });
    }

    static browse(route, page, folderPage, search, signal) {
        const query = new URLSearchParams({ accion: 'archivos', route, page, folder_page: folderPage, search });
        return EditorApi.request('api.php?' + query, { signal });
    }
}

export { EditorApi };
