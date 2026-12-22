import { api, toast } from '../http';

/**
 * Avaliação pós-partida.
 *  - kind 'nps':   organizador, nota 0–10 + chips + comentário (folha/modal).
 *  - kind 'stars': jogador, 1–5 estrelas + comentário (card no relatório).
 * `onState` (opcional) recebe o estado do painel devolvido pelo servidor.
 */
export default ({ url, kind = 'nps', open = false, sent = false, onState = null } = {}) => ({
    open,
    sent,
    sending: false,
    score: null,
    hover: 0,
    tags: [],
    comment: '',
    toggle(tag) {
        this.tags = this.tags.includes(tag) ? this.tags.filter((t) => t !== tag) : [...this.tags, tag];
    },
    tone(n) {
        return n >= 9 ? 'promoter' : n >= 7 ? 'neutral' : 'detractor';
    },
    async send() {
        if (this.score === null || this.sending) return;
        this.sending = true;
        try {
            const res = await api(url, { method: 'POST', body: { score: this.score, tags: kind === 'nps' ? this.tags : undefined, comment: this.comment } });
            if (res.state && onState) onState(res.state);
            this.sent = true;
            this.open = false;
            toast(res.message || 'Valeu!');
        } catch (e) {
            toast(e.message, 'error');
        } finally {
            this.sending = false;
        }
    },
});
