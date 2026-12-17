// Standard single-volume ZIP only. Check the actual expansion before the Office parser sees it.
const endSignature = 0x06054b50;
const centralSignature = 0x02014b50;
const localSignature = 0x04034b50;
const decoder = new TextDecoder('utf-8', { fatal: true });

class OfficeArchive {
    static async inspect(bytes, limits) {
        const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
        const invalid = () => { throw new Error('El contenedor del documento está dañado o cifrado.'); };
        const oversized = () => { throw new Error('El documento supera el límite de expansión del visor.'); };
        let end = bytes.length - 22;
        const earliestEnd = Math.max(0, end - 65535);
        while (end >= earliestEnd && (view.getUint32(end, true) !== endSignature
            || end + 22 + view.getUint16(end + 20, true) !== bytes.length)) end--;
        if (end < earliestEnd) invalid();
        const count = view.getUint16(end + 10, true);
        const centralStart = view.getUint32(end + 16, true);
        if (view.getUint32(end + 4, true) !== 0 || view.getUint16(end + 8, true) !== count
            || centralStart + view.getUint32(end + 12, true) !== end) invalid();
        if (count > limits.entries) oversized();
        if (count === 0) invalid();

        const entries = new Map();
        let total = 0;
        let central = centralStart;
        for (let i = 0; i < count; i++) {
            if (central + 46 > end || view.getUint32(central, true) !== centralSignature) invalid();
            const flags = view.getUint16(central + 8, true);
            const method = view.getUint16(central + 10, true);
            const compressed = view.getUint32(central + 20, true);
            const expanded = view.getUint32(central + 24, true);
            const nameSize = view.getUint16(central + 28, true);
            const offset = view.getUint32(central + 42, true);
            const next = central + 46 + nameSize + view.getUint16(central + 30, true) + view.getUint16(central + 32, true);
            if (next > end || nameSize === 0 || view.getUint16(central + 34, true) !== 0
                || (flags & 0x2041) !== 0 || ![0, 8].includes(method) || offset + 30 > centralStart
                || view.getUint32(offset, true) !== localSignature
                || view.getUint16(offset + 6, true) !== flags || view.getUint16(offset + 8, true) !== method
                || view.getUint16(offset + 26, true) !== nameSize) invalid();
            const start = offset + 30 + nameSize + view.getUint16(offset + 28, true);
            if (start + compressed > centralStart) invalid();
            const name = decoder.decode(bytes.subarray(central + 46, central + 46 + nameSize));
            if (name !== decoder.decode(bytes.subarray(offset + 30, offset + 30 + nameSize))
                || /(^\/|\\|\x00|(?:^|\/)\.\.(?:\/|$))/.test(name) || entries.has(name)) invalid();
            total += expanded;
            if (total > limits.expanded) oversized();
            if (method === 0 && compressed !== expanded) invalid();
            entries.set(name, { offset, start, compressed, expanded, method });
            central = next;
        }
        if (central !== end) invalid();

        // Reject aliased/overlapping members, including repeated ranges with mismatched sizes.
        let previousEnd = 0;
        const sorted = [...entries.values()].sort((a, b) => a.offset - b.offset);
        for (const entry of sorted) {
            if (entry.offset < previousEnd) invalid();
            previousEnd = entry.start + entry.compressed;
        }
        for (const { start, compressed, expanded, method } of sorted) {
            if (method !== 8) continue;
            const compressedStream = new Blob([bytes.subarray(start, start + compressed)]).stream();
            const reader = compressedStream.pipeThrough(new DecompressionStream('deflate-raw')).getReader();
            let length = 0;
            try {
                while (true) {
                    const { done, value } = await reader.read();
                    if (done) break;
                    length += value.byteLength;
                    if (length > expanded) oversized();
                }
            } finally {
                await reader.cancel().catch(() => {});
            }
            if (length !== expanded) invalid();
        }
        if (entries.has('[Content_Types].xml')) {
            const formats = [
                ['word/document.xml', 'docx'], ['xl/workbook.xml', 'xlsx'], ['ppt/presentation.xml', 'pptx']
            ].filter(([part]) => entries.has(part));
            if (formats.length === 1) return formats[0][1];
        }
        const mime = entries.get('mimetype');
        if (mime?.method === 0 && mime.expanded <= 64 && entries.has('content.xml')) {
            const value = decoder.decode(bytes.subarray(mime.start, mime.start + mime.expanded));
            return new Map([
                ['application/vnd.oasis.opendocument.text', 'odt'],
                ['application/vnd.oasis.opendocument.spreadsheet', 'ods'],
                ['application/vnd.oasis.opendocument.presentation', 'odp']
            ]).get(value);
        }
        return undefined;
    }
}

export { OfficeArchive };
