/* Pieces refer to the original UTF-8 bytes or to new text. Monaco edits use LF and UTF-16. */
class EditorRangeDraft {
    constructor(raw, start) {
        this.start = start;
        this.newline = raw.match(/\r\n|\r|\n/)?.[0] || '\n';
        this.encoder = new TextEncoder();
        if (raw.startsWith('\uFEFF')) {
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

    apply(changes) {
        for (const change of [...changes].sort((left, right) => right.rangeOffset - left.rangeOffset)) {
            const first = this.split(change.rangeOffset);
            const last = this.split(change.rangeOffset + change.rangeLength);
            const insert = change.text.replace(/\r\n?|\n/g, this.newline);
            this.pieces.splice(first, last - first, ...(insert ? [this.piece(insert)] : []));
        }
    }

    restore(patches) {
        if (!patches.length) return;
        const decoder = new TextDecoder('utf-8', { fatal: true, ignoreBOM: true });
        const offset = byte => {
            let units = 0;
            for (const piece of this.pieces) {
                if (byte <= piece.start + piece.bytes) {
                    const prefix = decoder.decode(this.encoder.encode(piece.raw).subarray(0, byte - piece.start));
                    return units + prefix.replace(/\r\n/g, '\n').length;
                }
                units += piece.length;
            }
            return units;
        };
        this.apply(patches.map(patch => {
            const start = offset(patch.inicioByte);
            return { rangeOffset: start, rangeLength: offset(patch.finByte) - start, text: patch.texto };
        }));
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
