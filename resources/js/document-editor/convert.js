import { LOGO_VARIABLES } from '../editor/variables';
import { itemsBodyId } from './document';
import { blockLook, isClear, linesOf, lookCss, paddingOf } from './look';

/**
 * Turn a document made in the block editor into content the Word-style editor
 * understands. The page is laid out in a hidden frame without scripts, so what
 * is read is how it really looks (classes, tables made of <div>s, sizes, spacing
 * and colours), not only its tags. The person compares both versions before saving.
 */
const BASE_SIZE = 16; // 12pt
const HEADING_SIZE = { H1: 16, H2: 13, H3: 12 };
const BLACK = ['rgb(0, 0, 0)', 'rgb(15, 23, 42)'];
const LABEL_COLOR = 'rgb(2, 132, 199)'; // Only the old editor's label around a variable.
const CELL_PADDING = 7.56; // 2mm
const CELL_LINE = '1px solid rgb(0, 0, 0)';
const TOKEN = /\{{1,2}[\s\u200B-\u200D\uFEFF]*([a-z]\w*)[\s\u200B-\u200D\uFEFF]*\}{1,2}/gi;

const out = document.implementation.createHTMLDocument('');
const make = (tag, attrs = {}) => {
    const element = out.createElement(tag);
    Object.entries(attrs).forEach(([key, value]) => value != null && element.setAttribute(key, value));
    return element;
};
const styleOf = element => element.ownerDocument.defaultView.getComputedStyle(element);
const isBlock = element => !/^(inline|contents|none|ruby)/.test(styleOf(element).display) || element.matches('ol, ul, table, hr, .pdf-page-break');
const holdsBlocks = element => Array.from(element.children).some(child => isBlock(child) || holdsBlocks(child));
const isPageBreak = element => element.classList.contains('pdf-page-break');

function alignOf(element) {
    const align = styleOf(element).textAlign.replace('-webkit-', '');
    return { center: 'center', right: 'right', end: 'right', justify: 'justify' }[align] || null;
}

