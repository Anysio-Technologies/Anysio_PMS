/** Billing -> Payment Reminders: tick tenants, review every message, then send. Nothing is sent before the manager presses Send. */
export function paymentReminders(config) {
    return {
        selected: [...config.preselected], sendable: config.sendable,
        drafts: [], batchId: null,
        loadingDrafts: false, sending: false,
        history: [], historyFor: null, loadingHistory: false,
        stage: config.stages[0], language: 'en', templates: JSON.parse(JSON.stringify(config.templates)),

        get allSelected() { return this.sendable.length > 0 && this.sendable.every(id => this.selected.includes(id)); },
        get canSubmit() { return this.drafts.length > 0 && this.drafts.every(draft => draft.message.trim() !== ''); },
        toggleAll() { this.selected = this.allSelected ? [] : [...this.sendable]; },

        async review() {
            if (this.loadingDrafts || !this.selected.length) return;
            this.loadingDrafts = true;
            try {
                const data = await this.request(config.urls.drafts, { lease_ids: this.selected });
                if (!data.drafts.length) throw new Error('These tenants no longer owe anything overdue. Refresh the page to see the latest list.');
                this.drafts = data.drafts.map(draft => ({ ...draft, message: draft.messages[draft.language] }));
                // One ID per review: sending the same review twice can never remind a tenant twice.
                this.batchId = ulid();
                this.$dispatch('open-modal', 'review-reminders');
            } catch (error) {
                window.showErrorModal(error.message, 'Reminders not ready');
            } finally {
                this.loadingDrafts = false;
            }
        },
        setLanguage(draft, language) {
            if (draft.language === language) return;
            // Keep words the manager typed when they switch away and back.
            draft.messages[draft.language] = draft.message;
            draft.language = language;
            draft.message = draft.messages[language];
        },
        remove(draft) {
            this.drafts = this.drafts.filter(item => item !== draft);
            this.selected = this.selected.filter(id => id !== draft.lease_id);
            if (!this.drafts.length) this.$dispatch('close-modal', 'review-reminders');
        },
        async send() {
            if (this.sending || !this.canSubmit) return;
            this.sending = true;
            try {
                await this.request(config.urls.send, {
                    batch_id: this.batchId,
                    reminders: this.drafts.map(({ lease_id, language, balance, message }) => ({ lease_id, language, balance, message })),
                });
                // The page reloads with the result message and the new "last reminded" dates.
                window.location.reload();
            } catch (error) {
                this.sending = false;
                window.showErrorModal(error.message, 'Reminders not sent');
            }
        },

        async openHistory(url, tenant) {
            this.historyFor = tenant;
            this.history = [];
            this.loadingHistory = true;
            this.$dispatch('open-modal', 'reminder-history');
            try {
                this.history = (await this.request(url)).reminders;
            } catch (error) {
                this.$dispatch('close-modal', 'reminder-history');
                window.showErrorModal(error.message, 'History not loaded');
            } finally {
                this.loadingHistory = false;
            }
        },
        resetTemplate() { this.templates[this.stage][this.language] = config.standardTemplates[this.stage][this.language]; },

        async request(url, body = null) {
            let response;
            let data = {};
            try {
                response = await fetch(url, {
                    method: body ? 'POST' : 'GET',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': config.csrf },
                    credentials: 'same-origin',
                    body: body ? JSON.stringify(body) : undefined,
                });
                data = await response.json();
            } catch {
                if (!response || response.ok) throw new Error('Please check your internet connection and try again.');
            }
            if (!response.ok) {
                throw new Error(Object.values(data.errors || {}).flat()[0] || (response.status === 419
                    ? 'Your session has expired. Refresh the page and try again.' : data.message) || 'Something went wrong. Please try again.');
            }
            return data;
        },
    };
}

const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

/** A ULID: 10 characters of time and 16 random ones, the ID format the server uses. */
export function ulid(now = Date.now(), random = max => crypto.getRandomValues(new Uint8Array(1))[0] % max) {
    let time = '';
    for (let i = 0; i < 10; i++) {
        time = ALPHABET[now % 32] + time;
        now = Math.floor(now / 32);
    }
    return time + Array.from({ length: 16 }, () => ALPHABET[random(32)]).join('');
}
