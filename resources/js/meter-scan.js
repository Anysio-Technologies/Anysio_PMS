// Smart Scan on the Water Reading Entry page: reads water meter photos and fills readings in for a person to check.
import { compressPhoto } from './photo-compression.js';

const decimal = value => (value === '' || value === null || value === undefined || Number.isNaN(Number(value)) ? null : Number(value));

/**
 * The account's Meter Reading Format (Settings > Utility), as the server sends it: whole_digits kept from the right
 * (null for all) and decimals (0 to 3). Same rule as App\Services\SmartScan\ReadingFormat.
 */
function readingFormat(format) {
    const whole = Number(format?.whole_digits) || null;
    const decimals = format?.decimals === undefined || format?.decimals === null ? 3 : Number(format.decimals);
    return { whole, decimals };
}

/** The black digits the format keeps: the last ones when only some are kept. */
function keptBlack(black, format) {
    const { whole } = readingFormat(format);
    return whole ? String(black).slice(-whole) : String(black);
}

/** The reading as the page shows it: whole cubic metres without leading zeros, then the format's decimals of litres (three by default). */
export function meterValue(black, red, format = null) {
    const { decimals } = readingFormat(format);
    const whole = keptBlack(black, format).replace(/^0+/, '') || '0';
    return decimals ? whole + '.' + String(red).slice(0, decimals).padEnd(decimals, '0') : whole;
}

/**
 * Compares a reading read from a photo with the meter's history. "lower": less than the previous reading.
 * "high": much more used than the month before (over 3 times and over 15 m³ more), or over 100 m³ with no history.
 */
export function usageCheck(previous, earlierPrevious, value) {
    const prev = decimal(previous); const current = decimal(value);
    if (prev === null || current === null) return { kind: '', usage: null, message: '' };
    const usage = Math.round((current - prev) * 1000) / 1000;
    if (usage < 0) return { kind: 'lower', usage, message: 'Lower than the previous reading (' + previous + '). Check the photo.' };
    if (usage === 0) return { kind: 'same', usage, message: 'Same as the previous reading (' + previous + '). If no water was used, this is right. Otherwise check that this is a new photo, not last month\'s.' };
    const earlier = decimal(earlierPrevious);
    const before = earlier !== null && prev >= earlier ? prev - earlier : null;
    if (before !== null && usage > before * 3 && usage - before > 15) {
        return { kind: 'high', usage, message: usage.toFixed(1) + ' m³ used, against ' + before.toFixed(1) + ' m³ the month before. Check the photo.' };
    }
    if (before === null && usage > 100) return { kind: 'high', usage, message: usage.toFixed(1) + ' m³ used. Check the photo.' };
    return { kind: 'ok', usage, message: '' };
}

/** For a reading with one or two hidden black digits: the smallest filling that is not below the previous reading. */
export function suggestion(black, red, previous, format = null) {
    const prev = decimal(previous);
    black = keptBlack(black, format);
    const hidden = (black.match(/\?/g) || []).length;
    if (prev === null || !hidden || hidden > 2 || String(red).slice(0, readingFormat(format).decimals).includes('?') || !/^[0-9?]+$/.test(black)) return null;
    let best = null;
    for (let n = 0; n < 10 ** hidden; n++) {
        const digits = String(n).padStart(hidden, '0').split('');
        const value = meterValue(black.replace(/\?/g, () => digits.shift()), red, format);
        if (Number(value) >= prev && (best === null || Number(value) < Number(best))) best = value;
    }
    return best;
}

