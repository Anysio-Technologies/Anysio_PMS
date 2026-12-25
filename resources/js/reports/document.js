import { fillTemplateImages, replaceTemplateVariables } from '../template-variable-replacement.js';

const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
}[char]));

/** What the template editor shows where the report goes. */
export const sampleReportRow = '<tr><td style="padding: 12px 6px; text-align: center">The charts and the list of the report print here, with subtotals and the total</td></tr>';

const ROW_LOOK = {
    group: 'background-color: #eef2ff; font-weight: bold;',
    row: '',
    subtotal: 'font-weight: bold;',
    total: 'font-weight: bold; background-color: #f1f5f9; border-top: 2px solid #000;',
};

/** The list with its headings, which repeat on every printed page. */
export function reportTable({ columns, rows }, look = '') {
    if (!rows.length) return `<p style="${look}">No records match this report.</p>`;
    const cell = (tag, text, column, extra = '') =>
        `<${tag} style="border: 1px solid #94a3b8; padding: 3px 5px; line-height: 1.35; ${column?.right ? 'text-align: right; white-space: nowrap;' : 'text-align: left;'} ${extra}">${escapeHtml(text)}</${tag}>`;
    const body = rows.map(row => {
        const style = ROW_LOOK[row.kind];
        if (row.kind === 'group') return `<tr style="break-after: avoid"><td colspan="${columns.length}" style="border: 1px solid #94a3b8; padding: 3px 5px; ${style}">${escapeHtml(row.label)}</td></tr>`;
        return `<tr>${row.cells.map((text, index) => cell('td', text, columns[index], style)).join('')}</tr>`;
    });
    return `<table data-report-lines style="width: 100%; table-layout: auto; border-collapse: collapse; ${look}"><thead style="display: table-header-group"><tr>${
        columns.map(column => cell('th', column.label, column, 'background-color: #f1f5f9; font-weight: bold; vertical-align: bottom;')).join('')}</tr></thead><tbody>${body.join('')}</tbody></table>`;
}

export function reportCharts(pictures) {
    if (!pictures.length) return '';
    const chart = ({ title, caption, svg, message }) => `<div style="width: calc(50% - 4mm); box-sizing: border-box; break-inside: avoid; font-family: Arial, sans-serif; font-size: 8pt; line-height: 1.35">
        <div style="font-size: 9pt; font-weight: bold">${escapeHtml(title)}</div>${caption ? `<div style="color: #475569">${escapeHtml(caption)}</div>` : ''}
        <div data-report-chart style="margin-top: 1mm">${svg || `<p>${escapeHtml(message)}</p>`}</div></div>`;
    return `<div style="display: flex; flex-wrap: wrap; gap: 6mm 8mm; margin: 0 0 6mm">${pictures.map(chart).join('')}</div>`;
}

/** The chosen template with the report's details, charts and list in place. */
export function filledReport({ html, variables, result, landscape }, pictures = []) {
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    fillTemplateImages(parsed, variables);
    // Fill the details before the list, so text inside a row is never read as a detail.
    parsed.documentElement.innerHTML = replaceTemplateVariables(parsed.documentElement.innerHTML, variables);
    const place = parsed.querySelector('tbody[id^="dynamic-report-tbody"]');
    const content = reportCharts(pictures) + reportTable(result, place?.getAttribute('style') || 'font-family: Arial, sans-serif; font-size: 8pt');
    const table = place?.closest('table');
    if (table) {
        table.insertAdjacentHTML('afterend', content);
        place.remove();
        // The template may keep rows of its own in the same table.
        if (!table.querySelector('tr')) table.remove();
    } else {
        (parsed.querySelector('.agreement-doc') || parsed.body).insertAdjacentHTML('beforeend', content);
    }
    parsed.querySelectorAll('[data-report-chart] svg').forEach(svg => { svg.style.width = '100%'; svg.style.height = 'auto'; });
    if (landscape) (parsed.querySelector('.agreement-doc') || parsed.body.appendChild(parsed.createElement('div'))).setAttribute('data-paper', 'landscape');
    return parsed.documentElement.innerHTML;
}
