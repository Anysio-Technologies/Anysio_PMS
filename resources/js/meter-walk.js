// Smart Scan Walk Round: walk a building meter by meter, take one photo each and go straight on to the next meter.
// Photos are kept on the phone (IndexedDB) until the server has them, read in the background two at a time, and each
// reading that passes the checks is saved at once, so nothing is lost when the page, the phone or the signal goes.

const DB_NAME = 'anysio-meter-walk';
const STORE = 'photos';
const PARALLEL = 2;
const RETRY_MS = 20000;

/** A building's metered water meters in walking order: the saved order first, then the page's usual order. */
export function walkOrder(rows, hierarchy, building) {
    const position = new Map();
    let inBuilding = false;
    for (const node of hierarchy || []) {
        if (node.level === 0) inBuilding = node.key === 'property-' + building;
        if (inBuilding && node.rowId && !position.has(node.rowId)) position.set(node.rowId, position.size);
    }
    const meters = (rows || []).filter(row => row.billingMethod === 'metered' && !row.locked && row.propertyId === building);
    const place = row => position.has(row.id) ? position.get(row.id) : Number.MAX_SAFE_INTEGER;
    const order = row => (row.roundOrder === null || row.roundOrder === undefined || row.roundOrder === '') ? Number.MAX_SAFE_INTEGER : Number(row.roundOrder);
    return meters.slice().sort((a, b) => order(a) - order(b) || place(a) - place(b)).map(row => row.id);
}

/** The list with one item moved up (-1) or down (+1); unchanged at either end. */
export function moveItem(list, index, delta) {
    const target = index + delta;
    if (index < 0 || index >= list.length || target < 0 || target >= list.length) return list;
    const copy = list.slice();
    [copy[index], copy[target]] = [copy[target], copy[index]];
    return copy;
}

/** The list with one item taken out of one place and put in another (a drag). */
export function moveTo(list, from, to) {
    if (from === to || from < 0 || to < 0 || from >= list.length || to >= list.length) return list;
    const copy = list.slice();
    copy.splice(to, 0, ...copy.splice(from, 1));
    return copy;
}

/** Where a dragged meter lands: the number of other meters whose middle is above the finger. */
export function dropIndex(middles, y) {
    let index = 0;
    while (index < middles.length && y > middles[index]) index++;
    return index;
}

/** No signal, a busy server or Smart Scan briefly unavailable: try again later. Other refusals will not change. */
export function retryable(error) {
    return !error?.status || error.status === 408 || error.status === 429 || error.status >= 500;
}

/** A reading as typed: digits with up to 3 decimals. */
export function validReading(value) {
    return /^(?:\d+(?:\.\d{0,3})?|\.\d{1,3})$/.test(String(value ?? '').trim());
}

