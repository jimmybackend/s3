import assert from 'node:assert/strict';
import { deflateRawSync } from 'node:zlib';
import { OfficeArchive } from '../office-viewer/js/archive.js';

const limits = { entries: 12, expanded: 1024 };

// In-memory standard ZIP fixture. Tests exercise admission before Shrimp reads the ZIP.
function archive(parts) {
    const local = [];
    const central = [];
    let offset = 0;
    for (const { name, text, method = 0, declaredBytes } of parts) {
        const filename = Buffer.from(name);
        const content = Buffer.from(text);
        const bytes = method === 8 ? deflateRawSync(content) : content;
        const expanded = declaredBytes ?? content.length;
        const header = Buffer.alloc(30);
        header.writeUInt32LE(0x04034b50);
        header.writeUInt16LE(method, 8);
        header.writeUInt32LE(bytes.length, 18);
        header.writeUInt32LE(expanded, 22);
        header.writeUInt16LE(filename.length, 26);
        local.push(header, filename, bytes);

        const directory = Buffer.alloc(46);
        directory.writeUInt32LE(0x02014b50);
        directory.writeUInt16LE(method, 10);
        directory.writeUInt32LE(bytes.length, 20);
        directory.writeUInt32LE(expanded, 24);
        directory.writeUInt16LE(filename.length, 28);
        directory.writeUInt32LE(offset, 42);
        central.push(directory, filename);
        offset += header.length + filename.length + bytes.length;
    }
    const directory = Buffer.concat(central);
    const end = Buffer.alloc(22);
    end.writeUInt32LE(0x06054b50);
    end.writeUInt16LE(parts.length, 8);
    end.writeUInt16LE(parts.length, 10);
    end.writeUInt32LE(directory.length, 12);
    end.writeUInt32LE(offset, 16);
    return Buffer.concat([...local, directory, end]);
}

const document = [
    { name: '[Content_Types].xml', text: '<Types/>' },
    { name: 'word/document.xml', text: '<doc/>', method: 8 }
];
assert.equal(await OfficeArchive.inspect(archive(document), limits), 'docx');
assert.equal(await OfficeArchive.inspect(archive([
    { name: 'mimetype', text: 'application/vnd.oasis.opendocument.spreadsheet' },
    { name: 'content.xml', text: '<content/>' }
]), limits), 'ods');
assert.equal(await OfficeArchive.inspect(archive([{ name: 'a.txt', text: 'hola' }]), limits), undefined);
await assert.rejects(() => OfficeArchive.inspect(archive(document).subarray(0, 35), limits));
await assert.rejects(() => OfficeArchive.inspect(archive([...document, document[1]]), limits));
await assert.rejects(() => OfficeArchive.inspect(archive([{ name: '../a.xml', text: 'a' }]), limits));
await assert.rejects(() => OfficeArchive.inspect(archive(document), { ...limits, entries: 1 }));
await assert.rejects(() => OfficeArchive.inspect(archive(document), { ...limits, expanded: 8 }));
await assert.rejects(() => OfficeArchive.inspect(archive([
    document[0], { ...document[1], declaredBytes: 1 }
]), limits));

console.log('Office Viewer archive admission passed.');
