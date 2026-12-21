import { api, poll } from '../http';

/** Acompanha a confirmação do pagamento (webhook + fallback de consulta). */
export default (config) => ({
    status: config.status,
    label: config.label,
    paid: config.paid,
    _stop: null,
    init() {
        if (this.paid || this.status !== 'pending') return;
        this._stop = poll(async () => {
            const d = await api(config.url);
            this.status = d.status;
            this.label = d.label;
            this.paid = d.paid;
            if (d.status !== 'pending') {
                this._stop?.();
                if (d.paid) setTimeout(() => (window.location = config.successUrl), 2500);
            }
        }, 6000);
    },
    destroy() {
        this._stop?.();
    },
});
