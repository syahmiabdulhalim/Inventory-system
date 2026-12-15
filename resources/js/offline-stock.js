// Stock changes with no internet (Stock, Offline): the product list and unsent changes live in this phone's storage.
// Each change gets its own id, so sending it twice (a lost answer, two tabs) still records it once.
const uuid = () => crypto.randomUUID?.()
    ?? '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) => (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16));
const read = (key, fallback) => {
    try {
        return JSON.parse(localStorage.getItem(key)) ?? fallback;
    } catch {
        return fallback;
    }
};

export default (config) => ({
    catalog: read(config.catalogKey, null),
    queue: read(config.queueKey, []),
    online: navigator.onLine,
    search: '',
    product: null,
    reason: 'sold',
    amount: '',
    note: '',
    error: '',
    saved: '',
    sending: false,
    signIn: false,

    init() {
        window.addEventListener('online', () => { this.online = true; this.refresh(); this.send(); });
        window.addEventListener('offline', () => { this.online = false; });
        // Another tab saved or sent something.
        window.addEventListener('storage', (event) => {
            if (event.key === config.queueKey) this.queue = read(config.queueKey, []);
        });
        if (this.online) this.refresh().then(() => this.send());
    },

    persist() {
        localStorage.setItem(config.queueKey, JSON.stringify(this.queue));
    },

    async refresh() {
        try {
            const response = await fetch(config.catalogUrl, { headers: { Accept: 'application/json' }, redirect: 'manual' });
            if (!response.ok) return;
            this.catalog = await response.json();
            localStorage.setItem(config.catalogKey, JSON.stringify(this.catalog));
        } catch {
            // No internet: keep the list already on the phone.
        }
    },

    get matches() {
        const term = this.search.trim().toLowerCase();
        if (!term || !this.catalog) return [];
        const exact = this.catalog.products.filter((p) => p.barcode === term || p.sku?.toLowerCase() === term);
        return exact.length ? exact : this.catalog.products.filter((p) => `${p.name} ${p.sku ?? ''}`.toLowerCase().includes(term)).slice(0, 8);
    },

    // A scanner (or the camera) types the code and presses Enter: one match is picked straight away.
    pickFirst(form) {
        this.search = form.querySelector('[name="search"]').value;
        if (this.matches.length === 1) this.pick(this.matches[0]);
    },

    pick(product) {
        this.product = product;
        this.search = '';
        this.error = '';
        this.saved = '';
        this.$nextTick(() => document.getElementById('offline-amount')?.focus());
    },

    // The list's number, with the changes not sent yet taken into account.
    onHand(product) {
        return this.queue.filter((item) => item.product_id === product.id && item.branch_id === this.catalog.branch.id)
            .reduce((quantity, item) => ({ received: quantity + item.amount, count: item.amount }[item.reason] ?? quantity - item.amount), product.quantity);
    },

    save() {
        this.error = '';
        const amount = Number(this.amount);
        const counting = this.reason === 'count';
        if (!this.product) return this.fail('Choose a product first.');
        if (this.amount === '' || !Number.isInteger(amount) || amount < (counting ? 0 : 1) || amount > 1000000) {
            return this.fail(counting ? 'Type how many you counted, as a whole number.' : 'Type how many, a whole number of 1 or more.');
        }
        if (this.reason === 'damaged' && this.catalog.photo_for_damaged) return this.fail('Damage needs a photo, so record it on the product page when you are online.');
        if (this.reason === 'damaged' && this.catalog.note_for_damaged && !this.note.trim()) return this.fail('Say what happened, like "dropped" or "expired".');
        const onHand = this.onHand(this.product);
        if (['sold', 'damaged'].includes(this.reason) && amount > onHand
            && !window.confirm(`The list says only ${onHand} in stock. Save ${amount} anyway? It will be refused when sent if that is still true.`)) return null;
        const last = this.queue.at(-1);
        if (last && last.product_id === this.product.id && last.reason === this.reason && last.amount === amount
            && Date.now() - Date.parse(last.at) < 10000 && !window.confirm('You just saved this same change. Save it a second time?')) return null;

        this.queue.push({
            id: uuid(), product_id: this.product.id, name: this.product.name, branch_id: this.catalog.branch.id,
            reason: this.reason, amount, note: this.note.trim(), at: new Date().toISOString(), error: null,
        });
        this.persist();
        this.saved = `Saved on this phone: ${config.reasons[this.reason]} ${amount} × ${this.product.name}.`;
        this.product = null;
        this.amount = '';
        this.note = '';
        this.$nextTick(() => document.getElementById('offline-search')?.focus());
        if (this.online) this.send();
        return null;
    },

    fail(message) {
        this.error = message;
        return null;
    },

    // Oldest first, one at a time, so the shop's stock changes in the order they happened.
    async send() {
        if (this.sending) return;
        this.sending = true;
        this.signIn = false;
        try {
            for (const item of [...this.queue]) {
                if (item.error) continue;
                let response;
                try {
                    response = await fetch(config.syncUrl, {
                        method: 'POST',
                        redirect: 'manual', // a sign-in page is not a "done"
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': config.token },
                        body: JSON.stringify(item),
                    });
                } catch {
                    break; // no internet after all; try again when it is back
                }
                if (response.ok) {
                    this.queue = this.queue.filter((queued) => queued.id !== item.id);
                } else if ([0, 401, 419].includes(response.status) || response.type === 'opaqueredirect') {
                    this.signIn = true;
                    break;
                } else if ([403, 404, 422].includes(response.status)) {
                    const body = await response.json().catch(() => ({}));
                    const found = this.queue.find((queued) => queued.id === item.id);
                    if (found) found.error = Object.values(body.errors ?? {})[0]?.[0] ?? body.message ?? 'This change was refused.';
                } else {
                    break; // the server had a problem; keep it for the next try
                }
                this.persist();
            }
        } finally {
            this.sending = false;
            this.persist();
            if (!this.queue.length) this.refresh();
        }
    },

    retry(item) {
        item.error = null;
        this.persist();
        this.send();
    },

    remove(item) {
        if (!window.confirm(`Delete "${config.reasons[item.reason]} ${item.amount} × ${item.name}"? It was never sent, so it will not be recorded.`)) return;
        this.queue = this.queue.filter((queued) => queued.id !== item.id);
        this.persist();
    },

    label(item) {
        return item.reason === 'count' ? `Counted ${item.amount} ×` : `${config.reasons[item.reason]} ${item.amount} ×`;
    },

    when(iso) {
        return new Date(iso).toLocaleString([], { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
    },
});
