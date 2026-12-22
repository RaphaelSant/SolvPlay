import { api, poll } from '../http';

/** Tela /tv: espera o organizador parear e abre o telão sozinha. */
export default (config) => ({
    status: 'pending',
    _stop: null,
    init() {
        this._stop = poll(() => this.check(), 2500);
    },
    destroy() {
        this._stop?.();
    },
    async check() {
        try {
            const res = await api(config.statusUrl);
            this.status = res.status;
            if (res.status === 'paired' && res.url) {
                this._stop?.();
                window.location.replace(res.url);
            } else if (res.status === 'expired' || res.status === 'missing') {
                this._stop?.();
                window.location.reload(); // gera um código novo
            }
        } catch {
            /* sem rede: tenta de novo no próximo ciclo */
        }
    },
});
