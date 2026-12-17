import { EditorApi, MiB, byteLength } from './api.js';

const word = /[\p{L}\p{N}\p{M}_]/u;
const escapeLiteral = value => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const before = (text, index) => text.slice(Math.max(0, index - 2), index).match(/.$/su)?.[0] || '';
const after = (text, index) => text.slice(index, index + 2).match(/^./su)?.[0] || '';
export const normalizeLines = text => text.replace(/\r\n?/g, '\n');

class DocumentSearch {
    static literalPattern(query, caseSensitive, rawLines) {
        const source = rawLines
            ? normalizeLines(query).split('\n').map(escapeLiteral).join('(?:\\r\\n|\\r|\\n)')
            : escapeLiteral(query);
        return new RegExp(source, caseSensitive ? 'gu' : 'giu');
    }

    static literalMatches(text, query, options, limit = 1000) {
        const results = [];
        for (const match of text.matchAll(DocumentSearch.literalPattern(query, options.caseSensitive, false))) {
            const start = match.index;
            const end = start + match[0].length;
            if (!options.whole || !word.test(before(text, start)) && !word.test(after(text, end))) results.push({ start, end });
            if (results.length >= limit) break;
        }
        return results;
    }

    static async scanDocument(doc, query, options, { limit, signal, progress, read = EditorApi.readBlock }) {
        if (!query || query.length > 512 || options.regex) throw new Error('La búsqueda global requiere texto literal de hasta 512 caracteres.');
        if (!doc.page || doc.page.codificacion !== 'UTF-8') throw new Error('La búsqueda global requiere una vista UTF-8.');
        const results = [];
        const expression = DocumentSearch.literalPattern(query, options.caseSensitive, true);
        let current = await read(doc, 1, signal);
        let previousCharacter = '';
        let nextOffset = 0;
        const total = doc.page.total;
        for (let block = 1; block <= total; block++) {
            signal.throwIfAborted();
            const next = block < total ? await read(doc, block + 1, signal) : null;
            if (current.paginacion.soloLectura || next?.paginacion.soloLectura) {
                throw new Error('La búsqueda global se detuvo. Se encontraron bytes que no se pueden interpretar con seguridad en UTF-8.');
            }
            const raw = current.contenido;
            const tail = next?.contenido.slice(0, query.length * 2 + 4) || '';
            const windowText = raw + tail;
            let measuredIndex = 0;
            let measuredBytes = current.paginacion.inicioByte;
            const offset = index => {
                measuredBytes += byteLength(windowText.slice(measuredIndex, index));
                measuredIndex = index;
                return measuredBytes;
            };
            const newline = options.replacement === undefined ? '' : raw.match(/\r\n|\r|\n/)?.[0] || '\n';
            expression.lastIndex = Math.max(nextOffset, block === 1 && raw.startsWith('\uFEFF') ? 1 : 0);
            nextOffset = 0;
            let match;
            while ((match = expression.exec(windowText)) && match.index < raw.length) {
                const start = match.index;
                const end = expression.lastIndex;
                if (options.whole && (word.test(start === 0 ? previousCharacter : before(windowText, start))
                    || word.test(after(windowText, end)))) {
                    expression.lastIndex = start + after(windowText, start).length;
                    continue;
                }
                if (end > raw.length) nextOffset = end - raw.length;
                const result = { block, start, end: Math.min(end, raw.length), crosses: end > raw.length,
                    inicioByte: offset(start), finByte: offset(end) };
                if (options.replacement !== undefined) result.texto = normalizeLines(options.replacement).replace(/\n/g, newline);
                results.push(result);
                if (results.length >= limit) return { results, truncated: true };
            }
            previousCharacter = before(raw, raw.length) || previousCharacter;
            current = next;
            progress(block, total);
        }
        return { results, truncated: false };
    }

    static regexMatches(text, pattern, options, signal) {
        if (pattern.length > 256 || byteLength(text) > MiB / 4) {
            throw new Error('Las expresiones regulares se limitan a 256 caracteres de patrón y 256 KiB de texto por bloque.');
        }
        return new Promise((resolve, reject) => {
            signal.throwIfAborted();
            const worker = new Worker(new URL('./search-worker.js', import.meta.url));
            const finish = (error, results) => {
                clearTimeout(timer);
                signal.removeEventListener('abort', canceled);
                worker.terminate();
                if (error) reject(error);
                else resolve(results);
            };
            const canceled = () => finish(signal.reason);
            const timer = setTimeout(() => finish(new Error('La expresión regular superó el tiempo permitido.')), 750);
            signal.addEventListener('abort', canceled, { once: true });
            worker.onmessage = ({ data }) => finish(data.error ? new Error(data.error) : null, data.results);
            worker.onerror = () => finish(new Error('No se pudo iniciar el análisis de la expresión regular.'));
            worker.postMessage({ text, pattern, caseSensitive: options.caseSensitive });
        });
    }

    static async findLine(doc, line, signal, progress) {
        let first = 1;
        for (let block = 1; block <= doc.page.total; block++) {
            const data = await EditorApi.readBlock(doc, block, signal);
            let count = 0;
            for (const newline of data.contenido.matchAll(/\r\n|\r|\n/g)) count++;
            // A line that continues through a block boundary starts in the previous block.
            const endsAtSeam = block < doc.page.total && /[\r\n]$/.test(data.contenido);
            if (line <= first + count - Number(endsAtSeam)) return { block, local: line - first + 1 };
            first += count;
            progress(block, doc.page.total);
        }
        throw new Error('La línea está fuera del documento.');
    }
}

export { DocumentSearch };
