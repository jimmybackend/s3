import assert from 'node:assert/strict';
import { DocumentSearch } from '../text-editor/js/search.js';

const { literalMatches, scanDocument } = DocumentSearch;

const blocks = ['\uFEFFZoo\r\nEste texto salta: fó', 'rmula Árbol\r\nFÓRMULA fórmula1 \r\n', 'última línea\n'];
const whole = { whole: true, caseSensitive: false };
const doc = { page: { total: blocks.length, codificacion: 'UTF-8' } };
const sizes = blocks.map(block => Buffer.byteLength(block));
const read = async (_, index, signal) => {
    signal.throwIfAborted();
    return { contenido: blocks[index - 1], paginacion: {
        inicioByte: sizes.slice(0, index - 1).reduce((sum, size) => sum + size, 0), soloLectura: false
    } };
};
const call = (query, options = {}, limit = 500, signal = new AbortController().signal) =>
    scanDocument(doc, query, { ...whole, ...options }, { progress() {}, limit, signal, read });
const source = Buffer.from(blocks.join(''));
const result = await call('fórmula', { replacement: 'forma' });
assert.equal(result.results.length, 2);
assert.equal(result.results[0].crosses, true);
assert.equal(result.results[1].crosses, false);
for (const patch of result.results) {
    assert.equal(source.subarray(patch.inicioByte, patch.finByte).toString().toLowerCase(), 'fórmula');
    assert.equal(patch.texto, 'forma');
}
assert.equal((await call('árbol\nfórmula')).results.length, 1, 'LF query finds CRLF source');
assert.equal((await call('fórmula', { caseSensitive: true })).results.length, 1);
assert.equal((await call('fórmula', {}, 1)).truncated, true);
assert.equal((await call('última línea')).results.length, 1);
assert.equal((await call('zoo')).results[0].inicioByte, 3, 'Leading BOM is preserved');
assert.equal(literalMatches('árbol con árbol1', 'ÁRBOL', whole).length, 1);
const abort = new AbortController();
abort.abort();
await assert.rejects(call('fórmula', {}, 5, abort.signal), { name: 'AbortError' });
console.log('Búsqueda incremental, UTF-8 y CRLF, coincidencias entre bloques, rangos de reemplazo, límites y cancelación verificados.');
