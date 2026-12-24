// One place for the sign-in reminders (alerts, install app, passkey, advance payment).
// Each reminder component reports whether it applies; this store shows only one of them
// as a card at a time, and keeps every open one in the Reminders menu until it is done.
export const REMINDER_ORDER = ['advance-payment', 'notifications', 'install-app', 'passkey'];

export function reminderStore({ loginKey = '', userId = '', delay = 3000 } = {}, storage = null, timers = globalThis) {
    const storageKey = `anysio.reminders.later.${userId}`;

    const readLater = () => {
        try {
            const saved = JSON.parse(storage?.getItem(storageKey) || 'null');
            return saved?.loginKey === loginKey && Array.isArray(saved.ids) ? saved.ids : [];
        } catch {
            return [];
        }
    };

    return {
        items: {},
        later: [],
        current: null,
        hint: false,
        pulse: false,
        menuOpen: false,
        ready: false,
        shownThisPage: false,
        timer: null,
        hintTimer: null,

        init() {
            try { storage ??= globalThis.localStorage; } catch { storage = null; }
            this.later = readLater();
            this.timer = timers.setTimeout(() => { this.ready = true; this.pick(); }, delay);
        },

        // Called by each reminder component with its current state.
        set(id, available, details = {}) {
            if (!REMINDER_ORDER.includes(id)) return;
            const existing = this.items[id];
            // Components report from x-effect, so only write on a real change to avoid re-running effects in a loop.
            if (available && existing && existing.title === details.title && existing.summary === details.summary) return;
            if (!available && !existing) return;
            if (available) this.items = { ...this.items, [id]: { id, ...details } };
            else if (this.items[id]) {
                const { [id]: _removed, ...rest } = this.items;
                this.items = rest;
            }
            if (!available && this.current === id) this.current = null;
            if (available && this.ready && this.current === null && !this.shownThisPage) this.pick();
        },

        get list() {
            return REMINDER_ORDER.filter(id => this.items[id]).map(id => this.items[id]);
        },

        get count() {
            return this.list.length;
        },

        // Shows the first open reminder the user has not put off during this login.
        // At most one card opens by itself per page, so the page is never covered by a stack.
        pick() {
            if (this.shownThisPage || this.current !== null) return;
            const next = this.list.find(item => !this.later.includes(item.id));
            if (!next) return;
            this.current = next.id;
            this.shownThisPage = true;
        },

        isShown(id) {
            return this.current === id;
        },

        // Later and X: keep it in Reminders, stop it opening by itself for the rest of this login.
        putOff(id = this.current) {
            if (!id) return;
            if (!this.later.includes(id)) this.later = [...this.later, id];
            try { storage?.setItem(storageKey, JSON.stringify({ loginKey, ids: this.later })); } catch { /* Kept for this page only. */ }
            if (this.current === id) this.current = null;
            this.hint = true;
            this.pulse = true;
            timers.clearTimeout(this.hintTimer);
            this.hintTimer = timers.setTimeout(() => { this.hint = false; this.pulse = false; }, 5000);
        },

        // Opened from the Reminders menu: show that card even if it was put off.
        open(id) {
            if (!this.items[id]) return;
            this.menuOpen = false;
            this.hint = false;
            this.current = id;
        },

        toggleMenu() {
            this.menuOpen = !this.menuOpen;
            if (this.menuOpen) { this.hint = false; this.pulse = false; }
        },
    };
}
