/** Rows ruled on the page, so a short invoice still looks like the full form. */
const RULED_ROWS = 15;

const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
}[char]));

const money = amount => amount === null ? '' : `<span style="float: left">RM</span>${escapeHtml(amount)}`;

/** The items of a maintenance invoice: No., Item, Qty, Unit Price, Amount. Used by the invoice and the editor preview. */
export function maintenanceInvoiceRows(items) {
    const lines = (items || []).map((item, index) => [
        index + 1,
        escapeHtml(item.job || item.name || item.description || 'Item'),
        item.qty ?? 1,
        money(item.unit_price ?? item.amount),
        money(item.amount),
    ]);
    while (lines.length < RULED_ROWS) lines.push(['&nbsp;', '', '', '', '']);

    const aligns = ['right', 'left', 'center', 'right', 'right'];
    return lines.map((cells, row) => {
        const rule = row === lines.length - 1 ? 'solid' : 'dashed';
        const style = `border: 0; border-left: 1px solid #000; border-right: 1px solid #000; border-bottom: 1px ${rule} #000; padding: 2px 6px; line-height: 1.3;`;
        return `<tr>${cells.map((cell, index) => `<td style="${style} text-align: ${aligns[index]}">${cell}</td>`).join('')}</tr>`;
    }).join('');
}
