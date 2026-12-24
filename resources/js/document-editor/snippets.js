import { logoImage } from './extensions';

const text = value => ({ type: 'text', text: value });
const detail = name => ({ type: 'leaseDetail', attrs: { name } });
const line = (...content) => ({ type: 'paragraph', ...(content.length ? { content } : {}) });
const centred = (level, value) => ({ type: 'heading', attrs: { level, textAlign: 'center' }, content: [text(value)] });
const heading = value => ({ type: 'heading', attrs: { level: 2 }, content: [text(value)] });
const cell = (colwidth, ...content) => ({ type: 'tableCell', attrs: { colwidth: [colwidth] }, content });
const row = (...content) => ({ type: 'tableRow', content });
const table = (borderless, ...content) => ({ type: 'table', attrs: { borderless }, content });

/** Logo on the left, the managing company's details on the right. */
export const letterhead = () => [
    table(true, row(
        cell(240, logoImage()),
        cell(400,
            line(detail('user_company_name'), text(' ('), detail('user_old_ssm_number'), text(')')),
            line(detail('user_company_address')),
            line(text('TEL: '), detail('user_company_phone_number')),
            line(text('EMAIL: '), detail('user_company_email')),
        ),
    )),
    line(),
];

const signature = (title, party) => cell(320,
    line(text(title)), line(), line(),
    { type: 'horizontalRule' },
    line(text('Name: '), detail(`${party}_name`)),
    line(text('IC No.: '), detail(`${party}_ic`)),
    line(text('Date:')),
);

export const signatures = () => [
    table(true, row(signature('Signed by the Owner', 'owner'), signature('Signed by the Tenant', 'tenant'))),
    line(),
];

/**
 * A starting outline: only the lease's own facts, no legal clauses, because the
 * terms are for the account to write.
 */
export const outline = () => {
    const facts = [
        ['Premises', detail('premises_address')],
        ['Term', detail('lease_term_words')],
        ['Start date', detail('start_date_formatted')],
        ['End date', detail('end_date_formatted')],
        ['Monthly rent', text('RM '), detail('rent_price'), text(' ('), detail('rent_price_words'), text(')')],
        ['Security deposit', text('RM '), detail('security_deposit')],
        ['Utilities deposit', text('RM '), detail('utilities_deposit')],
    ];
    return { type: 'doc', content: [
        centred(1, 'TENANCY AGREEMENT'),
        line(text('Date: '), detail('start_date_formatted')),
        heading('Parties'),
        line(text('Owner: '), detail('owner_name'), text(' ('), detail('owner_ic'), text('), '), detail('owner_address')),
        line(text('Tenant: '), detail('tenant_name'), text(' ('), detail('tenant_ic'), text('), '), detail('tenant_address')),
        heading('Tenancy details'),
        table(false, ...facts.map(([label, ...value]) => row(cell(180, line(text(label))), cell(460, line(...value))))),
        heading('Terms and conditions'),
        { type: 'orderedList', attrs: { marker: 'section' }, content: [
            { type: 'listItem', content: [line(text('Type your first term here.'))] },
        ] },
        heading('Signatures'),
        ...signatures(),
    ] };
};
