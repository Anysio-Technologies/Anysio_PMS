import { smartScan } from './meter-scan.js';
import { meterWalk } from './meter-walk.js';
import { tariffCalculation, scaledDecimal, formatDecimal, formatMoney } from './utility-decimal.js';

const draftFields = ['previous', 'previousDate', 'current', 'rate', 'revision', 'eventId', 'reprice', 'billAmount', 'billReference', 'scanId'];
const draftFingerprint = row => JSON.stringify(draftFields.map(field => field === 'reprice' ? !!row[field] : String(row[field] ?? '')));

const comparedPlaces = { previous: 3, current: 3, rate: 6, billAmount: 2 };
/** 12.5 and 12.500 are the same reading. */
const sameValue = (field, a, b) => {
    const [first, second] = [String(a ?? '').trim(), String(b ?? '').trim()];
    if (first === second) return true;
    const places = comparedPlaces[field], scaled = places === undefined ? null : scaledReading(first, places);
    return scaled !== null && first !== '' && second !== '' && scaled === scaledReading(second, places);
};

export function scaledReading(value, places) {
    const text = String(value ?? '').trim();
    if (!new RegExp(`^(?:\\d+(?:\\.\\d{0,${places}})?|\\.\\d{1,${places}})$`).test(text)) return null;
    const [whole, fraction = ''] = text.split('.');
    return BigInt(whole || '0') * 10n ** BigInt(places) + BigInt(fraction.padEnd(places, '0'));
}

export function resolveReadingTariff(plan, row, date) {
    if (!plan) return row.tariff;
    if (!row.reprice && row.savedTariff?.tariff_version_id) return row.savedTariff;
    const assignments = plan.assignments.filter(a => a.service_id === row.id);
    let id = plan.default;
    for (const assignment of assignments) if (assignment.effective_from <= date) id = assignment.tariff_id;
    const versions = plan.versions[id] || [];
    const tariff = versions.find(v => v.effective_date && v.effective_date <= date);
    if (!tariff) return { ...(versions[0] || {}), billable: false, review_reason: 'No tariff is effective for this reading date.' };
    if (row.previousDate && (tariff.effective_date > row.previousDate || assignments.some(a => a.effective_from > row.previousDate && a.effective_from <= date))) {
        return { ...tariff, billable: false, review_reason: 'The tariff changes inside this interval. Intermediate readings or an actual provider bill are required.' };
    }
    return tariff;
}

export function calculateWaterReading(row) {
    const previous = scaledReading(row.previous, 3), current = scaledReading(row.current, 3);
    const hasPrevious = row.previous !== '' && row.previous !== null;
    const hasCurrent = row.current !== '' && row.current !== null;
    let usage = null, formatted = null;
    if (hasPrevious && hasCurrent) {
        if (previous === null || current === null) return { usage: null, amount: null, error: 'Enter valid readings (up to 3 decimals).' };
        const event = (row.events || []).find(e => e.id === row.eventId);
        if (event) {
            if (event.type === 'rollover') {
                const capacity = scaledReading(event.capacity, 3);
                if (capacity === null || capacity <= previous || capacity <= current || current >= previous) return { usage: null, amount: null, error: 'Check rollover capacity and readings.' };
                usage = capacity - previous + current;
            } else {
                const closing = scaledReading(event.old_closing, 3), opening = scaledReading(event.new_opening, 3);
                if (closing === null || opening === null || closing < previous || current < opening) return { usage: null, amount: null, error: 'Check meter replacement/reset readings.' };
                usage = closing - previous + current - opening;
            }
        } else usage = current - previous;
        formatted = formatDecimal(usage, 3);
    }
    if (row.rate !== '' && row.rate !== null) {
        if (usage === null) return { usage: formatted, amount: null, error: '' };
        const rate = scaledReading(row.rate, 6);
        if (rate === null) return { usage: formatted, amount: null, error: 'Enter a valid rate (up to 6 decimals).' };
        const cents = usage < 0n ? -((-usage * rate + 5000000n) / 10000000n) : (usage * rate + 5000000n) / 10000000n;
        if (cents > 2147483647n || cents < -2147483647n) return { usage: formatted, amount: null, error: 'Calculated amount exceeds the supported limit.' };
        return { usage: formatted, amount: Number(cents), error: '' };
    }
    if (!row.tariff) return { usage: formatted, amount: null, error: '' };
    if (row.tariff.billable === false) return { usage: formatted, amount: null, error: row.tariff.review_reason || 'Official reference is unverified; select a contractual landlord tariff or request verification.' };
    const result = tariffCalculation(row.tariff, formatted, row.billAmount);
    return { usage: formatted, amount: result?.amount ?? null, error: result || formatted === null ? '' : 'Check the assigned water tariff.' };
}

