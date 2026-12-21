import { api, poll } from '../http';

/** Placar público ao vivo (jogadores e torcida). */
export default (config) => ({
    s: null,
    flash: false,
    _last: null,
    _stop: null,

    async init() {
        await this.load();
        this._stop = poll(() => this.load(), 5000);
    },
    destroy() {
        this._stop?.();
    },
    async load() {
        const data = await api(config.url);
        const sig = data.current ? `${data.current.id}:${data.current.home.score}:${data.current.away.score}` : null;
        if (this._last && sig !== this._last) {
            this.flash = true;
            setTimeout(() => (this.flash = false), 1200);
        }
        this._last = sig;
        this.s = data;
    },
    get finished() {
        return (this.s?.games || []).filter((g) => g.status === 'finished').reverse();
    },
});