/** State and actions mixed into utilityReadings() when the page has Smart Scan. */
export function smartScan(options = {}) {
    return {
        scanEnabled: !!options.enabled, scanAvailable: !!options.available,
        scanTotal: 0, scanDone: 0, scanFailed: 0, scanUnmatched: [], scanDragging: false,
        // Meter photos open in the shared preview window on this page, not in a new tab.
        openReceipt: false, receiptImage: '', receiptUser: '', receiptDate: '', isPdf: false,
        showMeterPhoto(url, row, note = '') {
            if (!url) return;
            this.receiptImage = url; this.receiptUser = row?.location || ''; this.receiptDate = note; this.isPdf = false;
            this.openReceipt = true;
        },
        async postScan(file, serviceId = null) {
            const photo = await compressPhoto(file);
            const body = new FormData();
            body.append('photo', photo);
            body.append('management_user_id', options.managerId || '');
            if (serviceId) body.append('utility_service_id', serviceId);
            if (options.month) body.append('month', options.month);
            const response = await fetch(options.url, { method: 'POST', body, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': options.csrf } });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw Object.assign(new Error(data.message || 'This photo could not be read. Type the reading, or try again.'), { status: response.status });
            return data;
        },
        /** Bulk upload: each photo is matched to its meter by the meter number read from it. One photo at a time. */
        async scanFiles(files) {
            files = Array.from(files || []).filter(file => /^image\//.test(file.type) || /\.(jpe?g|png|webp)$/i.test(file.name));
            if (!files.length || this.scanTotal > this.scanDone) return;
            this.scanTotal = files.length; this.scanDone = 0; this.scanFailed = 0;
            const failed = [];
            for (const file of files) {
                try {
                    const result = await this.postScan(file);
                    const row = result.serviceId ? this.rowsById[result.serviceId] : null;
                    if (row && !row.locked) this.applyScan(row, result);
                    else this.scanUnmatched.push({ name: file.name, result, rowId: '' });
                } catch (error) {
                    this.scanFailed++; failed.push(file.name + ': ' + error.message);
                }
                this.scanDone++;
            }
            if (failed.length) window.showErrorModal?.(failed.join('\n'), 'Some photos could not be read');
            this.persistDraft?.();
        },
        /** Camera button in a meter's row: the photo belongs to that meter, so no matching is needed. */
        async scanRow(row, file) {
            if (!file || row.locked) return;
            row.scanBusy = true;
            try {
                this.applyScan(row, await this.postScan(file, row.id));
                // A reading to check opens its details, with the photo, straight away.
                if (row.scan && row.scan.check.kind !== 'ok') this.openCheck?.(row);
                this.persistDraft?.();
            } catch (error) {
                window.showErrorModal?.(error.message, 'Photo not read');
            } finally {
                row.scanBusy = false;
            }
        },
        assignUnmatched(item) {
            const row = this.rowsById[item.rowId];
            if (!row || row.locked) return;
            this.applyScan(row, item.result);
            this.scanUnmatched = this.scanUnmatched.filter(entry => entry !== item);
            this.persistDraft?.();
        },
        applyScan(row, result) {
            if (result.usedBefore) {
                // The very same photo file was saved with another month's reading: an old photo, so fill nothing.
                const where = result.usedBefore.location ? ' for ' + result.usedBefore.location : '';
                row.scan = { ...result, check: { kind: 'reused', message: 'This photo was already used for the ' + result.usedBefore.month + ' reading' + where + '. Take a new photo of the meter.' }, suggestion: null, open: true };
                return;
            }
            if (result.wrongMeter) {
                // The photo shows another meter's number: keep the row as it was and say which meter it shows.
                const wrong = result.wrongMeter;
                const message = wrong.otherLocation
                    ? 'This photo shows meter ' + wrong.serial + ', which is the meter of ' + wrong.otherLocation + ' (' + wrong.otherNumber + ')' + (wrong.expected ? ', not this row\'s meter ' + wrong.expected + '.' : '. This row has no meter number yet. Check that you photographed the right meter.')
                    : 'This photo shows meter ' + wrong.serial + ', but this row is meter ' + wrong.expected + ', and no meter in your list has number ' + wrong.serial
                        + '. Check that you photographed the right meter. If you did, this row\'s meter number may be typed wrong: correct it under Manage Meters.';
                row.scan = { ...result, check: { kind: 'wrong', message }, suggestion: null, open: true };
                return;
            }
            // One photo belongs to one meter: used here, it leaves the row it was in, or that row could not be saved.
            for (const other of this.rows) if (other !== row && !other.locked && other.scanId === result.id) this.dropScan(other, result);
            row.scanId = result.id;
            if (result.value !== null && result.value !== undefined) row.current = result.value;
            else row.current = '';
            const check = result.value === null || result.value === undefined ? { kind: 'unclear', message: 'A digit could not be read' + (result.unclear ? ': ' + result.unclear : '.') }
                : usageCheck(row.previous, row.monthPrevious !== '' && row.earlierPrevious !== '' ? row.earlierPrevious : '', result.value);
            row.scan = { ...result, check, suggestion: result.value == null ? suggestion(result.black, result.red, row.previous, options.format) : null, open: check.kind !== 'ok' };
        },
        /** The other meter's row, when it is on this page and can still be filled. */
        wrongMeterRow(row) {
            const other = row.scan?.wrongMeter?.otherId ? this.rowsById[row.scan.wrongMeter.otherId] : null;
            return other && !other.locked ? other : null;
        },
        /** Fill the reading into the row of the meter the photo shows. */
        moveScan(row) {
            const other = this.wrongMeterRow(row);
            if (!other) return;
            this.applyScan(other, { ...row.scan, wrongMeter: null });
            row.scan = null;
            this.persistDraft?.();
            const label = 'Current reading for ' + other.location;
            this.$nextTick?.(() => [...document.querySelectorAll('[data-reading-field]')].find(input => input.getAttribute('aria-label') === label)
                ?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        },
        /** The photographed number matches no meter, and the user says it is this row's meter. */
        keepScan(row) {
            if (!row.scan?.wrongMeter || row.scan.wrongMeter.otherId) return;
            const wrong = row.scan.wrongMeter;
            this.applyScan(row, { ...row.scan, wrongMeter: null });
            // Keep the difference in sight: the stored number or the photo is wrong, and only a person can say which.
            row.scan = { ...row.scan, numberNote: 'The photo shows meter number ' + wrong.serial + ', but this row is meter ' + wrong.expected
                + '. You said it is this meter: if the number in the system is wrong, correct it under Manage Meters.', open: true };
            this.persistDraft?.();
        },
        hasPhoto(row) { return !!(row && (row.scan || row.scanId || row.savedScan)); },
        /** Takes an unsaved photo out of the row. A value that came from it goes back to what was saved (or blank); a typed one stays. */
        dropScan(row, scan = row.scan) {
            if (row.scanId && scan && [scan.value, scan.suggestion].some(value => value != null && String(value) === String(row.current))) {
                row.current = row.original ? JSON.parse(row.original)[2] ?? '' : '';
            }
            row.scanId = ''; row.scan = null;
        },
        /** Remove Photo: the reading is typed instead. The server forgets the photo for this meter, so it does not come back. */
        async removePhoto(row) {
            if (!this.hasPhoto(row) || row.locked || row.scanBusy || this.walkStatus?.[row.id]?.state === 'saving') return false;
            const unsaved = row.scan?.id || row.scanId;
            const saved = !!row.savedScan && (!unsaved || unsaved === row.savedScan.id);
            if (saved && !window.confirm('Remove the photo from this saved reading? The reading itself stays until you change it.')) return false;
            row.scanBusy = true;
            try {
                const response = await fetch(options.removeUrl, { method: 'DELETE', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': options.csrf },
                    body: JSON.stringify({ management_user_id: options.managerId, utility_service_id: row.id, month: options.month, saved }) });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(data.message || 'The photo could not be removed. Try again.');
                this.dropScan(row, row.scan || (row.pendingScan?.id === row.scanId ? row.pendingScan : null));
                row.pendingScan = null;
                if (saved) row.savedScan = null;
                this.walkDropPhoto?.(row.id);
                this.persistDraft?.();
                return true;
            } catch (error) {
                window.showErrorModal?.(error instanceof TypeError ? 'No connection. Try again when you are online.' : error.message, 'Photo not removed');
                return false;
            } finally {
                row.scanBusy = false;
            }
        },
        useSuggestion(row) {
            if (row.scan?.suggestion) { row.current = row.scan.suggestion; row.scan = { ...row.scan, check: usageCheck(row.previous, '', row.current), open: false }; }
        },
        scanCounts() {
            const scanned = this.rows.filter(row => row.scan);
            return { filled: scanned.filter(row => row.scan.check.kind === 'ok').length, check: scanned.filter(row => row.scan.check.kind !== 'ok').length };
        },
    };
}