function openStore() {
    return new Promise((resolve, reject) => {
        if (typeof indexedDB === 'undefined') return reject(new Error('No IndexedDB'));
        const request = indexedDB.open(DB_NAME, 1);
        request.onupgradeneeded = () => request.result.createObjectStore(STORE);
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

function inStore(db, mode, work) {
    return new Promise((resolve, reject) => {
        const transaction = db.transaction(STORE, mode);
        const request = work(transaction.objectStore(STORE));
        transaction.oncomplete = () => resolve(request?.result);
        transaction.onerror = () => reject(transaction.error);
        transaction.onabort = () => reject(transaction.error);
    });
}

/** Photos kept on the phone until uploaded; in memory only where the browser has no IndexedDB (private windows). */
function photoStore(scope) {
    const memory = new Map();
    let db = null;
    const ready = openStore().then(found => { db = found; }).catch(() => { db = null; });
    const key = rowId => scope + '|' + rowId;
    return {
        ready,
        get kept() { return !!db; },
        async put(rowId, record) {
            await ready;
            if (db) await inStore(db, 'readwrite', store => store.put(record, key(rowId)));
            else memory.set(key(rowId), record);
        },
        async get(rowId) {
            await ready;
            return db ? inStore(db, 'readonly', store => store.get(key(rowId))) : memory.get(key(rowId));
        },
        async remove(rowId, token = null) {
            await ready;
            const record = await this.get(rowId);
            if (!record || (token && record.token !== token)) return;
            if (db) await inStore(db, 'readwrite', store => store.delete(key(rowId)));
            else memory.delete(key(rowId));
        },
        async rowIds() {
            await ready;
            const prefix = scope + '|';
            const keys = db ? await inStore(db, 'readonly', store => store.getAllKeys(IDBKeyRange.bound(prefix, prefix + '￿'))) : [...memory.keys()];
            return keys.filter(found => String(found).startsWith(prefix)).map(found => String(found).slice(prefix.length));
        },
    };
}

/** State and actions mixed into utilityReadings() when Smart Scan can read photos. */
export function meterWalk(options = {}) {
    let photos = null;
    let retryTimer = null;
    const stateKey = 'meter-walk:' + (options.scope || '');
    return {
        walkOpen: false, walkStep: 'setup', walkBuilding: '', walkOrder: [], walkIndex: 0, walkOrderChanged: false,
        walkStatus: {}, walkTyping: false, walkTyped: '', walkOnline: true, walkActive: 0, walkQueue: [], walkTokens: {},
        walkReviewId: '', walkNotice: '', walkPhotosKept: true, walkPendingTyped: {}, walkReviewOriginal: '', walkDragId: '', walkOrderSaving: false,

        walkInit() {
            if (!options.enabled || !options.available) return;
            photos = photoStore(options.scope || '');
            this.walkOnline = typeof navigator === 'undefined' || navigator.onLine !== false;
            if (typeof window !== 'undefined') {
                window.addEventListener('online', () => { this.walkOnline = true; this.walkQueue.forEach(item => { item.after = 0; }); this.walkPump(); });
                window.addEventListener('offline', () => { this.walkOnline = false; });
            }
            // A photo read earlier but not saved yet (for example one marked to check) comes back from the server.
            for (const row of this.rows) {
                if (row.pendingScan && !row.scan && (row.current === '' || row.current === null)) this.applyScan(row, row.pendingScan);
            }
            const saved = this.walkSavedState();
            if (saved) {
                this.walkBuilding = saved.building;
                this.walkOrder = saved.order.filter(id => this.rowsById[id]);
                this.walkIndex = Math.min(saved.index || 0, Math.max(0, this.walkOrder.length - 1));
                this.walkStep = this.walkOrder.length ? (saved.step === 'review' ? 'review' : 'walk') : 'setup';
                for (const [id, value] of Object.entries(saved.typed || {})) {
                    const row = this.rowsById[id];
                    if (row && !row.locked && validReading(value)) { row.current = value; row.scanId = ''; this.walkSave(id, true); }
                }
                // Readings read before the page closed that passed the checks are saved now.
                for (const id of this.walkOrder) {
                    const row = this.rowsById[id];
                    if (row?.scan && row.scan.check?.kind === 'ok' && row.scanId && this.walkStateOf(row) !== 'saved' && !this.walkQueue.some(item => item.rowId === id)) this.walkSave(id);
                }
            }
            photos.ready.then(async () => {
                this.walkPhotosKept = photos.kept;
                for (const id of await photos.rowIds()) {
                    if (this.walkTokens[id] !== undefined) continue; // Taken on this page already, so already on its way.
                    if (!this.rowsById[id] || this.rowsById[id].locked) { await photos.remove(id); continue; }
                    const record = await photos.get(id);
                    this.walkTokens[id] = record?.token;
                    this.walkSetStatus(id, 'waiting');
                    this.walkQueue.push({ rowId: id, kind: 'photo', token: record?.token });
                }
                this.walkPump();
            });
        },
        walkSavedState() {
            try {
                const saved = JSON.parse(window.localStorage.getItem(stateKey) || 'null');
                return saved?.version === 1 && Array.isArray(saved.order) ? saved : null;
            } catch { return null; }
        },
        walkPersist() {
            try {
                window.localStorage.setItem(stateKey, JSON.stringify({ version: 1, building: this.walkBuilding, order: this.walkOrder,
                    index: this.walkIndex, step: this.walkStep, typed: this.walkPendingTyped }));
            } catch { /* Storage full or blocked: the photos and the server still keep the work. */ }
        },

        get walkBuildings() {
            return this.buildingOptions.map(option => ({ ...option, count: walkOrder(this.rows, this.hierarchy, option.value).length }))
                .filter(option => option.count > 0);
        },
        get walkBuildingLabel() { return this.buildingOptions.find(option => option.value === this.walkBuilding)?.label || ''; },
        get walkRows() { return this.walkOrder.map(id => this.rowsById[id]).filter(Boolean); },
        get walkCurrent() { return this.walkRows[this.walkIndex] || null; },
        walkStateOf(row) {
            if (!row) return 'todo';
            const status = this.walkStatus[row.id]?.state;
            if (status) return status;
            if (row.scan && row.scan.check?.kind !== 'ok') return 'check';
            if (!this.isDirty(row) && row.status !== 'Not entered' && row.current !== '' && row.current !== null) return 'saved';
            return 'todo';
        },
        walkCount(state) { return this.walkRows.filter(row => this.walkStateOf(row) === state).length; },
        get walkBusy() { return this.walkRows.filter(row => ['waiting', 'reading', 'saving'].includes(this.walkStateOf(row))).length; },
        get walkCheckRows() { return this.walkRows.filter(row => ['check', 'failed'].includes(this.walkStateOf(row))); },
        get walkSavedRows() { return this.walkRows.filter(row => this.walkStateOf(row) === 'saved'); },
        get walkBusyRows() { return this.walkRows.filter(row => ['waiting', 'reading', 'saving'].includes(this.walkStateOf(row))); },
        get walkTodoRows() { return this.walkRows.filter(row => this.walkStateOf(row) === 'todo'); },
        get walkUnsaved() {
            return this.walkRows.filter(row => this.walkStateOf(row) !== 'saved' && !['waiting', 'reading', 'saving'].includes(this.walkStateOf(row))
                && row.current !== '' && row.current !== null && validReading(row.current));
        },
        get walkReviewRow() { return this.rowsById[this.walkReviewId] || null; },
        walkSetStatus(id, state, message = '') {
            this.walkStatus = { ...this.walkStatus, [id]: { state, message } };
        },
        walkMessage(row) {
            const status = this.walkStatus[row?.id];
            return status?.message || row?.scan?.check?.message || row?.scan?.numberNote || '';
        },

        openWalk() {
            this.walkOpen = true;
            if (!this.walkOrder.length) this.walkStep = 'setup';
            if (!this.walkBuilding && this.walkBuildings.length === 1) this.chooseWalkBuilding(this.walkBuildings[0].value);
        },
        closeWalk() { this.walkOpen = false; this.walkTyping = false; this.walkPersist(); },
        chooseWalkBuilding(value) {
            this.walkBuilding = value;
            this.walkOrder = value ? walkOrder(this.rows, this.hierarchy, value) : [];
            this.walkOrderChanged = false;
            this.walkIndex = 0;
        },
        moveWalkMeter(index, delta) {
            const moved = moveItem(this.walkOrder, index, delta);
            if (moved !== this.walkOrder) { this.walkOrder = moved; this.walkOrderChanged = true; }
        },
        /**
         * Drag a meter by its handle, with a finger or the mouse. The list follows the finger, and scrolls by itself
         * near the top or bottom edge, so a meter can go from the top to the bottom of a long list in one move.
         */
        startWalkDrag(event, id) {
            if (event.button > 0 || this.walkDragId) return;
            event.preventDefault();
            const list = event.currentTarget.closest('ol');
            const scroller = list?.closest('main');
            if (!list || !scroller) return;
            this.walkDragId = id;
            let pointerY = event.clientY;
            let frame = 0;
            const reorder = () => {
                const others = [...list.querySelectorAll('[data-walk-meter]')].filter(item => item.dataset.walkMeter !== id);
                const to = dropIndex(others.map(item => { const box = item.getBoundingClientRect(); return box.top + box.height / 2; }), pointerY);
                const moved = moveTo(this.walkOrder, this.walkOrder.indexOf(id), to);
                if (moved !== this.walkOrder) { this.walkOrder = moved; this.walkOrderChanged = true; }
            };
            const edgeScroll = () => {
                const box = scroller.getBoundingClientRect();
                const edge = 64;
                const speed = pointerY < box.top + edge ? -(box.top + edge - pointerY) / 4 : (pointerY > box.bottom - edge ? (pointerY - box.bottom + edge) / 4 : 0);
                if (speed) { scroller.scrollTop += speed; reorder(); }
                frame = requestAnimationFrame(edgeScroll);
            };
            const move = moveEvent => { pointerY = moveEvent.clientY; reorder(); };
            const end = () => {
                cancelAnimationFrame(frame);
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', end);
                window.removeEventListener('pointercancel', end);
                this.walkDragId = '';
            };
            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', end);
            window.addEventListener('pointercancel', end);
            frame = requestAnimationFrame(edgeScroll);
        },
        async startWalk() {
            if (!this.walkOrder.length) return;
            if (this.walkOrderChanged) await this.saveWalkOrder();
            const first = this.walkRows.findIndex(row => this.walkStateOf(row) === 'todo');
            this.walkIndex = first >= 0 ? first : 0;
            this.walkStep = 'walk';
            this.walkTyping = false;
            this.walkPersist();
        },
        async saveWalkOrder() {
            this.walkOrderSaving = true;
            try {
                const response = await fetch(options.orderUrl, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': options.csrf },
                    body: JSON.stringify({ management_user_id: options.managerId || '', meters: this.walkOrder }) });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(data.message || 'The walking order could not be saved.');
                this.walkOrder.forEach((id, index) => { if (this.rowsById[id]) this.rowsById[id].roundOrder = index + 1; });
                this.walkOrderChanged = false;
                this.walkNotice = '';
            } catch (error) {
                // The walk still uses the new order on this phone; only next month's starting order is not kept yet.
                this.walkNotice = (error.message || 'The walking order could not be saved.') + ' This walk uses the new order; save it again from Change Order later.';
            } finally {
                this.walkOrderSaving = false;
            }
        },
        walkGo(index) {
            this.walkIndex = Math.min(Math.max(0, index), Math.max(0, this.walkOrder.length - 1));
            this.walkTyping = false; this.walkTyped = '';
            this.walkStep = 'walk';
            this.walkPersist();
        },
        walkNext() {
            this.walkTyping = false; this.walkTyped = '';
            if (this.walkIndex >= this.walkOrder.length - 1) this.walkStep = 'review';
            else this.walkIndex++;
            this.walkPersist();
        },
        walkBack() { if (this.walkIndex > 0) this.walkGo(this.walkIndex - 1); },
        walkToReview() { this.walkTyping = false; this.walkStep = 'review'; this.walkPersist(); },
        walkMeterAt(id) { this.walkReviewId = ''; this.walkGo(this.walkOrder.indexOf(id)); },

        /** The photo is kept on the phone first, then the walk moves on at once; reading happens in the background. */
        async walkPhoto(file, rowId = null) {
            const row = rowId ? this.rowsById[rowId] : this.walkCurrent;
            if (!file || !row || row.locked) return;
            const token = Date.now() + '-' + Math.random().toString(36).slice(2);
            this.walkTokens[row.id] = token;
            this.walkSetStatus(row.id, 'waiting');
            this.walkQueue = this.walkQueue.filter(item => item.rowId !== row.id);
            if (!rowId) this.walkNext();
            try {
                await photos.put(row.id, { token, file, name: file.name || 'meter.jpg', type: file.type, takenAt: new Date().toISOString() });
            } catch {
                this.walkNotice = 'This phone could not keep the photo. Keep this page open until it is read.';
            }
            this.walkQueue.push({ rowId: row.id, kind: 'photo', token, file });
            this.walkPump();
        },
        walkType() {
            const row = this.walkCurrent;
            const value = String(this.walkTyped ?? '').trim();
            if (!row) return;
            if (!validReading(value)) { window.showErrorModal?.('Type the reading as a number with up to 3 decimals, for example 1234.567.', 'Reading not saved'); return; }
            // A typed reading replaces any photo of this meter still waiting to be read.
            this.walkDropPhoto(row.id);
            row.current = value; row.scanId = ''; row.scan = null;
            this.persistDraft?.();
            this.walkSave(row.id, true);
            this.walkNext();
        },
        /** Forgets a meter's photo in the walk: not sent, read or saved any more. */
        walkDropPhoto(id) {
            this.walkTokens[id] = null;
            this.walkQueue = this.walkQueue.filter(item => item.rowId !== id);
            photos?.remove(id).catch(() => {});
            if (this.walkStatus[id] && this.walkStatus[id].state !== 'saved') {
                const { [id]: dropped, ...rest } = this.walkStatus;
                this.walkStatus = rest;
            }
        },
        /** Remove Photo in the review window: Cancel must not bring the photo's reading back. */
        async walkReviewRemovePhoto() {
            const row = this.walkReviewRow;
            if (!await this.removePhoto(row)) return;
            this.walkReviewOriginal = row.current;
            this.$nextTick?.(() => document.getElementById('meter-walk-review-reading')?.focus());
        },
        walkSave(id, typed = false) {
            this.walkQueue = this.walkQueue.filter(item => !(item.rowId === id && item.kind === 'save'));
            this.walkSetStatus(id, 'saving');
            // Kept on the phone until the server has it, so a typed reading survives the page closing.
            if (typed) this.walkPendingTyped = { ...this.walkPendingTyped, [id]: this.rowsById[id]?.current ?? '' };
            this.walkQueue.push({ rowId: id, kind: 'save', typed });
            this.walkPersist();
            this.walkPump();
        },
        walkPump() {
            clearTimeout(retryTimer);
            while (this.walkActive < PARALLEL) {
                const index = this.walkQueue.findIndex(item => !item.after || item.after <= Date.now());
                if (index < 0) break;
                const [item] = this.walkQueue.splice(index, 1);
                this.walkActive++;
                (item.kind === 'photo' ? this.walkReadPhoto(item) : this.walkSaveRow(item))
                    .finally(() => { this.walkActive--; this.walkPersist(); this.walkPump(); });
            }
            this.walkWait();
        },
        walkRetryLater(item) {
            this.walkQueue.push({ ...item, after: Date.now() + RETRY_MS });
        },
        /** Waits for the earliest item that is due again; the signal coming back sends everything at once. */
        walkWait() {
            clearTimeout(retryTimer);
            const due = this.walkQueue.filter(item => item.after).map(item => item.after);
            if (due.length) retryTimer = setTimeout(() => this.walkPump(), Math.max(0, Math.min(...due) - Date.now()) + 50);
        },
        async walkReadPhoto(item) {
            const row = this.rowsById[item.rowId];
            if (!row || this.walkTokens[item.rowId] !== item.token) return;
            let file = item.file;
            if (!file) {
                const record = await photos.get(item.rowId).catch(() => null);
                if (!record || record.token !== item.token) return;
                file = record.file instanceof File ? record.file : new File([record.file], record.name || 'meter.jpg', { type: record.type || record.file?.type || 'image/jpeg' });
            }
            this.walkSetStatus(row.id, 'reading');
            try {
                const result = await this.postScan(file, row.id);
                if (this.walkTokens[row.id] !== item.token) return; // A newer photo of this meter was taken meanwhile.
                this.applyScan(row, result);
                this.persistDraft?.();
                await photos.remove(row.id, item.token).catch(() => {});
                if (row.scan?.check?.kind === 'ok' && row.current !== '' && row.current !== null) this.walkSave(row.id);
                else this.walkSetStatus(row.id, 'check');
            } catch (error) {
                if (this.walkTokens[row.id] !== item.token) return;
                if (retryable(error)) {
                    this.walkSetStatus(row.id, 'waiting', this.walkOnline ? '' : 'No signal. The photo is kept on this phone and is sent when the signal is back.');
                    this.walkRetryLater({ ...item, file });
                } else {
                    await photos.remove(row.id, item.token).catch(() => {});
                    this.walkSetStatus(row.id, 'failed', error.message);
                }
            }
        },
        async walkSaveRow(item) {
            const row = this.rowsById[item.rowId];
            if (!row || row.locked) return;
            const body = new FormData();
            body.append('management_user_id', options.managerId || '');
            body.append('month', options.month || '');
            body.append('reading_date', this.readingDate || '');
            const { id, previous, previousDate, current, rate, revision, eventId = '', reprice = false, billAmount = '', billReference = '', scanId = '' } = row;
            body.append('readings', JSON.stringify([{ id, previous, previousDate, current, rate, revision, eventId, reprice, billAmount, billReference, scanId: scanId || null }]));
            try {
                const response = await fetch(options.saveUrl, { method: 'POST', body, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': options.csrf } });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) throw Object.assign(new Error(data.message || 'This reading could not be saved.'), { status: response.status });
                const leftOut = (data.leftOut || []).find(entry => entry.id === row.id && !entry.same);
                for (const fresh of data.rows || []) {
                    const saved = this.rowsById[fresh.id];
                    if (!saved) continue;
                    Object.assign(saved, fresh, { scanId: '', scanBusy: false });
                    this.syncRow(saved);
                    if (saved.scan) saved.scan = { ...saved.scan, open: false };
                    // Nothing is saved for it yet, so the reading stays to be checked with the new details.
                    if (leftOut?.reason === 'changed' && saved === row) Object.assign(saved, { current, scanId });
                }
                if (leftOut) this.addNotices([leftOut]);
                this.walkSetStatus(row.id, leftOut ? 'check' : 'saved', leftOut ? this.noticeText(leftOut) : '');
                this.walkForgetTyped(row.id);
                this.persistDraft?.();
            } catch (error) {
                if (retryable(error)) {
                    this.walkSetStatus(row.id, 'saving', this.walkOnline ? '' : 'No signal. The reading is kept on this phone and is saved when the signal is back.');
                    this.walkRetryLater(item);
                } else {
                    this.walkForgetTyped(row.id);
                    this.walkSetStatus(row.id, 'check', error.message);
                }
            }
        },
        walkForgetTyped(id) {
            if (!Object.hasOwn(this.walkPendingTyped, id)) return;
            const { [id]: _, ...rest } = this.walkPendingTyped;
            this.walkPendingTyped = rest;
        },

        openWalkReview(id) {
            this.walkReviewId = id;
            this.walkReviewOriginal = this.rowsById[id]?.current ?? '';
            this.$dispatch('open-modal', 'meter-walk-review');
        },
        /** Cancel and X leave the reading as it was before the window opened. */
        cancelWalkReview() {
            const row = this.walkReviewRow;
            if (row && !row.locked) row.current = this.walkReviewOriginal;
            this.$dispatch('close-modal', 'meter-walk-review');
        },
        walkReviewSave() {
            const row = this.walkReviewRow;
            if (!row) return;
            if (!validReading(row.current)) { window.showErrorModal?.('Type the reading as a number with up to 3 decimals, or take the photo again.', 'Reading not saved'); return; }
            this.walkSave(row.id);
            this.$dispatch('close-modal', 'meter-walk-review');
        },
        walkSaveAll() {
            for (const row of this.walkUnsaved) this.walkSave(row.id);
        },
        finishWalk() {
            if (this.walkBusy) return;
            try { window.localStorage.removeItem(stateKey); } catch { /* nothing kept */ }
            this.walkOpen = false; this.walkStep = 'setup'; this.walkOrder = []; this.walkBuilding = ''; this.walkIndex = 0; this.walkStatus = {}; this.walkPendingTyped = {};
        },
    };
}
