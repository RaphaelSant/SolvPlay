import { api, poll } from '../http';

export default (config) => ({
    unread: config.unread || 0,
    latest: [],
    open: false,
    _stop: null,
    init() {
        this._stop = poll(() => this.load(), 30000);
    },
    destroy() {
        this._stop?.();
    },
    async load() {
        const d = await api(config.url);
        this.unread = d.unread;
        this.latest = d.latest;
    },
    async toggle() {
        this.open = !this.open;
        if (this.open) await this.load();
    },
    async markAll() {
        await api(config.readUrl, { method: 'POST', body: {} });
        this.unread = 0;
        this.latest = [];
    },
});
