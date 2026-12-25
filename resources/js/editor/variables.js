/**
 * Every detail a document template can print: [variable, label, sample value].
 * A new variable is added here once, and where its value comes from
 * (DocumentTemplateService, InvoiceService). The samples only fill the preview.
 */
const party = (prefix, name, sample) => [
    [`${prefix}_name`, `${name} Name`, sample.name],
    ...(sample.ic ? [
        [`${prefix}_ic`, `${name} IC / Passport / SSM New Number`, sample.ic],
        [`${prefix}_address`, `${name} Address`, sample.address],
    ] : []),
    [`${prefix}_email`, `${name} Email`, sample.email],
    [`${prefix}_phone`, `${name} Phone`, sample.phone],
    [`${prefix}_company_logo`, `${name} Company Logo`, ''],
    [`${prefix}_company_name`, `${name} Company Name`, sample.company],
    [`${prefix}_old_ssm_number`, `${name} Old SSM Number`, '123456-A'],
    [`${prefix}_new_ssm_number`, `${name} New SSM Number`, '202601000123'],
    [`${prefix}_company_address`, `${name} Company Address`, sample.companyAddress],
    [`${prefix}_company_phone_number`, `${name} Company Phone Number`, '05-123 4567'],
    [`${prefix}_company_email`, `${name} Company Email`, 'office@example.com'],
    [`${prefix}_bank_name`, `${name} Bank Name`, 'Sample Bank'],
    [`${prefix}_bank_code`, `${name} Bank Code`, 'SAMPLE'],
    [`${prefix}_account_holder_name`, `${name} Account Holder Name`, sample.name],
    [`${prefix}_account_number`, `${name} Account Number`, '1234567890'],
];

export const LOGO_VARIABLES = ['user_company_logo', 'tenant_company_logo', 'owner_company_logo'];

// `for` limits a group to the documents that can fill it in.
export const variableGroups = [
    { label: 'Maintenance Details', for: ['maintenance_invoice'], items: [
        ['road_number', 'Jalan No.', '6'],
        ['unit_number', 'Unit No.', '61-1-8'],
        ['prepared_by', 'Prepared By', 'Sample Staff'],
    ] },
    { label: 'Invoice Details', for: ['invoice', 'maintenance_invoice'], items: [
        ['invoice_no', 'Invoice Number', 'INV-0001'],
        ['invoice_type', 'Invoice Type', 'Rent'],
        ['billing_period', 'Billing Period', 'January 2027'],
        ['invoice_date', 'Invoice Date', '01/01/2027'],
        ['invoice_duedate', 'Due Date', '07/01/2027'],
        ['invoice_status', 'Invoice Status', 'UNPAID'],
        ['property_unit_details', 'Property / Unit', '23-1-1, Taman Niaga'],
        ['remarks', 'Remarks', 'Thank you'],
        ['total_amount', 'Total Amount', '850.00'],
        ['amount_paid', 'Amount Paid', '0.00'],
        ['amount_balance', 'Balance Due', '850.00'],
    ] },
    { label: 'Receipt Details', for: ['receipt'], items: [
        ['receipt_no', 'Receipt Number', 'RCP-0001'],
        ['receipt_date', 'Receipt Date', '05/01/2027'],
        ['invoice_no', 'Invoice Number', 'INV-0001'],
        ['billing_period', 'Billing Period', 'January 2027'],
        ['property_unit_details', 'Property / Unit', '23-1-1, Taman Niaga'],
        ['payment_method', 'Payment Method', 'Bank Transfer'],
        ['reference_no', 'Payment Reference', 'REF-0001'],
        ['subtotal_amount', 'Invoice Total', '850.00'],
        ['total_amount', 'Total Paid', '850.00'],
        ['issued_by_name', 'Issued By Name', 'Sample Agent'],
        ['issued_by_email', 'Issued By Email', 'agent@example.com'],
        ['issued_by_phone', 'Issued By Phone', '05-123 4567'],
    ] },
    { label: 'Refund Details', for: ['refund'], items: [
        ['checkout_date', 'Check Out Date', '31/12/2027'],
        ['total_deposit_collected', 'Total Deposit Collected', '2,000.00'],
        ['wallet_refund_amount', 'Wallet Balance to Refund', '0.00'],
        ['auto_deductions_total', 'Unpaid Invoices Deducted', '0.00'],
        ['custom_deductions_total', 'Other Deductions', '150.00'],
        ['total_deductions', 'Total Deductions', '150.00'],
        ['nett_refund_amount', 'Nett Refund', '1,850.00'],
    ] },
    { label: 'Statement Details', for: ['statement'], items: [
        ['statement_date', 'Generated On', '31/01/2027'],
        ['statement_from', 'From Date', '01/01/2027'],
        ['statement_to', 'To Date', '31/01/2027'],
        ['property_unit_details', 'Unit', '23-1-1'],
        ['account_name', 'Name', 'Sample Owner'],
        ['account_phone', 'Contact Number', '019-876 5432'],
        ['account_email', 'Email', 'owner@example.com'],
        ['account_address', 'Mailing Address', '23-1-1, Jalan Niaga 7, Taman Niaga, 31900 Kampar, Perak'],
        ['balance_brought_forward', 'Balance Brought Forward', '45.50'],
        ['total_debit', 'Total Debit', '56.50'],
        ['total_credit', 'Total Credit', '45.50'],
        ['balance_due', 'Balance Due', '56.50'],
        ['wallet_balance', 'Wallet Balance', '0.00'],
    ] },
    { label: 'Report Details', for: ['report'], items: [
        ['report_name', 'Report Name', 'Monthly Rental Report'],
        ['report_filters', 'Date and Filters Used', 'Billing month: 01/01/2027 to 31/01/2027. Invoice type: Rent'],
        ['report_count', 'Number of Records', '12 invoices'],
        ['printed_by', 'Printed By', 'Sample Agent'],
        ['print_date', 'Print Date', '31/01/2027'],
    ] },
    { label: 'Tenant Info', items: party('tenant', 'Tenant', {
        name: 'Sample Tenant', ic: '900101-08-1234', address: '8, Jalan Contoh, 30000 Ipoh, Perak',
        email: 'tenant@example.com', phone: '012-345 6789', company: 'Sample Tenant Sdn. Bhd.',
        companyAddress: '8, Jalan Contoh, 30000 Ipoh, Perak',
    }) },
    { label: 'Owner Info', items: party('owner', 'Owner', {
        name: 'Sample Owner', ic: '700202-08-4321', address: '15, Jalan Contoh, 31900 Kampar, Perak',
        email: 'owner@example.com', phone: '019-876 5432', company: 'Sample Owner Sdn. Bhd.',
        companyAddress: '15, Jalan Contoh, 31900 Kampar, Perak',
    }) },
    { label: 'Lease Details', items: [
        ['property_name', 'Property Name', '23-1-1'],
        ['property_type', 'Property Type', 'Unit'],
        ['property_address', 'Full Address', 'Jalan Niaga 7, Taman Niaga, 31900 Kampar, Perak'],
        ['unit_number', 'Unit Number', '23-1-1'],
        ['premises_address', 'Premises Address (Unit/Room + Address)', '23-1-1, Jalan Niaga 7, Taman Niaga, 31900 Kampar, Perak'],
        ['premises_use', 'Use of Premises', 'Retail shop'],
        ['start_date', 'Start Date', '01/01/2027'],
        ['start_date_formatted', 'Start Date Formatted', '01st January 2027'],
        ['end_date', 'End Date', '31/12/2027'],
        ['end_date_formatted', 'End Date Formatted', '31st December 2027'],
        ['lease_term_words', 'Tenancy Term in Words', 'One (1) Year'],
        ['lease_period', 'Period', '01/01/2027 - 31/12/2027'],
        ['check_out_status', 'Check Out Status', ''],
        ['check_out_date', 'Check Out Date', 'N/A'],
        ['rent_price', 'Monthly Rent Price', '800.00'],
        ['rent_price_words', 'Rent in Words', 'Ringgit Malaysia Eight Hundred Only'],
    ] },
    { label: 'Deposits & Fees', items: [
        ['total_deposit', 'Total Deposit', '2,000.00'],
        ['deposit_receipt_no', 'Deposit Receipt Number', 'RCP-0001'],
        ['total_deductions', 'Total Deductions', '0.00'],
        ['total_deposit_words', 'Total Deposit in Words', 'Ringgit Malaysia Two Thousand Only'],
        ['security_deposit', 'Security Deposit', '1,600.00'],
        ['security_deposit_words', 'Security Deposit in Words', 'Ringgit Malaysia One Thousand Six Hundred Only'],
        ['utilities_deposit', 'Utilities Deposit', '400.00'],
        ['utilities_deposit_words', 'Utilities Deposit in Words', 'Ringgit Malaysia Four Hundred Only'],
        ['management_fee', 'Management Fee', '50.00'],
    ] },
    { label: 'User (your company)', items: party('user', 'User', {
        name: 'Sample Agent', email: 'agent@example.com', phone: '05-123 4567', company: 'Sample Property Management Sdn. Bhd.',
        companyAddress: '1, Jalan Contoh, 31900 Kampar, Perak',
    }) },
];

