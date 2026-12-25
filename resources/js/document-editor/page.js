import { availableGroups, sampleValues, variableLabel } from '../editor/variables';
import { lookCss, parseLook } from './look';
import { maintenanceInvoiceRows } from '../maintenance-invoice-rows';
import { sampleReportRow } from '../reports/document';
import { sampleStatement, statementRows } from '../statement-rows';
import { replaceTemplateVariables, fillTemplateImages } from '../template-variable-replacement';

const DRAFT_PREFIX = 'template-draft:';
const PICTURE_LIMIT = 300 * 1024;
const ITEM_DOCUMENTS = ['invoice', 'maintenance_invoice', 'receipt', 'refund', 'statement', 'report'];

/** A colour as #rrggbb, the only form a colour picker takes. */
function hex(color) {
    const parts = /^rgba?\((\d+), (\d+), (\d+)/.exec(color || '');
    return parts ? `#${parts.slice(1).map(part => Number(part).toString(16).padStart(2, '0')).join('')}` : /^#[\da-f]{6}$/i.test(color) ? color : '';
}

const cellOf = editor => ['tableCell', 'tableHeader'].filter(type => editor.isActive(type)).map(type => editor.getAttributes(type))[0];

/** Two sample items in the shape Anysio prints them. */
function sampleItems(body) {
    if (body.id.includes('maintenance')) {
        return maintenanceInvoiceRows([
            { job: 'Main door handle', qty: 1, unit_price: '80.00', amount: '80.00' },
            { job: 'Repair toilet door', qty: 2, unit_price: '75.00', amount: '150.00' },
        ]);
    }
    if (body.id.includes('report')) return sampleReportRow;
    if (body.id.includes('statement')) return statementRows(sampleStatement);
    const line = body.id.includes('refund') ? 'border: 1px solid #cbd5e1; padding: 10px;' : 'border: 0; border-bottom: 1px solid #e2e8f0; padding: 12px 15px;';
    const rows = body.id.includes('refund')
        ? [['1', 'Deposit Collected (RCP-0001)', '1', 'RM 2,000.00'], ['2', 'Cleaning', '1', 'RM 150.00']]
        : [['Monthly Rental', '1', 'RM 800.00', 'RM 800.00'], ['Management Fee', '1', 'RM 50.00', 'RM 50.00']];
    const aligns = body.id.includes('refund') ? ['left', 'left', 'center', 'right'] : ['left', 'center', 'right', 'right'];
    return rows.map(row => `<tr>${row.map((text, index) => `<td style="${line} text-align: ${aligns[index]}">${text}</td>`).join('')}</tr>`).join('');
}

/** Remove saved drafts once the server has stored the template. */
export function clearTemplateDrafts() {
    try {
        Object.keys(localStorage).filter(key => key.startsWith(DRAFT_PREFIX)).forEach(key => localStorage.removeItem(key));
    } catch {
        // Browser storage can be switched off; there is nothing to clear then.
    }
}

/**
 * The page that creates and edits every document template. The editor itself stays outside Alpine's
 * reactive data: wrapping it in a proxy breaks it.
 */
export function documentEditor({ category, source = '', standard = '', activeOwners = [], draftKey, sample = {}, hidden = [], maxLength, unsaved = false }) {
    let editor;
    let tools;
    let draftTimer;
    let replaceConfirmed = false;
    const groups = availableGroups(category, hidden);
    const values = sampleValues(category, sample);
    const accountLogo = /^(https?:|\/)/.test(sample.user_company_logo || '') ? sample.user_company_logo : null;

    return {
        ready: false,
        saving: false,
        dirty: false,
        converted: false,
        draft: null,
        search: '',
        hasDetails: groups.length > 0,
        hasItems: ITEM_DOCUMENTS.includes(category),
        state: {},
        preview: { html: '', original: false, noLogo: false },

        async init() {
            try {
                tools = await import('./editor');
                editor = tools.createEditor({
                    element: this.$refs.paper,
                    logoUrl: accountLogo,
                    category,
                    onChange: changed => this.changed(changed),
                    onPicture: file => this.addPicture(file),
                });
                if (source.trim()) {
                    this.converted = !tools.isWordTemplate(source);
                    const content = this.converted
                        ? await this.convert(source)
                        : tools.savedBody(source);
                    this.load(content);
                }
                this.ready = true;
                this.refresh();
                // After a refused save the page already holds the newest text.
                if (unsaved) this.dirty = true;
                else this.findDraft();
            } catch (error) {
                console.error(error);
                window.showErrorModal('The editor could not open. Check your internet connection and reload the page.', 'Editor not loaded');
            }
            window.addEventListener('beforeunload', event => {
                if (this.dirty && !this.saving) event.preventDefault();
            });
        },

        convert: html => tools.convertBlockDocument(html, window.documentLayout.documentHtml, { values, logoUrl: accountLogo }),

        /** The standard layout as editor content; the newer ones are already written for this editor. */
        standardContent: async () => tools.isWordTemplate(standard)
            ? tools.savedBody(standard)
            : tools.convertBlockDocument(standard, window.documentLayout.documentHtml, { values, logoUrl: accountLogo }),

        load(content) {
            // Loading a document is not something to undo or to warn about.
            editor.chain().setMeta('addToHistory', false).setContent(content, { emitUpdate: false }).run();
            this.dirty = false;
            clearTimeout(draftTimer);
        },

        changed(documentChanged) {
            if (!this.ready) return;
            this.refresh();
            if (!documentChanged) return;
            this.dirty = true;
            clearTimeout(draftTimer);
            draftTimer = setTimeout(() => this.keepDraft(), 1000);
        },

        refresh() {
            const is = (...args) => editor.isActive(...args);
            const image = is('image') ? editor.getAttributes('image') : null;
            this.state = {
                bold: is('bold'), italic: is('italic'), underline: is('underline'), uppercase: is('uppercase'),
                bullets: is('bulletList'), numbers: is('orderedList'), table: is('table'), image,
                marker: editor.getAttributes('orderedList').marker || 'decimal',
                start: editor.getAttributes('orderedList').start || 1,
                borderless: !!editor.getAttributes('table').borderless,
                align: image ? image.align : ['center', 'right', 'justify'].find(align => is({ textAlign: align })) || 'left',
                block: [1, 2, 3].find(level => is('heading', { level })) || 0,
                size: parseFloat(editor.getAttributes('textStyle').fontSize) || '',
                color: hex(editor.getAttributes('textStyle').color) || '#000000',
                fill: hex(parseLook('cell', cellOf(editor)?.look)['background-color']) || '#ffffff',
                undo: editor.can().undo(), redo: editor.can().redo(),
            };
        },

        /** Run one editor command, for example run('toggleBold'). */
        run(command, ...args) {
            if (this.ready) editor.chain().focus()[command](...args).run();
        },

        setBlock(level) {
            Number(level) ? this.run('setHeading', { level: Number(level) }) : this.run('setParagraph');
        },

        setSize(size) {
            size ? this.run('setFontSize', `${size}pt`) : this.run('unsetFontSize');
        },

        setAlign(align) {
            if (!this.state.image) return this.run('setTextAlign', align);
            this.run('updateAttributes', 'image', { align: align === 'justify' ? 'left' : align });
        },

        setMarker(marker) {
            this.run('updateAttributes', 'orderedList', { marker });
        },

        setStart(value) {
            this.run('updateAttributes', 'orderedList', { start: Math.max(1, parseInt(value, 10) || 1) });
        },

        setColor(color) {
            this.run('setColor', color);
        },

        setFill(color) {
            const look = { ...parseLook('cell', cellOf(editor)?.look), 'background-color': color === '#ffffff' ? '' : color };
            this.run('setCellAttribute', 'look', lookCss(look) || null);
        },

        /** The items table of the standard layout, for a design that has none. */
        async insertItems() {
            const layout = new DOMParser().parseFromString(await this.standardContent(), 'text/html');
            const table = layout.querySelector('tr[data-items]')?.closest('table');
            if (table) this.run('insertContent', table.outerHTML);
        },

        setPictureWidth(width) {
            this.run('updateAttributes', 'image', { width: Number(width) });
        },

        insertDetail(name) {
            if (name.endsWith('_company_logo')) return this.run('insertContent', tools.logoImage(name));
            this.run('insertContent', { type: 'leaseDetail', attrs: { name } });
        },

        insertLetterhead() {
            // A letterhead belongs at the top, wherever the cursor is.
            if (this.ready) editor.chain().insertContentAt(0, tools.letterhead()).focus().run();
        },

        insertSignatures() {
            this.run('insertContent', tools.signatures());
        },

        async addPicture(file) {
            if (!file) return;
            if (!/\.(jpe?g|png)$/i.test(file.name)) {
                return window.showErrorModal('Choose a JPEG or PNG picture.', 'Picture not added');
            }
            try {
                const ready = await window.compressPhoto(file, { maxBytes: PICTURE_LIMIT, maxDimension: 1200 });
                const src = await new Promise((resolve, reject) => {
                    const reader = new FileReader();
                    reader.onload = () => resolve(reader.result);
                    reader.onerror = () => reject(reader.error);
                    reader.readAsDataURL(ready);
                });
                this.run('insertContent', { type: 'image', attrs: { src, alt: file.name.replace(/\.\w+$/, ''), width: 240 } });
            } catch (error) {
                window.showErrorModal(error?.message || 'This picture could not be added. Try a smaller JPEG or PNG.', 'Picture not added');
            }
        },

        get groups() {
            const words = this.search.trim().toLowerCase().split(/\s+/).filter(Boolean);
            return groups.map(group => ({
                label: group.label,
                items: group.items
                    .filter(([, label]) => words.every(word => `${label} ${group.label}`.toLowerCase().includes(word)))
                    .map(([name, label]) => ({ name, label, sample: name.endsWith('_logo') ? 'Picture' : values[name] })),
            })).filter(group => group.items.length);
        },

        async startWith(choice) {
            if (choice === 'outline') this.load(tools.outline());
            if (choice === 'standard') this.load(await this.standardContent());
            this.$dispatch('close-modal', 'template-start');
            this.$nextTick(() => editor.commands.focus('start'));
        },

        filled(html) {
            const text = replaceTemplateVariables(html, values)
                // Variables of older templates have no sample: show their name.
                .replace(/\{\{\s*(\w+)\s*\}\}/g, (match, name) => `[${variableLabel(name, category)}]`);
            const parsed = new DOMParser().parseFromString(text, 'text/html');
            fillTemplateImages(parsed, values);
            parsed.querySelectorAll('tbody[id^="dynamic-"]').forEach(body => { body.innerHTML = sampleItems(body); });
            return parsed.documentElement.innerHTML;
        },

        showPreview(original = false) {
            const html = original ? source : tools.savedHtml(editor.getHTML());
            this.preview = {
                html: window.documentLayout.documentHtml(this.filled(html), { paged: true }),
                original,
                noLogo: html.includes('data-variable="user_company_logo"') && !/^(https?:|\/)/.test(values.user_company_logo),
            };
            this.$dispatch('open-modal', 'template-preview');
        },

        submit(event) {
            const html = tools ? tools.savedHtml(editor.getHTML()) : '';
            const stop = (message, title) => {
                event.preventDefault();
                window.showErrorModal(message, title);
            };
            if (!this.ready) return stop('Wait for the editor to finish loading, then save again.', 'Not ready yet');
            if (editor.isEmpty) return stop('Write the document before you save it.', 'The document is empty');
            if (this.hasItems && !html.includes(`<tbody id="dynamic-${category}-tbody"`)) {
                return stop('The items row is missing, so the charges would not print. Click Items Table to add it.', 'No items table');
            }
            if (html.length > maxLength) return stop('The pictures make this document too large to save. Remove one or use smaller pictures.', 'Document too large');
            this.$refs.html.value = html;
            this.keepDraft();
            if (!replaceConfirmed && activeOwners.includes(event.target.elements.user_id?.value || '')) {
                event.preventDefault();
                return this.$dispatch('open-modal', 'template-replace');
            }
            this.saving = true;
        },

        /** Save although the owner's current template of this kind becomes inactive. */
        confirmReplace() {
            replaceConfirmed = true;
            this.$dispatch('close-modal', 'template-replace');
            this.$refs.form.requestSubmit();
        },

        keepDraft() {
            try {
                localStorage.setItem(DRAFT_PREFIX + draftKey, JSON.stringify({ at: Date.now(), html: editor.getHTML() }));
            } catch {
                // Full or disabled storage must not interrupt writing.
            }
        },

        findDraft() {
            try {
                const draft = JSON.parse(localStorage.getItem(DRAFT_PREFIX + draftKey) || 'null');
                if (draft?.html && tools.savedHtml(draft.html) !== tools.savedHtml(editor.getHTML())) {
                    this.draft = { ...draft, time: new Date(draft.at).toLocaleString('en-GB', { dateStyle: 'short', timeStyle: 'short' }) };
                }
            } catch {
                this.draft = null;
            }
        },

        restoreDraft() {
            this.load(this.draft.html);
            this.dirty = true;
            this.draft = null;
            this.$dispatch('close-modal', 'template-start');
        },

        discardDraft() {
            clearTimeout(draftTimer);
            try { localStorage.removeItem(DRAFT_PREFIX + draftKey); } catch { /* storage is off */ }
            this.draft = null;
        },
    };
}
