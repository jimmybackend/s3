const menus = [
    ['Archivo', [
        ['new', 'Nuevo archivo'], ['open', 'Abrir archivo'], ['open-other', 'Abrir otro archivo'],
        ['recent', 'Archivos recientes'], ['save', 'Guardar'], ['save-as', 'Guardar como'], ['save-all', 'Guardar todos'],
        ['download', 'Descargar archivo'], ['reload', 'Recargar desde almacenamiento'], ['versions', 'Historial de versiones'],
        ['properties', 'Propiedades del archivo'], ['export-draft', 'Exportar borrador'], ['import-draft', 'Recuperar borrador'],
        ['close', 'Cerrar archivo'], ['close-all', 'Cerrar todos'], ['exit', 'Salir']
    ]],
    ['Editar', [
        ['undo', 'Deshacer'], ['redo', 'Rehacer'], ['cut', 'Cortar'], ['copy', 'Copiar'], ['paste', 'Pegar'],
        ['select-all', 'Seleccionar todo el bloque'], ['delete', 'Eliminar selección'], ['duplicate', 'Duplicar línea'],
        ['delete-line', 'Eliminar línea'], ['move-up', 'Mover línea arriba'], ['move-down', 'Mover línea abajo'],
        ['uppercase', 'Convertir a mayúsculas'], ['lowercase', 'Convertir a minúsculas'], ['date', 'Insertar fecha y hora'],
        ['indent', 'Aumentar sangría'], ['outdent', 'Disminuir sangría'], ['comment', 'Comentar selección'], ['uncomment', 'Descomentar selección']
    ]],
    ['Buscar', [
        ['find', 'Buscar en el bloque'], ['find-next', 'Buscar siguiente'], ['find-previous', 'Buscar anterior'],
        ['replace', 'Reemplazar en el bloque'], ['global-find', 'Buscar en todo el documento'], ['global-replace', 'Reemplazar todos en el documento'], ['retry-replace', 'Reintentar reemplazo global'],
        ['line', 'Ir a línea'], ['block', 'Ir a bloque']
    ]],
    ['Ver', [
        ['light', 'Tema claro'], ['dark', 'Tema oscuro'], ['contrast', 'Alto contraste'],
        ['bigger', 'Aumentar letra'], ['smaller', 'Disminuir letra'], ['font-reset', 'Restablecer letra'],
        ['wrap', 'Ajustar líneas'], ['numbers', 'Numeración'], ['minimap', 'Minimapa'],
        ['invisible', 'Resaltar caracteres invisibles'], ['spaces', 'Mostrar espacios y tabulaciones'],
        ['status', 'Barra de estado'], ['toolbar', 'Barra de herramientas'], ['fullscreen', 'Pantalla completa']
    ]],
    ['Lenguaje', [['language', 'Seleccionar lenguaje'], ['encoding', 'Cambiar codificación de lectura']]],
    ['Herramientas', [
        ['lint', 'Validar sintaxis PHP'], ['json', 'Validar JSON'], ['json-format', 'Formatear JSON'], ['format', 'Formatear código'],
        ['trim', 'Eliminar espacios al final'], ['spaces-from-tabs', 'Convertir tabulaciones en espacios'],
        ['tabs-from-spaces', 'Convertir espacios en tabulaciones'], ['count', 'Contar palabras, caracteres y líneas'],
        ['properties', 'Tamaño y codificación'], ['versions', 'Historial de versiones'], ['preferences', 'Configuración del editor']
    ]]
];

const icons = [
    ['new', 'M5 2h9l5 5v15H5z M14 2v6h5 M9 14h6m-3-3v6'],
    ['open', 'M3 7V5h7l2 2h9v3 M3 7v13h16l3-10H7l-4 10'],
    ['save', 'M4 3h13l3 3v15H4z M8 3v6h8V3 M8 21v-7h8v7'],
    ['save-as', 'M14 21H4V3h13l3 3v5 M8 3v6h8V3 M12 20l2-5 5-5 3 3-5 5z'],
    ['undo', 'M9 5l-6 6 6 6 M3 11h11a5 5 0 0 1 0 10'],
    ['redo', 'M15 5l6 6-6 6 M21 11H10a5 5 0 0 0 0 10'],
    ['cut', 'M7 8l13 12M7 16 20 4 M4 3a3 3 0 1 0 0 6 3 3 0 0 0 0-6 M4 15a3 3 0 1 0 0 6 3 3 0 0 0 0-6'],
    ['copy', 'M8 8h12v13H8z M16 8V3H3v13h5'],
    ['paste', 'M8 4H5v17h14V4h-3 M8 2h8v5H8z'],
    ['find', 'M10 3a7 7 0 1 0 0 14 7 7 0 0 0 0-14m5 12 6 6'],
    ['replace', 'M4 7h15l-4-4m4 4-4 4 M20 17H5l4-4m-4 4 4 4'],
    ['validate', 'M3 12l5 5L21 4'],
    ['theme', 'M21 14A9 9 0 1 1 10 3a7 7 0 0 0 11 11Z'],
    ['fullscreen', 'M3 9V3h6m6 0h6v6m0 6v6h-6m-6 0H3v-6']
];

class EditorMenus {
    static node(tag, text = '', props = {}) {
        const element = document.createElement(tag);
        element.textContent = text;
        return Object.assign(element, props);
    }

    static mountMenus(top, toolbar) {
        const labels = new Map();
        for (const [label, items] of menus) {
            const menu = EditorMenus.node('details');
            const list = EditorMenus.node('div', '', { className: 'menu-items' });
            for (const [name, text] of items) {
                const button = EditorMenus.node('button', text, { type: 'button' });
                button.dataset.action = name;
                labels.set(name, text);
                list.append(button);
            }
            menu.append(EditorMenus.node('summary', label), list);
            top.append(menu);
        }
        for (const [action, path] of icons) {
            const title = labels.get(action) || (action === 'theme' ? 'Cambiar tema' : 'Validar sintaxis');
            const button = EditorMenus.node('button', '', { title, type: 'button' });
            button.setAttribute('aria-label', title);
            button.dataset.action = action;
            if (!['new', 'open', 'save', 'find', 'fullscreen'].includes(action)) button.dataset.secondary = '';
            // The paths are static icons owned by the application.
            button.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + path + '"/></svg>';
            toolbar.append(button);
        }
        top.addEventListener('toggle', event => {
            if (!event.target.open) return;
            top.querySelectorAll('details[open]').forEach(menu => { if (menu !== event.target) menu.open = false; });
            const list = event.target.lastElementChild;
            const overflow = list.getBoundingClientRect().right - window.innerWidth + 6;
            list.style.transform = overflow > 0 ? `translateX(-${overflow}px)` : '';
        }, true);
        document.addEventListener('click', event => {
            if (event.target.closest('#menus summary')) return;
            top.querySelectorAll('details[open]').forEach(menu => { menu.open = false; });
        });
        top.addEventListener('keydown', event => {
            if (event.key !== 'Escape') return;
            const current = event.target.closest('details');
            if (current) {
                current.open = false;
                current.querySelector('summary').focus();
            }
        });
    }
}

export { EditorMenus };