/** Older templates can use names that are no longer offered; they keep working under a readable label. */
export function variableLabel(name, category = 'agreement') {
    // The same name can mean something else on another document, such as total_amount.
    const known = variableGroups.filter(group => !group.for || group.for.includes(category))
        .flatMap(group => group.items).find(item => item[0] === name);
    return known?.[1] || String(name).replace(/_/g, ' ').replace(/\b\w/g, char => char.toUpperCase());
}

// A report is about many people, so it only knows the company letterhead.
const COMPANY_VARIABLES = /^user_(company_(logo|name|address|phone_number|email)|old_ssm_number|new_ssm_number)$/;
// Invoices, receipts and statements know the customer, the biller and the company letterhead, not the lease terms.
const BILLING_VARIABLES = /^((tenant|owner)_(name|email|phone)|user_(company_(logo|name|address|phone_number|email)|old_ssm_number|new_ssm_number))$/;
const LEGAL_DOCUMENTS = ['tos', 'privacy'];

/** The details a document can print, without the ones the account turned off. */
export function availableGroups(category, hidden = []) {
    if (LEGAL_DOCUMENTS.includes(category)) return [];
    const allowed = ['invoice', 'maintenance_invoice', 'receipt', 'statement'].includes(category) ? BILLING_VARIABLES : category === 'report' ? COMPANY_VARIABLES : null;
    return variableGroups
        .filter(group => !group.for || group.for.includes(category))
        .map(group => ({ ...group, items: group.items.filter(([name]) =>
            !hidden.includes(name) && (group.for || !allowed || allowed.test(name))) }))
        .filter(group => group.items.length);
}

export function sampleValues(category, overrides = {}) {
    const groups = [...variableGroups.filter(group => !group.for), ...variableGroups.filter(group => group.for?.includes(category))];
    return {
        ...Object.fromEntries(groups.flatMap(group => group.items.map(([name, , sample]) => [name, sample]))),
        ...overrides,
    };
}
