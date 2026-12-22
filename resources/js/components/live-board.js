import { api, poll } from '../http';
import { clockOf, formatClock } from '../timer';

/** Placar público ao vivo (jogadores e torcida). */
export default (config) => ({
    s: null,
    flash: false,
    _last: null,
    _stop: null,
    receivedAt: Date.now(),
    now: Date.now(),
    _tick: null,

    async init() {
        await this.load();
        this._stop = poll(() => this.load(), 5000);
        this._tick = setInterval(() => (this.now = Date.now()), 500);
        if (config.tv) this.keepAwake();
    },
    destroy() {
        this._stop?.();
        clearInterval(this._tick);
    },
    /** Modo TV: impede a tela de apagar (quando o navegador permite). */
    async keepAwake() {
        if (!('wakeLock' in navigator)) return;
        const request = async () => {
            try {
                await navigator.wakeLock.request('screen');
            } catch {
                /* sem permissão: segue sem */
            }
        };
        await request();
        document.addEventListener('visibilitychange', () => !document.hidden && request());
    },
    get clock() {
        return clockOf(this.s?.current?.timer, this.receivedAt, this.now);
    },
    get clockText() {
        return formatClock(this.clock);
    },
    get timeUp() {
        return this.s?.current?.status === 'live' && !!this.clock?.over;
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
        this.receivedAt = Date.now();
    },
    get finished() {
        return (this.s?.games || []).filter((g) => g.status === 'finished').reverse();
    },
});