/** Wrap text in the marks that match how it looks. */
function styled(node, parent, block) {
    const style = styleOf(parent);
    const heading = HEADING_SIZE[block];
    const css = {};
    const raised = parent.closest('sup, sub');
    // Raised text is small by itself, so its size is read from the text around it.
    const size = parseFloat(raised ? styleOf(raised.parentElement).fontSize : style.fontSize);
    if (Math.abs(size - (heading ? heading * 96 / 72 : BASE_SIZE)) > 0.7) css['font-size'] = `${Math.round(size * 72 / 96 * 2) / 2}pt`;
    const family = style.fontFamily;
    if (!/^["']?times/i.test(family)) css['font-family'] = family.replace(/"/g, "'");
    if (!BLACK.includes(style.color)) css.color = style.color;
    if (!isClear(style.backgroundColor) && !isBlock(parent)) css['background-color'] = style.backgroundColor;
    if (style.textTransform === 'uppercase') css['text-transform'] = 'uppercase';
    // The editor reads one style per element for each kind of formatting.
    Object.entries(css).forEach(([name, value]) => {
        const span = make('span', { style: `${name}: ${value}` });
        span.appendChild(node);
        node = span;
    });
    const lines = [];
    for (let element = parent; element && element.tagName !== 'BODY'; element = element.parentElement) lines.push(styleOf(element).textDecorationLine);
    const marks = [
        [!heading && block !== 'TH' && parseInt(style.fontWeight, 10) >= 600, 'strong'],
        [style.fontStyle === 'italic', 'em'],
        [lines.some(line => line.includes('underline')), 'u'],
        [lines.some(line => line.includes('line-through')), 's'],
        [raised, raised?.tagName.toLowerCase()],
    ];
    marks.forEach(([on, tag]) => {
        if (!on) return;
        const mark = make(tag);
        mark.appendChild(node);
        node = mark;
    });
    return node;
}

function pictureOf(element) {
    const variable = element.getAttribute('data-variable');
    const src = element.getAttribute('src') || '';
    const width = Math.round(element.getBoundingClientRect().width) || 180;
    return make('img', {
        src: LOGO_VARIABLES.includes(variable) || !src ? '/image/anysio_logo.png' : src, alt: element.getAttribute('alt'), 'data-variable': variable,
        'data-align': alignOf(element.parentElement) === 'justify' ? null : alignOf(element.parentElement), style: `width: ${width}px`,
    });
}

const logoOf = (name, parent) => make('img', {
    src: '/image/anysio_logo.png', 'data-variable': name, 'data-align': alignOf(parent), style: 'width: 180px',
});

function inline(node, block) {
    if (node.nodeType === Node.TEXT_NODE) {
        const parent = node.parentElement;
        const keepsLines = /^pre/.test(styleOf(parent).whiteSpace);
        const value = node.data.replace(/[\u200B-\u200D\uFEFF]/g, '').replace(keepsLines ? /[ \t]+/g : /[ \t\r\n]+/g, ' ');
        const parts = [];
        let from = 0;
        const addText = text => text && parts.push(styled(out.createTextNode(text), parent, block));
        for (const match of value.matchAll(TOKEN)) {
            addText(value.slice(from, match.index));
            const name = match[1].toLowerCase();
            parts.push(LOGO_VARIABLES.includes(name) ? logoOf(name, parent) : styled(make('span', { 'data-variable': name }), parent, block));
            from = match.index + match[0].length;
        }
        addText(value.slice(from));
        return parts;
    }
    if (node.nodeType !== Node.ELEMENT_NODE || node.matches('style, script, template')) return [];
    if (node.tagName === 'BR') return [make('br')];
    if (node.tagName === 'IMG') return [pictureOf(node)];
    const variable = node.getAttribute('data-variable');
    if (variable && /^\w+$/.test(variable)) {
        if (LOGO_VARIABLES.includes(variable)) return [logoOf(variable, node)];
        // Formatting may sit on an element inside the variable.
        let deepest = node;
        while (deepest.children.length === 1) deepest = deepest.children[0];
        if (styleOf(deepest).color === LABEL_COLOR) deepest = node.parentElement;
        return [styled(make('span', { 'data-variable': variable }), deepest, block)];
    }
    return Array.from(node.childNodes).flatMap(child => inline(child, block));
}

/** Rows and cells of a layout built with <div>s, or null when it is normal text. */
function layoutRows(element) {
    const { display, flexDirection } = styleOf(element);
    const kids = Array.from(element.children).filter(child => styleOf(child).display !== 'none');
    if (/^(inline-)?table$/.test(display)) {
        if (kids.length && kids.every(child => styleOf(child).display === 'table-cell')) return [kids];
        const rows = kids.filter(child => styleOf(child).display === 'table-row');
        return rows.length ? rows.map(row => Array.from(row.children)) : null;
    }
    if (kids.length < 2) return null;
    if (/flex$/.test(display) && !flexDirection.startsWith('column')) return [kids];
    if (/grid$/.test(display)) {
        const rows = [];
        kids.forEach(child => {
            const top = child.offsetTop;
            const row = rows.find(candidate => Math.abs(candidate[0].offsetTop - top) < 4);
            row ? row.push(child) : rows.push([child]);
        });
        const columns = Math.max(...rows.map(row => row.length));
        return columns > 1 && rows.every(row => row.length === columns) ? rows : null;
    }
    return null;
}

/** Fill, padding and lines of a cell, where they differ from a plain table. */
function cellLook(source, borderless) {
    const style = styleOf(source);
    const row = source.parentElement?.tagName === 'TR' ? styleOf(source.parentElement) : null;
    const look = {};
    const fill = [style, row, row && styleOf(source.parentElement.parentElement)].find(candidate => candidate && !isClear(candidate.backgroundColor));
    if (fill) look['background-color'] = fill.backgroundColor;
    Object.entries(paddingOf(style)).forEach(([name, value]) => { if (Math.abs(value - CELL_PADDING) > 0.5) look[name] = `${value}px`; });
    const lines = linesOf(style);
    const rowLines = row ? linesOf(row) : {};
    Object.keys(lines).forEach(name => {
        const line = lines[name] || (/top|bottom/.test(name) ? rowLines[name] : null);
        if (line !== (borderless ? null : CELL_LINE)) look[name] = line || '0px none';
    });
    const align = style.verticalAlign;
    if (/^(td|th)$/i.test(source.tagName) && align !== 'top') look['vertical-align'] = align === 'bottom' ? 'bottom' : 'middle';
    return lookCss(look) || null;
}

function tableLook(element) {
    const style = styleOf(element);
    const place = element.parentElement;
    const inner = styleOf(place);
    const box = element.getBoundingClientRect();
    const outer = place.getBoundingClientRect();
    const left = outer.left + parseFloat(inner.borderLeftWidth) + parseFloat(inner.paddingLeft);
    const room = place.clientWidth - parseFloat(inner.paddingLeft) - parseFloat(inner.paddingRight);
    const look = { 'margin-top': `${parseFloat(style.marginTop) || 0}px`, 'margin-bottom': `${parseFloat(style.marginBottom) || 0}px` };
    if (room > 0 && box.width / room < 0.97) {
        look.width = `${Math.round(box.width / room * 100)}%`;
        const before = box.left - left;
        const after = room - before - box.width;
        if (before > 4) look['margin-left'] = 'auto';
        if (before > 4 && after > 4) look['margin-right'] = 'auto';
    }
    if (element.tagName === 'TABLE') Object.assign(look, Object.fromEntries(Object.entries(linesOf(style)).filter(([, line]) => line)));
    return lookCss(look);
}

/**
 * The first column of each cell and the width of every column. Widths come from
 * cells that cover one column; a wide cell only says how much they take together.
 */
function columnsOf(rows) {
    const starts = new Map();
    const widths = [];
    const covered = [];
    rows.forEach((cells, index) => {
        let column = 0;
        cells.forEach(cell => {
            while (covered[column] > index) column++;
            starts.set(cell, column);
            const span = cell.colSpan || 1;
            if (span === 1) widths[column] ||= Math.round(cell.getBoundingClientRect().width);
            for (let end = column + span; column < end; column++) covered[column] = index + (cell.rowSpan || 1);
        });
    });
    rows.flat().forEach(cell => {
        const columns = Array.from({ length: cell.colSpan || 1 }, (_, offset) => starts.get(cell) + offset);
        const unknown = columns.filter(column => !widths[column]);
        const known = columns.reduce((sum, column) => sum + (widths[column] || 0), 0);
        unknown.forEach(column => { widths[column] = Math.max(1, Math.round((cell.getBoundingClientRect().width - known) / unknown.length)); });
    });
    return cell => widths.slice(starts.get(cell), starts.get(cell) + (cell.colSpan || 1));
}

/** The real items are filled in later and take their text style from their table body. */
function itemsLook(body) {
    const style = styleOf(body);
    return lookCss({ 'font-family': style.fontFamily.replace(/"/g, "'"), 'font-size': style.fontSize, color: style.color });
}

function tableOf(rows, borderless, element) {
    const table = make('table', { 'data-borderless': borderless ? '' : null, 'data-look': tableLook(element) });
    const body = table.appendChild(make('tbody'));
    const widthsOf = columnsOf(rows);
    rows.filter(cells => cells.length).forEach(cells => {
        const source = cells[0].closest('tbody');
        const items = itemsBodyId(source?.id);
        const row = body.appendChild(make('tr', { 'data-items': items, 'data-look': items && itemsLook(source) }));
        cells.forEach(source => {
            const span = source.colSpan || 1;
            const cell = row.appendChild(make(source.tagName === 'TH' ? 'th' : 'td', {
                colspan: span > 1 ? span : null, rowspan: source.rowSpan > 1 ? source.rowSpan : null,
                colwidth: widthsOf(source).join(','), 'data-look': cellLook(source, borderless),
            }));
            cell.append(...blocks(source));
        });
    });
    return table;
}

/** A box with a fill or lines around several blocks, for example the remarks of an invoice. */
function isBox(element) {
    const style = styleOf(element);
    return element.tagName === 'DIV' && (!isClear(style.backgroundColor) || Object.values(linesOf(style)).some(Boolean));
}

/** Spacing of a wrapper that itself is not kept moves to its first and last block. */
function withOuterSpace(result, element) {
    const style = styleOf(element);
    const add = (block, name, value) => {
        if (!block || !value) return;
        const look = make('span', { style: block.getAttribute('data-look') || '' }).style;
        look.setProperty(name, `${Math.max(parseFloat(look.getPropertyValue(name)) || 0, value)}px`);
        block.setAttribute('data-look', look.cssText);
    };
    add(result[0], 'margin-top', (parseFloat(style.marginTop) || 0) + (parseFloat(style.paddingTop) || 0));
    add(result.at(-1), 'margin-bottom', (parseFloat(style.marginBottom) || 0) + (parseFloat(style.paddingBottom) || 0));
    return result;
}

function listMarker(list) {
    const type = styleOf(list).listStyleType;
    const saved = list.getAttribute('data-list-marker');
    if (saved === 'decimal-section') return 'section';
    const known = { 'lower-latin': 'lower-alpha', 'upper-latin': 'upper-alpha' }[type] || type;
    if (saved === 'parentheses') return known === 'lower-roman' ? 'lower-roman-paren' : 'lower-alpha-paren';
    return known;
}

/** Text placed straight in a cell or box takes only its line height; the spacing belongs to the box. */
function textLook(element) {
    const { fontSize, lineHeight, letterSpacing } = styleOf(element);
    return blockLook({ fontSize, lineHeight, letterSpacing });
}

function firstTextParent(element) {
    const texts = element.ownerDocument.createTreeWalker(element, NodeFilter.SHOW_TEXT);
    while (texts.nextNode()) if (/[^\s\u200B-\u200D\uFEFF]/.test(texts.currentNode.data)) return texts.currentNode.parentElement;
    return element;
}

/** The content of an element as a list of paragraphs, headings, lists and tables. */
function blocks(element) {
    const result = [];
    // A heading whose text was designed without bold is large text, not a heading.
    const isHeading = /^H[1-6]$/.test(element.tagName) && parseInt(styleOf(firstTextParent(element)).fontWeight, 10) >= 600;
    const tag = isHeading ? `H${Math.min(3, Number(element.tagName[1]))}` : element.tagName === 'TH' ? 'TH' : 'P';
    let paragraph = null;
    const flush = () => {
        if (!paragraph) return;
        const pictures = Array.from(paragraph.querySelectorAll('img'));
        const hasText = paragraph.textContent.trim() || paragraph.querySelector('[data-variable]:not(img), br');
        pictures.forEach(picture => result.push(picture));
        if (hasText) {
            // A break at the very end shows nothing on a page.
            if (paragraph.lastChild?.nodeName === 'BR' && paragraph.childNodes.length > 1) paragraph.lastChild.remove();
            result.push(paragraph);
        }
        paragraph = null;
    };
    const visit = node => {
        const isElement = node.nodeType === Node.ELEMENT_NODE;
        if (isElement && node.matches('style, script, template')) return;
        if (isElement && !node.hasAttribute('data-variable') && (isBlock(node) || holdsBlocks(node))) {
            flush();
            result.push(...block(node));
            return;
        }
        const parts = inline(node, tag);
        if (!parts.length || (!paragraph && parts.every(part => !part.textContent.trim() && !part.querySelector?.('[data-variable]') && !part.matches?.('[data-variable], img, br')))) return;
        paragraph ||= make(tag.startsWith('H') ? tag : 'p', {
            style: alignOf(element) ? `text-align: ${alignOf(element)}` : null,
            'data-look': element.matches('td, th, li, div, body') ? textLook(element) : blockLook(styleOf(element)),
        });
        paragraph.append(...parts);
    };
    element.childNodes.forEach(visit);
    flush();
    return result.length ? result : [make('p')];
}

function block(element) {
    if (styleOf(element).display === 'none') return [];
    if (isPageBreak(element)) return [make('div', { class: 'pdf-page-break' })];
    if (element.tagName === 'HR') return [make('hr', { 'data-look': blockLook(styleOf(element)) })];
    if (element.tagName === 'TABLE') {
        const cells = Array.from(element.querySelectorAll('td, th')).filter(cell => cell.closest('table') === element);
        const lined = cells.filter(cell => Object.values(linesOf(styleOf(cell))).every(Boolean)).length > cells.length / 2;
        return cells.length ? [tableOf(Array.from(element.rows, row => Array.from(row.cells)), !lined, element)] : [];
    }
    if (element.matches('ol, ul')) {
        const items = Array.from(element.children).filter(child => !child.matches('style, script'));
        const before = [];
        const list = make(element.tagName, element.tagName === 'OL'
            ? { start: element.start > 1 ? element.start : null, 'data-marker': listMarker(element) } : {});
        list.setAttribute('data-look', blockLook(styleOf(element)));
        items.forEach(child => {
            // A page break or list placed straight inside a list belongs to the item before it.
            const own = child.tagName === 'LI' ? withOuterSpace(blocks(child), child) : block(child);
            if (child.tagName !== 'LI') return list.lastChild ? list.lastChild.append(...own) : before.push(...own);
            const item = list.appendChild(make('li'));
            if (own[0]?.tagName !== 'P') item.append(make('p'));
            item.append(...own);
        });
        // A list without items would show a number of its own.
        return list.lastChild ? [...before, list] : before;
    }
    const rows = layoutRows(element);
    if (rows) return [tableOf(rows, true, element)];
    // An empty element with a line is a drawn line, for example where to sign.
    if (!element.textContent.trim() && !element.children.length && Object.values(linesOf(styleOf(element))).some(Boolean) && element.offsetHeight < 16) {
        return [make('hr', { 'data-look': `${blockLook(styleOf(element))}; width: ${Math.min(100, Math.round(element.offsetWidth / element.parentElement.clientWidth * 100))}%` })];
    }
    if (isBox(element)) return [tableOf([[element]], true, element)];
    if (!element.textContent.trim() && !element.querySelector('img, hr, table, [data-variable], .pdf-page-break')) {
        // Empty blocks used as spacing become blank lines.
        const lines = Math.min(6, Math.round(element.getBoundingClientRect().height / 26));
        return Array.from({ length: lines }, () => make('p'));
    }
    return element.matches('p, h1, h2, h3, h4, h5, h6') ? blocks(element) : withOuterSpace(blocks(element), element);
}

/**
 * Column widths and the logo are measured on the page, so it is filled with
 * sample details first: a name such as {{ total_amount }} is wider than an amount.
 */
function withSample(html, values, logoUrl) {
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    parsed.querySelectorAll('span[data-variable]').forEach(detail => {
        const value = values[detail.dataset.variable];
        if (value && !detail.children.length) detail.textContent = value;
    });
    if (logoUrl) parsed.querySelectorAll('img[data-variable="user_company_logo"]').forEach(image => image.setAttribute('src', logoUrl));
    return parsed.documentElement.outerHTML;
}

export async function convertBlockDocument(html, documentHtml, { values = {}, logoUrl = null } = {}) {
    const frame = document.createElement('iframe');
    frame.setAttribute('sandbox', 'allow-same-origin');
    frame.setAttribute('aria-hidden', 'true');
    frame.style.cssText = 'position:fixed;left:-10000px;top:0;width:210mm;height:297mm;border:0;visibility:hidden';
    frame.srcdoc = documentHtml(withSample(html, values, logoUrl));
    const loaded = new Promise(resolve => frame.addEventListener('load', resolve, { once: true }));
    document.body.appendChild(frame);
    try {
        await loaded;
        const holder = make('div');
        holder.append(...blocks(frame.contentDocument.body));
        return holder.innerHTML;
    } finally {
        frame.remove();
    }
}