/** Each status the page shows, its badge and the filter tab it belongs to. */
export const readingStatuses = {
    todo: { label: 'To do', tab: 'todo', badge: 'bg-gray-100 text-gray-700 border-gray-200' },
    bill: { label: 'Enter bill', tab: 'todo', badge: 'bg-amber-100 text-amber-800 border-amber-200' },
    check: { label: 'Check reading', tab: 'check', badge: 'bg-rose-100 text-rose-800 border-rose-200' },
    unclear: { label: 'Digit unclear', tab: 'check', badge: 'bg-amber-100 text-amber-800 border-amber-200' },
    unsaved: { label: 'Not saved', tab: 'done', badge: 'bg-amber-100 text-amber-800 border-amber-200' },
    photo: { label: 'From photo', tab: 'done', badge: 'bg-blue-100 text-blue-800 border-blue-200' },
    saved: { label: 'Saved', tab: 'done', badge: 'bg-emerald-100 text-emerald-800 border-emerald-200' },
    fixed: { label: 'Fixed charge', tab: 'done', badge: 'bg-gray-100 text-gray-700 border-gray-200' },
    invoiced: { label: 'Invoiced', tab: 'done', badge: 'bg-indigo-100 text-indigo-800 border-indigo-200' },
};

// Smart Scan check kinds shown with their own badge text.
const scanLabels = { lower: 'Lower than last', high: 'Check usage', wrong: 'Wrong meter?', reused: 'Photo used before', unclear: 'Digit unclear', same: 'Same as last' };

export function utilityReadings(config = {}) {
    // Walk Round has getters: copy them as getters (a spread would read each one once and keep a fixed value).
    return Object.defineProperties(readingsState(config), Object.getOwnPropertyDescriptors(meterWalk(config.smartScan || {})));
}

