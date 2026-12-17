/* Pieces refer to the original UTF-8 bytes or to new text. Monaco edits use LF and UTF-16. */
class EditorRangeDraft {
    constructor(raw, start) {
        this.start = start;
        this.newline = raw.match(/\r\n|\r|\n/)?.[0] || '\n';
        this.encoder = new TextEncoder();
        if (start === 0 && raw.startsWith('\uFEFF')) {
            raw = raw.slice(1);
            this.start += 3;
        }
        this.pieces = [];
        let offset = this.start;
        for (let from = 0; from < raw.length;) {
            let end = Math.min(raw.length, from + 8192);
            if ((raw[end - 1] === '\r' && raw[end] === '\n') || /[\uDC00-\uDFFF]/.test(raw[end] || '')) end++;
            const piece = this.piece(raw.slice(from, end), offset);
            this.pieces.push(piece);
            offset += piece.bytes;
            from = end;
        }
        this.end = offset;
    }

    piece(raw, start = null) {
        return { raw, start, bytes: this.encoder.encode(raw).length, length: raw.replace(/\r\n/g, '\n').length };
    }

    text() {
        return this.pieces.map(piece => piece.raw.replace(/\r\n?/g, '\n')).join('');
    }

    split(offset) {
        for (let i = 0; i < this.pieces.length; i++) {
            const piece = this.pieces[i];
            if (offset === 0) return i;
            if (offset >= piece.length) {
                offset -= piece.length;
                continue;
            }
            let rawOffset = 0;
            for (let unit = 0; unit < offset; unit++) {
                if (piece.raw[rawOffset] === '\r' && piece.raw[rawOffset + 1] === '\n') rawOffset++;
                rawOffset++;
            }
            if (/[\uDC00-\uDFFF]/.test(piece.raw[rawOffset])) throw new Error('La selección divide un carácter Unicode.');
            const first = this.piece(piece.raw.slice(0, rawOffset), piece.start);
            const second = this.piece(piece.raw.slice(rawOffset), piece.start === null ? null : piece.start + first.bytes);
            this.pieces.splice(i, 1, first, second);
            return i + 1;
        }
        if (offset === 0) return this.pieces.length;
        throw new Error('El cambio está fuera del bloque.');
    }

    apply(changes, preserveNewlines = false) {
        for (const change of [...changes].sort((left, right) => right.rangeOffset - left.rangeOffset)) {
            const first = this.split(change.rangeOffset);
            const last = this.split(change.rangeOffset + change.rangeLength);
            if (/[\uD800-\uDFFF]/u.test(change.text)) throw new Error('El texto contiene un carácter Unicode incompleto.');
            const insert = preserveNewlines ? change.text : change.text.replace(/\r\n?|\n/g, this.newline);
            this.pieces.splice(first, last - first, ...(insert ? [this.piece(insert)] : []));
        }
    }

    restore(patches) {
        if (!patches.length) return;
        const decoder = new TextDecoder('utf-8', { fatal: true, ignoreBOM: true });
        let index = 0;
        let units = 0;
        let encoded = null;
        const offset = byte => {
            if (byte < this.start || byte > this.end) throw new Error('El borrador está fuera del bloque.');
            while (index < this.pieces.length) {
                const piece = this.pieces[index];
                if (byte <= piece.start + piece.bytes) {
                    encoded ??= this.encoder.encode(piece.raw);
                    const size = byte - piece.start;
                    if (encoded[size - 1] === 13 && encoded[size] === 10) {
                        throw new Error('El borrador divide un salto de línea CRLF.');
                    }
                    const prefix = decoder.decode(encoded.subarray(0, size));
                    return units + prefix.replace(/\r\n?/g, '\n').length;
                }
                units += piece.length;
                index++;
                encoded = null;
            }
            return units;
        };
        this.apply(patches.map(patch => {
            const start = offset(patch.inicioByte);
            return { rangeOffset: start, rangeLength: offset(patch.finByte) - start, text: patch.texto };
        }), true);
    }

    patches() {
        const patches = [];
        let cursor = this.start;
        let inserted = '';
        for (const piece of this.pieces) {
            if (piece.start === null) {
                inserted += piece.raw;
                continue;
            }
            if (cursor !== piece.start || inserted) patches.push({ inicioByte: cursor, finByte: piece.start, texto: inserted });
            cursor = piece.start + piece.bytes;
            inserted = '';
        }
        if (cursor !== this.end || inserted) patches.push({ inicioByte: cursor, finByte: this.end, texto: inserted });
        return patches;
    }
}

window.EditorRangeDraft = EditorRangeDraft;
