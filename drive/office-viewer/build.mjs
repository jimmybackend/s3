import { copyFile, cp, mkdir, mkdtemp, readFile, rename, rm, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

process.chdir(fileURLToPath(new URL('.', import.meta.url)));
const stage = await mkdtemp('.office-viewer-');
const shrimp = 'node_modules/shrimp-doc-viewer';
const pdfium = 'node_modules/@embedpdf/pdfium';
try {
    await mkdir(join(stage, 'shrimp'));
    await mkdir(join(stage, 'pdfium'));
    for (const item of ['src', 'wasm', 'fonts', 'LICENSE-MIT', 'LICENSE-APACHE', 'THIRD-PARTY-NOTICES.txt']) {
        await cp(join(shrimp, item), join(stage, 'shrimp', item), { recursive: true });
    }
    const replacements = {
        'worker-doc.js': { './render-worker.js': '../../../../worker.php?engine=render' },
        'pdf.js': { './pdf-worker.js': '../../../../worker.php?engine=pdf' },
        'docx.js': { '符合寬度': 'Ajustar al ancho' },
        'xlsx.js': {
            '符合視窗': 'Ajustar a la ventana',
            '    this._ro?.disconnect();': '    this._ro?.disconnect();\n    this.book.free();'
        },
        'image.js': { '符合寬度': 'Ajustar al ancho', '原始大小': 'Tamaño original' },
        'pptx.js': {
            '‹ 上一張': '‹ Anterior', '下一張 ›': 'Siguiente ›',
            '    this._ro?.disconnect();': '    this._ro?.disconnect();\n    this.deck.free();'
        }
    };
    for (const [filename, replacementsForFile] of Object.entries(replacements)) {
        const target = join(stage, 'shrimp/src', filename);
        let code = await readFile(target, 'utf8');
        for (const [original, replacement] of Object.entries(replacementsForFile)) {
            if (!code.includes(original)) throw new Error('Revisar parche de integración: ' + filename);
            code = code.replaceAll(original, replacement);
        }
        await writeFile(target, code);
    }
    for (const item of ['LICENSE', 'LICENSE.pdfium']) {
        await copyFile(join(pdfium, item), join(stage, 'pdfium', item));
    }
    await copyFile(join(pdfium, 'dist/index.browser.js'), join(stage, 'pdfium/index.js'));
    await copyFile(join(pdfium, 'dist/pdfium.wasm'), join(stage, 'pdfium/pdfium.wasm'));
    await writeFile(join(stage, 'release.txt'), 'shrimp-0.5.0+pdfium-2.15.1\n');
    await mkdir('dist', { recursive: true });
    await rename(stage, 'dist/shrimp-0.5.0_pdfium-2.15.1');
} finally {
    await rm(stage, { recursive: true, force: true });
}