function readingsState(config) {
    return {
        ...smartScan(config.smartScan || {}),
        rows: [], rowsById: {}, hierarchy: config.hierarchy || [], previousDate: '', selectedIds: [],
        selectedProperty: config.building || '', manageMeters: false,
        // Large sites render one page of units at a time; all rows stay loaded so totals, drafts and saving are unchanged.
        filterTerm: '', page: 1, pageSize: config.pageSize || 50,
        // Status tabs keep the meters they listed when chosen, so a meter does not vanish while its reading is typed.
        statusFilter: 'all', statusFilterIds: null,
        // The meter open in the check panel (photo, history, meter event, provider bill).
        checkRowId: '', checkShake: false, scanPanelOpen: false,
        draftRetained: false,
        // Typed readings that were not saved because someone saved the meter first, or it changed.
        notices: [],
        readingDate: config.readingDate || '', commonRate: '', flatOverrideConfirmed: false, submitting: false,
        init() {
            if (this.selectedProperty && !this.buildingOptions.some(option => option.value === this.selectedProperty)) this.selectedProperty = '';
            this.rows = (config.rows || []).map(row => ({ scanId: '', scan: null, scanBusy: false, ...row }));
            this.rows.forEach(row => this.syncRow(row));
            this.addNotices(config.notices);
            this.rowsById = Object.fromEntries(this.rows.map(row => [row.id, row]));
            this.selectedIds = (config.selectedIds || []).filter(id => this.rowsById[id]);
            this.restoreDraft();
            this.restoreRows(config.oldRows);
            if (config.draftKey) this.persistDraft();
            this.walkInit();
        },
        /** Remembers the values just received from the server, which drafts are compared with and discarding goes back to. */
        syncRow(row) {
            row.server = Object.fromEntries(draftFields.filter(field => Object.hasOwn(row, field)).map(field => [field, row[field]]));
            row.original = this.signature(row);
        },
        useServerValues(row) {
            for (const field of draftFields) {
                if (Object.hasOwn(row.server, field)) row[field] = row.server[field];
                else delete row[field];
            }
        },
        /**
         * Puts typed readings back. Whoever saved first is kept: when a meter was saved after the draft was typed, the draft
         * is dropped for the saved reading. A draft always takes the server's newest revision, or it could never be saved.
         * @param ownSaves meters this page saved itself; what was typed after that is a newer edit, not an old one
         */
        restoreRows(entries, ownSaves = new Set()) {
            if (!Array.isArray(entries)) return;
            for (const old of entries) {
                const row = Object.hasOwn(this.rowsById, old?.id) ? this.rowsById[old.id] : null;
                if (!row) continue;
                const { server } = row, changed = Object.hasOwn(old, 'revision') && old.revision !== server.revision;
                if (row.locked || (changed && row.hasReading && !ownSaves.has(row.id))) {
                    this.useServerValues(row);
                    this.noticeDropped(row, old);
                    continue;
                }
                for (const field of draftFields) if (Object.hasOwn(old, field)) row[field] = old[field] ?? '';
                if (!changed) continue;
                row.revision = server.revision;
                if (row.previousLocked) row.previous = server.previous;
                if (row.previousDateLocked) row.previousDate = server.previousDate;
                if (row.eventId && !row.events?.some(event => event.id === row.eventId)) row.eventId = server.eventId ?? '';
            }
        },
        noticeDropped(row, old) {
            const typed = String(old.current ?? ''), differs = field => Object.hasOwn(old, field) && !sameValue(field, old[field], row.server[field]);
            if (typed === '' && String(old.billAmount ?? '') === '') return;
            if ((typed === '' || !differs('current')) && !['previous', 'previousDate', 'rate', 'eventId', 'billAmount', 'billReference'].some(differs)) return;
            this.addNotices([{ id: row.id, label: row.label, reason: row.locked ? 'locked' : 'saved', saved: String(row.server.current ?? ''), typed }]);
        },
        addNotices(notices) {
            for (const notice of notices || []) {
                if (!notice.same) this.notices = [...this.notices.filter(entry => entry.id !== notice.id), notice];
            }
        },
        noticeText({ reason, saved, typed }) {
            const otherOnly = typed === '' || sameValue('current', saved, typed);
            if (reason === 'changed') return 'Its previous reading, meter event or tariff changed after you opened this page.'
                + (typed !== '' ? ' Your reading ' + typed + ' is still in the list.' : '') + ' Check it, then save again.';
            const kept = saved === '' ? '' : saved + ' was saved first and is kept. ';
            const lost = otherOnly ? 'The other details you entered were not saved.' : 'You typed ' + typed + ', which was not saved.';
            return kept + lost + (reason === 'locked' ? ' This meter is invoiced, shared between tenants or has a later reading, so it can\'t be changed here.'
                : ' To change it, edit the reading and save again.');
        },
        draftStorage() {
            return config.storage ?? (typeof window !== 'undefined' ? window.sessionStorage : null);
        },
        openInvoicePreview() {
            const url = new URL(window.location.href);
            if (!url.searchParams.has('preview_invoices')) return;
            url.searchParams.delete('preview_invoices');
            window.history.replaceState(window.history.state, '', url.toString());
            const navigation = window.performance?.getEntriesByType?.('navigation')?.[0]?.type;
            if (navigation === 'reload' || navigation === 'back_forward') return;
            this.$nextTick(() => this.$dispatch('open-water-invoice-preview'));
        },
        restoreDraft() {
            if (!config.draftKey) return;
            try {
                const cached = JSON.parse(this.draftStorage()?.getItem(config.draftKey) || 'null');
                if (cached?.version !== 1 || !Array.isArray(cached.rows)) return;
                const saved = config.savedDraft && config.savedDraft.scope === config.draftScope
                    && config.savedDraft.readingDate === cached.readingDate && Array.isArray(config.savedDraft.rows)
                    ? config.savedDraft.rows : [];
                const remaining = cached.rows.filter(row => !saved?.some(entry => entry.id === row.id && draftFingerprint(entry) === draftFingerprint(row)));
                if (!remaining.length && (cached.rows.length || saved.length)) { this.draftStorage()?.removeItem(config.draftKey); return; }
                this.restoreRows(remaining, new Set(saved.map(entry => entry.id).filter(id => !config.savedDraft.leftOut?.includes(id))));
                if (!Array.isArray(config.oldRows) && typeof cached.readingDate === 'string') this.readingDate = cached.readingDate;
                if (!config.building && this.buildingOptions.some(option => option.value === cached.property)) this.selectedProperty = cached.property;
            } catch {
                this.draftRetained = false;
            }
        },
        persistDraft() {
            if (!config.draftKey) return false;
            try {
                const storage = this.draftStorage();
                if (!storage) return false;
                const rows = this.rows.filter(row => !row.locked && (this.isDirty(row) || this.signature(row) !== row.original)).map(row => Object.fromEntries([
                    ['id', row.id], ...draftFields.filter(field => Object.hasOwn(row, field)).map(field => [field, row[field] ?? '']),
                ]));
                const hasDraft = rows.length > 0 || this.readingDate !== (config.readingDate || '');
                if (hasDraft) storage.setItem(config.draftKey, JSON.stringify({ version: 1, rows,
                    readingDate: this.readingDate, property: this.selectedProperty }));
                else storage.removeItem(config.draftKey);
                this.draftRetained = hasDraft;
                return true;
            } catch {
                this.draftRetained = false;
                return false;
            }
        },
        discardDraft() {
            this.rows.forEach(row => this.useServerValues(row));
            this.readingDate = config.readingDate || '';
            this.persistDraft();
        },
        signature(row) { return JSON.stringify([row.previous, row.previousDate, row.current, row.rate, row.eventId, row.reprice, row.billAmount, row.billReference, row.scanId || '']); },
        isDirty(row) {
            if (row.locked) return false;
            // Applying shared dates/rates must not create blank readings for every meter.
            const original = JSON.parse(row.original);
            if (row.status === 'Not entered' && row.current === '' && row.previous === original[0] && !row.billAmount && !row.eventId && !row.reprice) return false;
            return row.rebased || this.signature(row) !== row.original;
        },
        get hasChanges() { return this.rows.some(row => this.isDirty(row)); },
        readingRow(node) { return this.rowsById[node.rowId] || null; },
        get buildingOptions() {
            return this.hierarchy.filter(node => node.level === 0).map(node => ({ value: node.key.replace(/^property-/, ''), label: node.label }));
        },
        get visibleHierarchy() {
            if (!this.selectedProperty) return this.hierarchy;
            let building = '';
            return this.hierarchy.filter(node => {
                if (node.level === 0) building = node.key.replace(/^property-/, '');
                return building === this.selectedProperty;
            });
        },
        /**
         * Units (with their rooms) matching the search, as groups so a unit is never split from its rooms.
         * A property heading is only its own group when it has a meter or no units; otherwise it is shown above its units.
         */
        get filteredGroups() {
            const term = this.filterTerm.trim().toLowerCase();
            const matches = node => {
                const row = this.readingRow(node);
                return [node.label, row?.label, row?.meter].some(value => String(value ?? '').toLowerCase().includes(term));
            };
            const groups = [];
            let property = null;
            this.visibleHierarchy.forEach((node, index) => {
                if (node.level === 0) {
                    property = node;
                    const hasUnits = this.visibleHierarchy[index + 1] && this.visibleHierarchy[index + 1].level > 0;
                    if (node.rowId || !hasUnits) groups.push({ property, nodes: [node] });
                    return;
                }
                if (node.level === 1 || !groups.length || groups[groups.length - 1].nodes[0].level === 0) groups.push({ property, nodes: [] });
                groups[groups.length - 1].nodes.push(node);
            });
            const searched = term ? groups.filter(group => group.nodes.some(matches) || (group.property && matches(group.property))) : groups;
            if (!this.statusFilterIds) return searched;
            // A unit heading stays above its matching rooms; other meters outside the tab are hidden.
            const keep = node => !node.rowId || node.level === 1 || this.statusFilterIds.has(node.rowId);
            return searched.map(group => ({ ...group, nodes: group.nodes.filter(keep) }))
                .filter(group => group.nodes.some(node => node.rowId && this.statusFilterIds.has(node.rowId)));
        },
        get pageCount() { return Math.max(1, Math.ceil(this.filteredGroups.length / this.pageSize)); },
        get pagedHierarchy() {
            const page = Math.min(this.page, this.pageCount);
            const nodes = [];
            let heading = null;
            for (const group of this.filteredGroups.slice((page - 1) * this.pageSize, page * this.pageSize)) {
                // Show each property heading once per page, above its first unit.
                if (group.nodes[0].level === 0) heading = group.property;
                else if (group.property && group.property !== heading) { nodes.push(group.property); heading = group.property; }
                nodes.push(...group.nodes);
            }
            return nodes;
        },
        setFilter(value) { this.filterTerm = String(value ?? ''); this.page = 1; },
        goToPage(page) { this.page = Math.min(Math.max(1, page), this.pageCount); },
        get visibleRows() {
            const ids = new Set(this.visibleHierarchy.map(node => node.rowId));
            return this.hierarchy.length ? this.rows.filter(row => ids.has(row.id)) : this.rows;
        },
        meterProgress(rows) {
            const meters = rows.filter(row => !['fixed', 'actual_bill'].includes(this.profile(row)?.calculation));
            const entered = meters.filter(row => row.current !== '' && row.current !== null).length;
            return { total: meters.length, entered, remaining: meters.length - entered,
                percent: meters.length ? Math.round(entered * 100 / meters.length) : 0 };
        },
        get progress() { return this.meterProgress(this.rows); },
        get propertyProgress() { return this.meterProgress(this.visibleRows); },
        get changedCount() { return this.rows.filter(row => this.isDirty(row)).length; },
        selectProperty(value) {
            if (value !== this.selectedProperty) { this.selectedProperty = value; this.selectedIds = []; this.page = 1; this.setStatusFilter(this.statusFilter); }
        },
        /** One status per meter, for its badge, the status tabs and the check panel. */
        rowStatus(row) {
            if (!row) return 'todo';
            if (row.invoiced) return 'invoiced';
            const kind = row.scan?.check?.kind || '';
            if (['lower', 'high', 'wrong', 'reused'].includes(kind)) return 'check';
            if (['unclear', 'same'].includes(kind)) return 'unclear';
            if (!row.locked && (this.entryError(row) || this.unsavedCredit(row))) return 'check';
            const method = this.profile(row)?.calculation;
            if (method === 'fixed') return 'fixed';
            if (method === 'actual_bill' && !row.locked && (row.billAmount === '' || row.billAmount == null)) return 'bill';
            if (row.current === '' || row.current === null || row.current === undefined) return row.locked ? 'saved' : 'todo';
            if (this.isDirty(row) || row.needsSave) return row.scan ? 'photo' : 'unsaved';
            return 'saved';
        },
        rowBadge(row) {
            const status = this.rowStatus(row);
            const label = ['check', 'unclear'].includes(status) && scanLabels[row.scan?.check?.kind] ? scanLabels[row.scan.check.kind]
                : status === 'check' && !this.entryError(row) ? scanLabels.lower : readingStatuses[status].label;
            return { status, label, classes: readingStatuses[status].badge };
        },
        /** A lower reading is billed as a credit; until it is saved the page asks for a second look, in case it was typed wrong. */
        isCredit(row) {
            const usage = this.calculation(row).usage;
            return usage !== null && usage.startsWith('-');
        },
        unsavedCredit(row) { return this.isDirty(row) && this.isCredit(row); },
        creditMessage(row) {
            const { usage, amount } = this.calculation(row);
            return 'Lower than the last reading (' + row.previous + '). Usage is ' + usage + ' m³'
                + (amount !== null && amount < 0 ? ', so the invoice will show a credit of ' + this.money(amount) : '')
                + '. If this is right, save it. If the meter was replaced, reset or went past its highest number, record a meter event instead.';
        },
        needsCheck(row) { return readingStatuses[this.rowStatus(row)].tab === 'check'; },
        /** What the check panel says about the meter: the photo check, or why the reading can't be used. */
        statusMessage(row) {
            if (!row) return '';
            if (row.scan?.check?.message && row.scan.check.kind !== 'ok' && row.scan.check.kind !== 'lower') return row.scan.check.message;
            if (!row.locked && this.entryError(row)) return this.entryError(row);
            if (!row.locked && this.isCredit(row)) return this.creditMessage(row);
            if (row.scan?.check?.kind === 'lower') return row.scan.check.message;
            if (this.rowStatus(row) === 'bill') return 'Enter the provider bill amount and reference for this meter.';
            return '';
        },
        get statusCounts() {
            const counts = { all: 0, todo: 0, check: 0, done: 0 };
            for (const row of this.visibleRows) { counts.all++; counts[readingStatuses[this.rowStatus(row)].tab]++; }
            return counts;
        },
        setStatusFilter(tab) {
            this.statusFilter = tab;
            this.statusFilterIds = tab === 'all' ? null
                : new Set(this.visibleRows.filter(row => readingStatuses[this.rowStatus(row)].tab === tab).map(row => row.id));
            this.page = 1;
        },
        get checkRow() { return this.checkRowId ? this.rowsById[this.checkRowId] || null : null; },
        openCheck(row) { if (row) this.checkRowId = row.id; },
        closeCheck() { this.checkRowId = ''; },
        shakeCheck() { this.checkShake = true; setTimeout(() => { this.checkShake = false; }, 400); },
        /** The next meter (in list order, across pages) that still needs a look, after the open one. */
        get nextCheckRow() {
            const ids = this.visibleHierarchy.map(node => node.rowId).filter(id => id && this.rowsById[id]);
            const start = ids.indexOf(this.checkRowId);
            const order = [...ids.slice(start + 1), ...ids.slice(0, Math.max(start, 0))];
            const id = order.find(rowId => this.needsCheck(this.rowsById[rowId]));
            return id ? this.rowsById[id] : null;
        },
        openNextCheck() { const next = this.nextCheckRow; if (next) this.checkRowId = next.id; else this.closeCheck(); },
        get selectedMeters() { return this.rows.filter(row => this.selectedIds.includes(row.id)); },
        get allSelected() { return this.visibleRows.length > 0 && this.visibleRows.every(row => this.selectedIds.includes(row.id)); },
        toggleAllMeters(checked) { this.selectedIds = checked ? this.visibleRows.map(row => row.id) : []; },
        applyRate() { this.rows.filter(row => !row.locked && !['fixed', 'actual_bill'].includes(this.profile(row)?.calculation)).forEach(row => { row.rate = this.commonRate; }); },
        applyPreviousDate() {
            this.visibleRows.filter(row => !row.locked && !row.previousDateLocked).forEach(row => { row.previousDate = this.previousDate; });
        },
        nextField(event) {
            const fields = [...event.target.closest('table').querySelectorAll('[data-reading-field]')]
                .filter(field => !field.disabled && !field.readOnly);
            const index = fields.indexOf(event.target);
            if (index >= 0 && fields[index + 1]) return fields[index + 1].focus();
            // Last field on this page: continue on the next page.
            if (index >= 0 && this.page < this.pageCount) {
                const table = event.target.closest('table');
                this.goToPage(this.page + 1);
                this.$nextTick(() => table.querySelector('[data-reading-field]:not([disabled]):not([readonly])')?.focus());
            }
        },
        profile(row) { return resolveReadingTariff(config.tariffPlan, row, this.readingDate); },
        needsRecalculation(row) {
            if (row.locked || !row.recordId) return false;
            if (row.reprice) return true;
            const assigned = resolveReadingTariff(config.tariffPlan, { ...row, reprice: true }, this.readingDate);
            if (!assigned?.tariff_version_id || !assigned.billable) return false;
            return !row.savedTariff?.billable || row.calculationNeedsRepair
                || row.savedTariff.tariff_version_id !== assigned.tariff_version_id;
        },
        calculation(row) { return calculateWaterReading({ ...row, tariff: this.profile(row) }); },
        error(row) {
            const calculation = this.calculation(row);
            if (calculation.error) return calculation.error;
            if (row.previousDate && row.previousDate > this.readingDate) return 'Check the previous reading date.';
            return '';
        },
        entryError(row) {
            if (this.manageMeters) return this.error(row);
            const reading = calculateWaterReading({ ...row, tariff: null, rate: '' });
            if (reading.error) return reading.error;
            return row.current !== '' && row.current !== null && row.previousDate && row.previousDate >= this.readingDate
                ? 'The current reading date must be after the previous reading date.' : '';
        },
        get ready() { return this.rows.filter(row => !row.locked && this.calculation(row).amount !== null && !this.error(row)).length; },
        get total() { return this.rows.reduce((sum, row) => sum + (this.calculation(row).amount ?? 0), 0); },
        money: formatMoney,
        formatReadingDate(value) { return value ? value.split('-').reverse().join('/') : '—'; },
        get payload() {
            const visibleIds = new Set(this.visibleRows.map(row => row.id));
            return JSON.stringify(this.rows.filter(row => {
                const method = this.profile(row)?.calculation;
                const entered = (row.current !== '' && row.current !== null) || (row.previous !== '' && row.previous !== null) || method === 'fixed' || (method === 'actual_bill' && row.billAmount !== '' && row.billAmount != null);
                const visible = visibleIds.has(row.id);
                const valuesChanged = this.isDirty(row) && (row.rebased || this.signature(row) !== row.original);
                const automaticFixedCharge = method === 'fixed' && row.status === 'Not entered';
                return !row.locked && entered && (valuesChanged || (visible && (this.isDirty(row) || row.needsSave || automaticFixedCharge)));
            }).map(({ id, previous, previousDate, current, rate, revision, eventId = '', reprice = false, billAmount = '', billReference = '', scanId = '' }) =>
                ({ id, previous, previousDate, current, rate, revision, eventId, reprice, billAmount, billReference, scanId: scanId || null })));

        },
    };
}

