const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const html = fs.readFileSync(__dirname + '/../editor-legacy.php', 'utf8');
const script = html.split('<script>').at(-1).split('</script>')[0].replace(/<\?=.*?\?>/g, '"Backup/test.sql"');
const draftScript = fs.readFileSync(__dirname + '/../js/editor-range-draft.js', 'utf8');

function screen(total, backup = false) {
    const nodes = new Map();
    const get = id => {
        if (!nodes.has(id)) nodes.set(id, { addEventListener(event, callback) { this[event] = callback; }, style: {} });
        return nodes.get(id);
    };
    const fetched = [];
    const model = {
        setValue(value) { this.value = value; },
        updateOptions(options) { this.options = { ...this.options, ...options }; },
        setPosition() {}, setScrollTop() {}, setScrollLeft() {},
        getModel() { return { setEOL() {}, getAlternativeVersionId() { return 1; } }; },
    };
    const control = {};
    const requireEditor = () => {};
    requireEditor.config = () => {};
    const context = vm.createContext({
        document: { getElementById: get, querySelectorAll: () => [control] },
        window: { addEventListener() {} },
        monaco: { editor: { EndOfLineSequence: { LF: 0 }, setModelLanguage() {}, setModelMarkers() {} } },
        require: requireEditor,
        URLSearchParams,
        TextEncoder,
        TextDecoder,
        model,
        fetch: async (url, options) => {
            fetched.push(url);
            if (options?.method === 'POST') {
                assert.equal(options.headers['X-Text-Editor-CSRF'], 'fixture');
                assert.deepEqual(JSON.parse(options.body.get('parches')), [{ inicioByte: 10, finByte: 11, texto: 'Z' }]);
                assert.equal(options.body.get('etag'), '"test"');
                return { ok: true, json: async () => ({ estado: 'ok', data: {} }) };
            }
            const query = new URLSearchParams(url.split('?')[1]);
            const page = Number(query.get('bloque'));
            if (page === 2 && control.fail) {
                return { ok: false, json: async () => ({ estado: 'error', mensaje: 'Prueba de fallo' }) };
            }
            return {
                ok: true,
                json: async () => ({
                    estado: 'ok',
                    data: {
                        paginacion: {
                            bloque: page, total, etag: '"test"', inicioByte: 0,
                            codificacion: query.get('codificacion') || 'UTF-8',
                            soloLectura: Boolean(control.legacy && page === total),
                        },
                        csrf: 'fixture',
                        lenguaje: 'sql',
                        nombre: backup ? 'ArcadeCloud_DB_2026-12-08_170924.sql' : 'test.sql',
                        contenido: backup && page === 1 ? '-- ArcadeCloud Drive verified logical database backup\n' : 'Block ' + page,
                    },
                }),
            };
        },
        FormData,
    });
    vm.runInContext(draftScript, context);
    vm.runInContext(script + '\neditor = model;', context);
    return { context, get, fetched, model, control };
}

(async () => {
    const big = screen(4);
    const { context, get, fetched, model, control } = big;
    await vm.runInContext('cargarArchivo()', context);
    assert.equal(get('blockNavigation').hidden, false);
    assert.equal(get('previousBlock').disabled, true);
    assert.equal(get('nextBlock').disabled, false);
    assert.equal(control.disabled, false);
    assert.equal(model.options.readOnly, false);
    await vm.runInContext('guardar()', context);
    assert.equal(fetched.length, 1);
    control.fail = true;
    await get('nextBlock').click();
    assert.equal(model.value, 'Block 1');
    assert.equal(get('status').textContent, 'Prueba de fallo');
    assert.equal(get('nextBlock').disabled, false);
    control.fail = false;
    await get('nextBlock').click();
    await get('nextBlock').click();
    await get('nextBlock').click();
    assert.equal(model.value, 'Block 4');
    assert.equal(get('nextBlock').disabled, true);
    assert.match(get('blockPosition').textContent, /Bloque 4 de 4/);
    await get('previousBlock').click();
    assert.equal(model.value, 'Block 3');
    assert.match(fetched.at(-1), /bloque=3&etag=%22test%22&codificacion=UTF-8/);
    vm.runInContext("cambiosPorBloque.set(3, [{ inicioByte: 10, finByte: 11, texto: 'Z' }]);", context);
    await vm.runInContext('guardar()', context);
    assert.equal(fetched.filter(url => url === 'guardar_bloques_texto.php').length, 1);
    assert.equal(get('blockPosition').textContent, 'Bloque 3 de 4 · Buscar en este bloque');
    control.legacy = true;
    await get('nextBlock').click();
    assert.equal(model.value, 'Block 4');
    assert.equal(model.options.readOnly, true);
    assert.equal(model.options.padding.bottom, 84);
    assert.equal(get('blockPosition').textContent, 'Bloque 4 de 4 · Solo lectura');
    assert.match(get('status').textContent, /\\xNN/);
    const select = get('encodingSelect');
    select.value = 'Windows-1252';
    await select.change();
    assert.match(fetched.at(-1), /codificacion=Windows-1252/);
    assert.match(get('status').textContent, /Windows-1252/);
    select.value = 'auto';
    await select.change();
    assert.doesNotMatch(fetched.at(-1), /codificacion=/);
    await get('previousBlock').click();
    assert.equal(model.options.readOnly, false);

    const small = screen(1);
    await vm.runInContext('cargarArchivo()', small.context);
    assert.equal(small.get('blockNavigation').hidden, true);
    assert.equal(small.model.options.padding.bottom, 0);
    assert.equal(small.model.options.unicodeHighlight.invisibleCharacters, true);
    assert.equal(small.control.disabled, false);
    assert.equal(small.model.options.readOnly, false);
    const backup = screen(4, true);
    await vm.runInContext('cargarArchivo()', backup.context);
    assert.equal(backup.model.options.unicodeHighlight.invisibleCharacters, false);
    await backup.get('nextBlock').click();
    assert.equal(backup.model.options.unicodeHighlight.invisibleCharacters, false);
    const draft = new (vm.runInContext('window.EditorRangeDraft', context))('\uFEFFAá\r\n🙂\nZ', 0);
    assert.equal(draft.text(), 'Aá\n🙂\nZ');
    draft.apply([{ rangeOffset: 6, rangeLength: 1, text: 'Z!' }, { rangeOffset: 1, rangeLength: 1, text: 'B' }]);
    assert.equal(draft.text(), 'AB\n🙂\nZ!');
    const patches = JSON.parse(JSON.stringify(draft.patches()));
    assert.deepEqual(patches, [{ inicioByte: 4, finByte: 6, texto: 'B' }, { inicioByte: 13, finByte: 14, texto: 'Z!' }]);
    const reopened = new (vm.runInContext('window.EditorRangeDraft', context))('\uFEFFAá\r\n🙂\nZ', 0);
    reopened.restore(patches);
    assert.equal(reopened.text(), draft.text());
    assert.throws(() => reopened.apply([{ rangeOffset: 4, rangeLength: 1, text: '' }]), /divide/);
    console.log('Navigation, save request, UTF-16 to UTF-8 mapping, and draft recovery checks passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
