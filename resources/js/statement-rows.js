const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
}[char]));

const ALIGNS = ['left', 'left', 'left', 'right', 'right', 'right'];

/** The lines of a statement: Date, Doc No., Description, Debit, Credit, Balance. Used when printing and in the editor preview. */
export function statementRows({ opening, rows, total }) {
    const line = (cells, extra = '') => `<tr>${cells.map((cell, index) =>
        `<td style="border: 0; border-bottom: 1px solid #cbd5e1; padding: 5px 6px; line-height: 1.35; text-align: ${ALIGNS[index]}; ${index > 2 ? 'white-space: nowrap;' : ''} ${extra}">${cell}</td>`).join('')}</tr>`;
    const body = (rows || []).map(row => line([
        escapeHtml(row.date),
        escapeHtml(row.doc_no),
        escapeHtml(row.description) + (row.detail ? `<br><span style="font-size: 85%; color: #475569">${escapeHtml(row.detail)}</span>` : ''),
        escapeHtml(row.debit), escapeHtml(row.credit), escapeHtml(row.balance),
    ]));

    return [
        line([escapeHtml(opening.date), '', 'BALANCE B/F', '', '', escapeHtml(opening.balance)]),
        ...body,
        line(['', '', '<strong>TOTAL</strong>', ...[total.debit, total.credit, total.balance].map(amount => `<strong>${escapeHtml(amount)}</strong>`)],
            'border-top: 1px solid #000; border-bottom: 1px solid #000;'),
    ].join('');
}

export const sampleStatement = {
    opening: { date: '01/01/2027', balance: '45.50' },
    rows: [
        { date: '01/01/2027', doc_no: 'INV-0001', description: 'Maintenance Fee - January 2027', debit: '45.50', credit: '0.00', balance: '91.00' },
        { date: '01/01/2027', doc_no: 'INV-0001', description: 'Water - January 2027', detail: 'Reading 01/12/2026 to 31/12/2026', debit: '11.00', credit: '0.00', balance: '102.00' },
        { date: '15/01/2027', doc_no: 'RCP-0001', description: 'Payment - Bank Transfer', detail: 'For INV-0001', debit: '0.00', credit: '45.50', balance: '56.50' },
    ],
    total: { debit: '56.50', credit: '45.50', balance: '56.50' },
};