export function utilityAllocationEditor(sourceAmount, from, to, leases, submeters, initialRows = [], initialMethod = 'equal') {
    return {
        method: initialMethod, rows: initialRows.length ? initialRows : [], leases, submeters,
        addVacancy() { this.rows.push({ lease_id: '', weight: '1', amount: '', from_date: from, to_date: to, submeter_reading_id: '' }); },
        addLease() { this.rows.push({ lease_id: '', weight: '1', amount: '', from_date: from, to_date: to, submeter_reading_id: '' }); },
        useAllLeases() { this.rows = leases.map(lease => ({ lease_id: lease.id, weight: '1', amount: '', from_date: lease.from, to_date: lease.to, submeter_reading_id: '' })); },
        get result() {
            // A credit is shared exactly like a charge of the same size.
            const credit = Number(sourceAmount) < 0, source = BigInt(sourceAmount) * (credit ? -1n : 1n);
            const signed = amounts => amounts.map(amount => credit ? -Number(amount) : Number(amount));
            const keys = this.rows.map(row => row.lease_id || 'landlord');
            if (!keys.length || new Set(keys).size !== keys.length) return null;
            let weights = this.rows.map(row => {
                if (this.method === 'equal') return 1n;
                if (this.method === 'occupants') {
                    if (!/^\d+$/.test(String(row.weight))) return null;
                    const duration = Math.round((Date.parse(row.to_date + 'T00:00:00Z') - Date.parse(row.from_date + 'T00:00:00Z')) / 86400000);
                    if (!Number.isFinite(duration) || duration <= 0) return null;
                    const days = BigInt(duration);
                    return BigInt(row.weight) * days;
                }
                if (this.method === 'percentage') return scaledDecimal(row.weight, 6);
                if (this.method === 'submeter') return scaledDecimal(row.lease_id ? this.submeters[row.submeter_reading_id] : row.weight, 3);
                return 1n;
            });
            if (this.method === 'manual') {
                const amounts = this.rows.map(row => scaledDecimal(row.amount, 2, credit));
                return amounts.some(a => a === null || (credit && a > 0n)) || amounts.reduce((a, b) => a + b, 0n) !== BigInt(sourceAmount) ? null : amounts.map(Number);
            }
            if (weights.some(w => w === null || w <= 0n)) return null;
            const total = weights.reduce((a, b) => a + b, 0n);
            if (this.method === 'percentage' && total !== 100000000n) return null;
            const amounts = weights.map(w => source * w / total);
            const remaining = Number(source - amounts.reduce((a, b) => a + b, 0n));
            const indices = weights.map((w, index) => ({ index, remainder: source * w % total, key: keys[index] }));
            indices.sort((a, b) => a.remainder === b.remainder ? (a.key < b.key ? -1 : 1) : (a.remainder > b.remainder ? -1 : 1));
            indices.slice(0, remaining).forEach(item => amounts[item.index]++);
            return signed(amounts);
        },
        money: formatMoney,
    };
}
