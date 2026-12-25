/**
 * The saved form of a document written in the Word-style editor: one <style>
 * block plus one wrapper, so it previews, prints and fills in like every other
 * document template. The marker tells that
 * it can be opened as it is. The class name is part of the saved format, so keep it.
 */
const MARKER = 'data-editor="word"';
const ROOT = '.agreement-doc';

// The names shown for these are in editor.blade.php.
export const listMarkers = [
    'decimal', 'section', 'lower-alpha', 'lower-alpha-paren', 'upper-alpha',
    'lower-roman', 'lower-roman-paren', 'upper-roman', 'none',
];

const markerCss = listMarkers.map(id => {
    const list = `${ROOT} ol[data-marker="${id}"]`;
    if (id === 'section') return `${list} > li::marker { content: counters(list-item, ".") "  "; }`;
    if (id.endsWith('-paren')) return `${list} > li::marker { content: "(" counter(list-item, ${id.replace('-paren', '')}) ") "; }`;
    return `${list} { list-style-type: ${id}; }`;
}).join('\n');

// Every property is set here because the editor page has its own (Tailwind) base styles.
export const documentCss = `
${ROOT} { font-family: "Times New Roman", serif; font-size: 12pt; line-height: 1.6; color: #000; overflow-wrap: break-word; }
${ROOT} p { margin: 0 0 3mm 0; }
${ROOT} h1, ${ROOT} h2, ${ROOT} h3 { font-family: inherit; font-weight: bold; line-height: 1.4; }
${ROOT} h1 { font-size: 16pt; margin: 0 0 6mm 0; }
${ROOT} h2 { font-size: 13pt; margin: 6mm 0 3mm 0; }
${ROOT} h3 { font-size: 12pt; margin: 4mm 0 2mm 0; }
${ROOT} strong { font-weight: bold; }
${ROOT} sup, ${ROOT} sub { font-size: 75%; line-height: 0; position: relative; vertical-align: baseline; }
${ROOT} sup { top: -0.5em; }
${ROOT} sub { bottom: -0.25em; }
${ROOT} ul, ${ROOT} ol { margin: 0 0 3mm 0; padding-left: 10mm; }
${ROOT} ul { list-style: disc; }
${ROOT} ol { list-style: decimal; }
${ROOT} li { margin: 0; }
${ROOT} li > p { margin-bottom: 2mm; }
${ROOT} li::marker { font-weight: normal; }
${markerCss}
${ROOT} table { width: 100%; border-collapse: collapse; table-layout: fixed; margin: 0 0 4mm 0; }
${ROOT} tr { break-inside: avoid; }
${ROOT} td, ${ROOT} th { border: 1px solid #000; padding: 2mm; vertical-align: top; text-align: left; font-weight: inherit; overflow-wrap: break-word; }
${ROOT} th { font-weight: bold; }
${ROOT} td > :last-child, ${ROOT} th > :last-child { margin-bottom: 0; }
${ROOT} table[data-borderless] td, ${ROOT} table[data-borderless] th { border: 0; }
${ROOT} table[data-borderless] p { margin: 0 0 1.5mm; }
${ROOT} img { display: block; max-width: 100%; height: auto; margin: 0 0 3mm 0; }
${ROOT} img[data-align="center"] { margin-left: auto; margin-right: auto; }
${ROOT} img[data-align="right"] { margin-left: auto; }
${ROOT} hr { border: 0; border-top: 1px solid #000; margin: 4mm 0; }
${ROOT} span[data-variable] { white-space: pre-line; }
`.trim();

export const isWordTemplate = html => String(html || '').includes(MARKER);

/** Only the written content, for loading a saved document back into the editor. */
export function savedBody(html) {
    const parsed = new DOMParser().parseFromString(html || '', 'text/html');
    // A saved blank line holds a break; the editor adds its own.
    return (parsed.querySelector(ROOT) || parsed.body).innerHTML.replace(/(<p(?: [^>]*)?>)<br><\/p>/g, '$1</p>');
}

/** The table body Anysio fills with items, or null. Copies made in the old editor have a number behind the name. */
export const itemsBodyId = id => /^dynamic-(?:invoice|maintenance_invoice|receipt|refund|statement|report)-tbody/.exec(id || '')?.[0] || null;

/** Give the items row its own table body, which is what gets replaced by the real items. */
function separateItems(table) {
    table.querySelectorAll(':scope > tbody > tr[data-items]').forEach(row => {
        const body = row.parentElement;
        const after = body.cloneNode(false);
        while (row.nextSibling) after.append(row.nextSibling);
        const items = body.cloneNode(false);
        items.id = row.dataset.items;
        if (row.dataset.look) {
            items.dataset.look = row.dataset.look;
            items.style.cssText = row.dataset.look;
        }
        ['data-items', 'data-look', 'style'].forEach(name => row.removeAttribute(name));
        items.append(row);
        body.after(items);
        if (after.children.length) items.after(after);
        if (!body.children.length) body.remove();
    });
}

/**
 * Column widths as shares of the table, so a table never prints wider than its
 * place, and a separate body for the items.
 */
function finishTables(html) {
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    parsed.querySelectorAll('table').forEach(table => {
        const columns = Array.from(table.querySelectorAll(':scope > colgroup > col'));
        const widths = columns.map(column => parseFloat(column.style.width));
        // The editor adds its own width here; only the designed look is kept.
        table.style.cssText = table.dataset.look || '';
        if (!table.getAttribute('style')) table.removeAttribute('style');
        separateItems(table);
        const total = widths.reduce((sum, width) => sum + width, 0);
        columns.forEach((column, index) => {
            column.removeAttribute('style');
            if (total > 0) column.style.width = `${Math.round(widths[index] / total * 1000) / 10}%`;
        });
    });
    return parsed.body.innerHTML;
}

export function savedHtml(editorHtml) {
    const body = finishTables(editorHtml)
        // The editor always keeps an empty line at the end to type in.
        .replace(/(<p(?: [^>]*)?><\/p>\s*)+$/, '')
        // Printing hides empty paragraphs, so a blank line needs its break.
        .replace(/(<p(?: [^>]*)?>)<\/p>/g, '$1<br></p>');
    return `<style ${MARKER}>\n${documentCss}\n</style>\n<div class="agreement-doc">${body}</div>`;
}
