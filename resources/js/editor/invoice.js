// resources/js/editor/invoice.js

// 🌟 魔法函數：讓發票的變數也統一穿上漂亮的藍色 UI 標籤外衣
const varStyle = `background-color: #e0f2fe !important; color: #0284c7 !important; padding: 2px 6px !important; border-radius: 4px !important; font-family: monospace !important; font-size: 14px !important; margin: 0 2px !important; display: inline-block !important; vertical-align: middle !important; line-height: normal !important;`;
const makeVar = (name) => `<span class="gjs-variable-tag" contenteditable="false" data-variable="${name}" style="${varStyle}">{{ ${name} }}</span>`;
// Variable without the editor colours, so it takes the surrounding text style when printed.
const plainVar = (name) => `<span class="gjs-variable-tag" contenteditable="false" data-variable="${name}">{{ ${name} }}</span>`;

const invoiceBlocks = [
    // Company letterhead: logo on the left, company details on the right.
    // Filled from the managing company's profile (Profile > Company Information).
    {
        id: 'invoice-company-letterhead',
        label: 'Company Letterhead',
        category: 'Invoice Elements',
        content: `
            <table class="company-letterhead" style="width: 100%; border-collapse: collapse; margin: 0 0 20px 0;">
                <tbody>
                    <tr>
                        <td style="width: 45%; vertical-align: middle; text-align: center; padding: 10px;">
                            <img class="gjs-variable-tag" data-variable="user_company_logo" alt="Company logo" src="/image/anysio_logo.png" style="max-width: 200px; max-height: 120px; object-fit: contain;"/>
                        </td>
                        <td style="width: 55%; vertical-align: middle; padding: 10px; font-family: Calibri, Arial, sans-serif; font-size: 13px; line-height: 1.5; color: #000000;">
                            <div style="text-transform: uppercase;" data-gjs-type="text">${plainVar('user_company_name')} (${plainVar('user_old_ssm_number')})</div>
                            <div style="text-transform: uppercase; white-space: pre-line;" data-gjs-type="text">${plainVar('user_company_address')}</div>
                            <div data-gjs-type="text">TEL: ${plainVar('user_company_phone_number')}</div>
                            <div data-gjs-type="text">EMAIL: ${plainVar('user_company_email')}</div>
                        </td>
                    </tr>
                </tbody>
            </table>
        `
    },

    // 1. 发票顶部 (带 Logo 和大标题)
    {
        id: 'invoice-header',
        label: 'Invoice Header',
        category: 'Invoice Elements',
        content: `
            <table style="width: 100%; border-collapse: collapse; margin-bottom: 30px;">
                <tr>
                    <td style="width: 50%; vertical-align: top;">
                        <div style="width: 150px; height: 60px; background-color: #f1f5f9; color: #94a3b8; display: flex; align-items: center; justify-content: center; font-size: 12px; border: 1px dashed #cbd5e1;" data-gjs-type="text">[ Logo Here ]</div>
                    </td>
                    <td id="ia6q" style="width: 30%; vertical-align: top; text-align: right;">
    <h1 id="i8pgu" style="margin: 0; color: #0f172a; font-size: 36px; text-transform: uppercase; letter-spacing: 2px;">INVOICE</h1>
    <p id="i9xt1" style="margin-top: 10px; color: #64748b; font-size: 14px; line-height: 1.6;">
        <strong>Invoice #:</strong> <span data-variable="invoice_no" class="gjs-variable-tag">{{ invoice_no }}</span><br>
        <strong>Type:</strong> <span data-variable="invoice_type" class="gjs-variable-tag" style="text-transform: capitalize;">{{ invoice_type }}</span><br>
        <strong>Period:</strong> <span data-variable="billing_period" class="gjs-variable-tag">{{ billing_period }}</span><br>
        <strong>Date:</strong> <span data-variable="invoice_date" class="gjs-variable-tag">{{ invoice_date }}</span><br>
        <strong>Due Date:</strong> <span data-variable="invoice_duedate" class="gjs-variable-tag" style="color: #ef4444; font-weight: bold;">{{ invoice_duedate }}</span><br>
        <strong>Status:</strong> <span data-variable="invoice_status" class="gjs-variable-tag" style="text-transform: uppercase; font-weight: bold; background-color: #fef2f2; color: #b91c1c; padding: 2px 6px; border-radius: 4px;">{{ invoice_status }}</span>
    </p>
</td>
                </tr>
            </table>
        `
    },

    {
        id: 'invoice-bill-to',
        label: 'Bill To / From',
        category: 'Invoice Elements',
        content: `
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 30px;">
            <tr>
                <td style="width: 50%; vertical-align: top; padding-right: 20px;">
                    <h4 style="margin: 0 0 10px 0; color: #64748b; font-size: 12px; text-transform: uppercase;" data-gjs-type="text">Billed To:</h4>
                    <p style="margin: 0 0 5px 0; font-weight: bold; color: #0f172a; font-size: 16px;" data-gjs-type="text">${makeVar('tenant_name')}</p>
                    <p style="margin: 0 0 2px 0; color: #475569; font-size: 14px;" data-gjs-type="text"><strong>Property:</strong> ${makeVar('property_unit_details')}</p>
                    <p style="margin: 0 0 2px 0; color: #475569; font-size: 14px;" data-gjs-type="text"><strong>Phone:</strong> ${makeVar('tenant_phone')}</p>
                    <p style="margin: 0 0 2px 0; color: #475569; font-size: 14px;" data-gjs-type="text"><strong>Email:</strong> ${makeVar('tenant_email')}</p>
                </td>
                
                <td style="width: 50%; vertical-align: top; padding-left: 20px;">
                    <h4 style="margin: 0 0 10px 0; color: #64748b; font-size: 12px; text-transform: uppercase;" data-gjs-type="text">Pay To:</h4>
                    <p style="margin: 0 0 5px 0; font-weight: bold; color: #0f172a; font-size: 16px;" data-gjs-type="text">${makeVar('owner_name')}</p>
                    <p style="margin: 0 0 2px 0; color: #475569; font-size: 14px;" data-gjs-type="text"><strong>Phone:</strong> ${makeVar('owner_phone')}</p>
                    <p style="margin: 0 0 2px 0; color: #475569; font-size: 14px;" data-gjs-type="text"><strong>Email:</strong> ${makeVar('owner_email')}</p>
                </td>
            </tr>
        </table>
    `
    },

    // 3. 核心收费明细表
    {
        id: 'invoice-items-table',
        label: 'Items Table',
        category: 'Invoice Elements',
        content: `
            <table style="width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 14px;">
                <thead>
                    <tr style="background-color: #f8fafc; border-bottom: 2px solid #cbd5e1;">
                        <th style="padding: 12px 15px; text-align: left; color: #334155;" data-gjs-type="text">Description</th>
                        <th style="padding: 12px 15px; text-align: center; color: #334155; width: 15%;" data-gjs-type="text">Qty</th>
                        <th style="padding: 12px 15px; text-align: right; color: #334155; width: 20%;" data-gjs-type="text">Unit Price</th>
                        <th style="padding: 12px 15px; text-align: right; color: #334155; width: 20%;" data-gjs-type="text">Amount</th>
                    </tr>
                </thead>
                <tbody id="dynamic-invoice-tbody">
                    <tr style="border-bottom: 1px solid #e2e8f0; background-color: #f0fdf4;">
                        <td colspan="4" style="padding: 20px; text-align: center; color: #166534; font-weight: bold; border: 1px dashed #bbf7d0;" data-gjs-type="text">
                            ⚙️ Dynamic Invoice Items Will Appear Here
                        </td>
                    </tr>
                </tbody>
            </table>
        `
    },



    // 5. 支付方式 / 银行信息
    {
        id: 'invoice-payment-info',
        label: 'Payment Info ',
        category: 'Invoice Elements',
        content: `
            <div style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-left: 4px solid #3b82f6; padding: 15px; margin-bottom: 20px;">
                <h4 style="margin: 0 0 10px 0; color: #0f172a; font-size: 14px;" data-gjs-type="text">Payment Instructions</h4>
                <p style="margin: 0 0 5px 0; font-size: 13px; color: #475569;" data-gjs-type="text">Please make the payment via Bank Transfer to:</p>
                <ul style="margin: 0; padding-left: 20px; font-size: 13px; color: #0f172a; font-weight: 500;">
                    <li data-gjs-type="text">Bank: <strong>Maybank</strong></li>
                    <li data-gjs-type="text">Account Name: <strong>[Company/Owner Name]</strong></li>
                    <li data-gjs-type="text">Account No: <strong>[1234567890]</strong></li>
                </ul>
            </div>
        `
    },

    // 6. 底部附言/条款
    {
        id: 'invoice-notes',
        label: 'Terms & Notes ',
        category: 'Invoice Elements',
        content: `
            <p style="font-size: 12px; color: #64748b; text-align: center; border-top: 1px solid #e2e8f0; padding-top: 20px; margin-top: 40px;" data-gjs-type="text">
                Payment is due within 7 days. Late payments may be subject to a 5% late fee penalty. <br>
                Thank you for your business!
            </p>
        `
    },

    // 7. 公司详情头部
    {
        id: 'invoice-company-details',
        label: 'Company & Invoice Info',
        category: 'Invoice Elements',
        content: `
            <table style="width: 100%; border-collapse: collapse; margin-bottom: 30px; font-size: 14px; color: #334155;">
                <tr>
                    <td style="width: 50%; vertical-align: top; line-height: 1.6;">
                        <div data-gjs-type="text">
                            <strong style="color: #0f172a; font-size: 16px;">[Your Company Name]</strong><br>
                            [Street Address]<br>
                            [City, State, Zip Code]<br>
                            Phone: [Phone Number]<br>
                            Email: [Email Address]<br>
                            Website: [Company Website]
                        </div>
                    </td>
                    
                    <td style="width: 50%; vertical-align: top;">
                        <table style="width: 100%; border-collapse: collapse; text-align: right;">
                            <tr>
                                <td style="padding-bottom: 8px; font-weight: bold; color: #64748b; width: 60%;"><div data-gjs-type="text">Date:</div></td>
                                <td style="padding-bottom: 8px; color: #0f172a; width: 40%;"><div data-gjs-type="text">${makeVar('issue_date')}</div></td>
                            </tr>
                            <tr>
                                <td style="padding-bottom: 8px; font-weight: bold; color: #64748b;"><div data-gjs-type="text">Invoice No:</div></td>
                                <td style="padding-bottom: 8px; color: #0f172a;"><div data-gjs-type="text">${makeVar('invoice_number')}</div></td>
                            </tr>
                            <tr>
                                <td style="padding-bottom: 8px; font-weight: bold; color: #64748b;"><div data-gjs-type="text">Due Date:</div></td>
                                <td style="padding-bottom: 8px; color: #0f172a; font-weight: bold;"><div data-gjs-type="text">${makeVar('due_date')}</div></td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        `
    },

    {
        id: 'invoice-payment-methods',
        label: 'Payment Methods',
        category: 'Invoice Elements',
        content: `
        <div style="margin-top: 30px; border-top: 1px solid #e2e8f0; padding-top: 15px;">
            <h4 style="margin: 0 0 10px 0; color: #0f172a; font-size: 14px; text-transform: uppercase;">Payment Methods</h4>
            <table style="width: 100%; font-size: 14px; color: #475569;">
                <tr>
                    <td style="width: 50%; vertical-align: top;">
                        <p style="margin: 0 0 5px 0;"><strong>Bank Transfer:</strong></p>
                        <p style="margin: 0;">Bank: Maybank</p>
                        <p style="margin: 0;">Account Name: Anysio Properties Sdn Bhd</p>
                        <p style="margin: 0;">Account No: 1234-5678-9012</p>
                    </td>
                    <td style="width: 50%; vertical-align: top;">
                        <p style="margin: 0 0 5px 0;"><strong>E-Wallet / DuitNow:</strong></p>
                        <p style="margin: 0;">TNG / DuitNow ID: 012-3456789</p>
                        <p style="margin: 0; margin-top: 5px; color: #64748b; font-style: italic;">* Please include Invoice No. as the payment reference.</p>
                    </td>
                </tr>
            </table>
        </div>
    `
    },

    // 合併後的：備註與總計金額區 (Remarks & Totals) - 統一黑色字體版
    {
        id: 'invoice-remarks-totals',
        label: 'Remarks & Totals',
        category: 'Invoice Elements',
        content: `
        <table style="width: 100%; border-collapse: collapse; margin-top: 20px; margin-bottom: 40px;">
            <tr>
                <td style="width: 50%; vertical-align: top; padding-right: 30px;">
                    <div style="padding: 15px; background-color: #f8fafc; border-left: 4px solid #cbd5e1;">
                        <h4 style="margin: 0 0 10px 0; color: #0f172a; font-size: 14px; text-transform: uppercase;" data-gjs-type="text">Remarks:</h4>
                        <p style="margin: 0; color: #64748b; font-size: 14px; line-height: 1.6;" data-gjs-type="text">
                            ${makeVar('remarks')}
                        </p>
                    </div>
                </td>
                
                <td style="width: 50%; vertical-align: top;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
                        <tr>
                            <td style="padding: 8px 15px; text-align: right; color: #475569;" data-gjs-type="text">Subtotal:</td>
                            <td style="padding: 8px 15px; text-align: right; color: #0f172a; width: 45%;" data-gjs-type="text">RM ${makeVar('total_amount')}</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 15px; text-align: right; color: #475569; border-bottom: 1px solid #e2e8f0;" data-gjs-type="text">Tax (0%):</td>
                            <td style="padding: 8px 15px; text-align: right; color: #0f172a; width: 45%; border-bottom: 1px solid #e2e8f0;" data-gjs-type="text">RM 0.00</td>
                        </tr>
                        <tr>
                            <td style="padding: 15px 15px 8px 15px; text-align: right; font-weight: bold; color: #0f172a;" data-gjs-type="text">Total Amount:</td>
                            <td style="padding: 15px 15px 8px 15px; text-align: right; font-weight: bold; color: #0f172a;" data-gjs-type="text">RM ${makeVar('total_amount')}</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 15px; text-align: right; color: #0f172a;" data-gjs-type="text">Amount Paid:</td>
                            <td style="padding: 8px 15px; text-align: right; color: #0f172a;" data-gjs-type="text">- RM ${makeVar('amount_paid')}</td>
                        </tr>
                        <tr>
                            <td style="padding: 15px; text-align: right; font-weight: bold; font-size: 18px; color: #0f172a;" data-gjs-type="text">Balance Due:</td>
                            <td style="padding: 15px; text-align: right; font-weight: bold; font-size: 18px; color: #0f172a;" data-gjs-type="text">RM ${makeVar('amount_balance')}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    `
    }
];

export default invoiceBlocks;