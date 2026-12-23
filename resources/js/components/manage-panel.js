import { api, toast, poll } from '../http';
import { clockOf, formatClock, alarm, unlockAudio } from '../timer';
import { renderToBlob, shareOrDownload } from '../share-image';

/**
 * Painel do organizador: participantes, check-in, times, rodadas e placar ao vivo.
 * Toda ação devolve o estado completo do servidor (fonte única da verdade).
 */
export default (config) => ({
    state: config.state,
    urls: config.urls,
    tab: config.tab || 'participants',
    busy: false,
    filter: 'all',
    guestName: '',
    managerEmail: '',
    buildMode: config.state.event.team_mode || 'arrival',
    buildTeams: config.state.event.suggested_teams,
    roundFormat: 'single',
    roundHome: '',
    roundAway: '',
    scoreModal: null, // { game, teamId, type }
    subModal: null, // { player, side }
    subIn: '',
    subGuest: '',
    subLeaves: false,
    lateModal: null, // participante atrasado a encaixar
    chargeOpen: false,
    drawModal: null, // jogo empatado aguardando o par ou ímpar
    liveShareOpen: false,
    liveUrl: null,
    tvCode: '',
    drawPick: null, // 'home' | 'away' | 'random' | 'skip' — só encerra ao confirmar
    generating: false,
    scorer: '',
    assist: '',
    playNote: '',
    playValue: 1,
    dragId: null,
    editingTeam: null,
    _stop: null,
    receivedAt: Date.now(),
    now: Date.now(),
    _tick: null,
    _alarmed: new Set(),

    init() {
        this._stop = poll(() => this.refresh(), 8000);
        this._tick = setInterval(() => this.onTick(), 500);
        // o 1º toque na página libera o som do apito
        document.addEventListener('pointerdown', unlockAudio, { once: true });
        const fromHash = location.hash.replace('#', '');
        if (['participants', 'teams', 'games', 'stats'].includes(fromHash)) this.tab = fromHash;
        this.$watch('tab', (t) => history.replaceState(null, '', `#${t}`));
    },

    destroy() {
        this._stop?.();
        clearInterval(this._tick);
    },

    setState(s) {
        this.state = s;
        this.receivedAt = Date.now();
    },

    url(name, id = null, action = null) {
        return this.urls[name].replace('__ID__', id).replace('__ACTION__', action);
    },

    async refresh() {
        if (this.busy || this.scoreModal || this.subModal || this.lateModal || this.chargeOpen || this.drawModal || this.liveShareOpen) return;
        this.setState(await api(this.urls.state));
    },

    async act(url, body = {}, method = 'POST') {
        if (this.busy) return;
        this.busy = true;
        try {
            const res = await api(url, { method, body });
            if (res.state) this.setState(res.state);
            if (res.redirect) {
                window.location = res.redirect;
                return;
            }
            if (res.message) toast(res.message);
            return res;
        } catch (e) {
            toast(e.message, 'error');
        } finally {
            this.busy = false;
        }
    },

    // ---- Participantes ---------------------------------------------------
    get participants() {
        const list = this.state.participants;
        switch (this.filter) {
            case 'pending':
                return list.filter((p) => ['requested', 'waitlist'].includes(p.status));
            case 'in':
                return list.filter((p) => ['approved', 'confirmed'].includes(p.status));
            case 'arrived':
                return list.filter((p) => p.checked_in);
            case 'out':
                return list.filter((p) => ['rejected', 'cancelled'].includes(p.status));
            case 'unpaid':
                return list.filter((p) => ['approved', 'confirmed'].includes(p.status) && !p.paid);
            default:
                return list.filter((p) => !['rejected', 'cancelled'].includes(p.status));
        }
    },
    count(f) {
        const s = this.state.participants;
        return {
            pending: s.filter((p) => ['requested', 'waitlist'].includes(p.status)).length,
            in: s.filter((p) => ['approved', 'confirmed'].includes(p.status)).length,
            arrived: s.filter((p) => p.checked_in).length,
            unpaid: s.filter((p) => ['approved', 'confirmed'].includes(p.status) && !p.paid).length,
        }[f];
    },
    participantAction(p, action, body = {}) {
        return this.act(this.url('participant', p.id, action), body);
    },
    addGuest() {
        if (this.guestName.trim().length < 2) return toast('Informe o nome do avulso.', 'error');
        this.act(this.urls.guest, { name: this.guestName }).then(() => (this.guestName = ''));
    },

    // ---- Co-organizadores ---------------------------------------------------
    addManager() {
        if (!this.managerEmail.includes('@')) return toast('Informe o e-mail da pessoa.', 'error');
        this.act(this.urls.managers, { email: this.managerEmail.trim() }).then((r) => r && (this.managerEmail = ''));
    },
    removeManager(m) {
        const self = m.id === this.state.organization.me;
        if (!confirm(self ? 'Sair da organização desta partida?' : `Remover ${m.name} da organização?`)) return;
        this.act(this.url('managerDestroy', m.id), {}, 'DELETE');
    },

    // ---- Times -------------------------------------------------------------
    buildTeamsNow() {
        if (this.state.teams.length && !confirm('Montar novamente substitui os times atuais. Continuar?')) return;
        this.act(this.urls.build, { mode: this.buildMode, teams: Number(this.buildTeams) });
    },
    moveTo(teamId, participantId = this.dragId) {
        if (!participantId) return;
        this.dragId = null;
        this.act(this.urls.move, { participant_id: participantId, team_id: teamId });
    },
    lockTeams(locked) {
        this.act(this.urls.lock, { locked }).then(() => locked && (this.tab = 'games'));
    },
    renameTeam(team) {
        const name = (this.editingTeam?.name || '').trim();
        this.editingTeam = null;
        if (name && name !== team.name) this.act(this.url('team', team.id), { name, color: team.color }, 'PATCH');
    },
    teamById(id) {
        return this.state.teams.find((t) => t.id === id);
    },
    get unassigned() {
        const assigned = new Set(this.state.teams.flatMap((t) => t.members.map((m) => m.id)));
        return this.state.participants.filter((p) => ['approved', 'confirmed'].includes(p.status) && !assigned.has(p.id));
    },

    /** Sem time com os times fechados: primeiro quem está na fila (pela posição), depois os demais. */
    get lateList() {
        return [...this.unassigned].filter((p) => !p.left).sort((a, b) => (a.queue_pos ?? 999) - (b.queue_pos ?? 999));
    },
    get queuedCount() {
        return this.state.participants.filter((p) => p.queue_pos).length;
    },
    async placeLate(mode) {
        const res = await this.act(this.url('late', this.lateModal.id), { mode });
        if (res) this.lateModal = null;
    },

    // ---- Jogos -------------------------------------------------------------
    get current() {
        return this.state.live.current;
    },
    get finishedGames() {
        return this.state.live.games.filter((g) => g.status === 'finished').reverse();
    },
    get scheduledGames() {
        return this.state.live.games.filter((g) => g.status !== 'finished' && g.id !== this.current?.id);
    },
    membersOf(teamId) {
        return this.teamById(teamId)?.members || [];
    },
    openScore(game, teamId, type = 'score') {
        this.scoreModal = { game, teamId, type };
        this.scorer = '';
        this.assist = '';
        this.playNote = '';
        this.playValue = 1;
    },
    async savePlay() {
        const m = this.scoreModal;
        const res = await this.act(this.url('play', m.game.id), {
            type: m.type,
            team_id: m.teamId,
            participant_id: this.scorer || null,
            assist_participant_id: m.type === 'score' ? this.assist || null : null,
            value: this.playValue,
            note: this.playNote || null,
        });
        if (res) this.scoreModal = null;
    },
    quickScore(game, teamId) {
        // pontuação sem autor (ex.: vôlei, ponto rápido)
        this.act(this.url('play', game.id), { type: 'score', team_id: teamId, value: 1 });
    },
    authorTeam() {
        const m = this.scoreModal;
        if (!m) return null;
        if (m.type !== 'own_goal') return m.teamId;
        return m.game.home.id === m.teamId ? m.game.away.id : m.game.home.id;
    },
    removePlay(play) {
        if (confirm('Remover este lance?')) this.act(this.url('playDestroy', play.id), {}, 'DELETE');
    },
    // ---- Cronômetro ---------------------------------------------------------
    get clock() {
        return clockOf(this.current?.timer, this.receivedAt, this.now);
    },
    get clockText() {
        return formatClock(this.clock);
    },
    get timeUp() {
        return this.current?.status === 'live' && !!this.clock?.over;
    },
    onTick() {
        this.now = Date.now();
        const g = this.current;
        if (this.timeUp && !this._alarmed.has(g.id)) {
            this._alarmed.add(g.id);
            alarm();
            toast(`Tempo esgotado no jogo ${g.sequence}!`, 'error');
        }
    },
    timerAction(action) {
        if (action === 'add' || action === 'sub') this._alarmed.delete(this.current?.id);
        this.act(this.url('timer', this.current.id), { action });
    },

    // ---- Substituição -----------------------------------------------------
    openSub(player, side) {
        this.subModal = { player, side };
        this.subIn = '';
        this.subGuest = '';
        this.subLeaves = false;
    },
    /** Disponíveis para entrar: inscritos, não foram embora e fora deste jogo. */
    get subAvailable() {
        const g = this.current;
        if (!g) return [];
        const inGame = new Set([...g.lineup.home, ...g.lineup.away].filter((m) => !m.out).map((m) => m.id));
        return this.state.participants.filter((p) => ['approved', 'confirmed'].includes(p.status) && !p.left && !inGame.has(p.id));
    },
    /** Times na ordem da fila de jogos (próximo primeiro); os fora da fila vão para o fim. */
    get teamsByQueue() {
        const order = (this.state.live?.up_next?.queue || []).map((t) => t.id);
        const pos = (id) => (order.includes(id) ? order.indexOf(id) : 999);
        return [...this.state.teams].sort((a, b) => pos(a.id) - pos(b.id));
    },
    /** Quem pode entrar, agrupado por time na ordem da fila (e sem time), por ordem de chegada. */
    get subCandidates() {
        const available = this.subAvailable;
        if (!this.current) return [];
        const byArrival = (a, b) => (a.arrival_order ?? 999) - (b.arrival_order ?? 999);
        const nextId = this.state.live?.up_next?.queue?.[0]?.id;
        const groups = this.teamsByQueue
            .map((t) => ({ label: t.name, color: t.color, next: t.id === nextId, players: available.filter((p) => p.team_id === t.id).sort(byArrival) }))
            .filter((grp) => grp.players.length);
        const free = available.filter((p) => !p.team_id).sort(byArrival);
        if (free.length) groups.push({ label: 'Sem time', color: '#94A3B8', next: false, players: free });

        return groups.map((grp) => ({ ...grp, players: grp.players.map((p) => ({ id: p.id, name: p.short, arrival_order: p.arrival_order })) }));
    },
    /** Sugestão para quem foi embora: 1º a chegar do próximo time da fila (senão, 1º sem time que já chegou). */
    get nextInLine() {
        const available = this.subAvailable;
        const byArrival = (a, b) => (a.arrival_order ?? 999) - (b.arrival_order ?? 999);
        for (const t of this.state.live?.up_next?.queue || []) {
            const p = available.filter((x) => x.team_id === t.id).sort(byArrival)[0];
            if (p) return { id: p.id, name: p.short, label: `1º do ${t.name}`, color: t.color };
        }
        const free = available.filter((x) => !x.team_id && x.checked_in).sort(byArrival)[0];
        return free ? { id: free.id, name: free.short, label: 'Próximo sem time', color: '#94A3B8' } : null;
    },
    markLeaves() {
        this.subLeaves = true;
        if (!this.subIn && !this.subGuest.trim() && this.nextInLine) this.subIn = this.nextInLine.id;
    },
    async saveSub() {
        const m = this.subModal;
        const res = await this.act(this.url('substitute', this.current.id), {
            out_id: m.player.id,
            in_id: this.subIn || null,
            guest_name: this.subIn ? null : this.subGuest.trim() || null,
            leaves: this.subLeaves,
        });
        if (res) this.subModal = null;
    },

    startGame(g) {
        unlockAudio();
        this.act(this.url('start', g.id));
    },
    finishGame(g) {
        if (g.home.score === g.away.score) {
            this.drawPick = null;
            this.drawModal = g;
            return;
        }
        if (confirm(`Encerrar o jogo ${g.sequence} com ${g.home.score} x ${g.away.score}?`)) this.act(this.url('finish', g.id));
    },
    async finishDraw(teamId, random = false) {
        const g = this.drawModal;
        const res = await this.act(this.url('finish', g.id), { draw_winner_team_id: teamId, draw_random: random });
        if (res) this.drawModal = null;
    },
    confirmDraw() {
        const p = this.drawPick;
        if (!p || !this.drawModal) return;
        if (p === 'home' || p === 'away') return this.finishDraw(this.drawModal[p].id);
        return this.finishDraw(null, p === 'random');
    },
    setDrawRule(rule) {
        if (rule !== this.state.event.draw_rule) this.act(this.urls.drawRule, { rule });
    },
    reopenGame(g) {
        this.act(this.url('reopen', g.id));
    },
    deleteGame(g) {
        if (confirm('Excluir este jogo?')) this.act(this.url('gameDestroy', g.id), {}, 'DELETE');
    },
    nextGame() {
        this.act(this.urls.next);
    },
    createRound() {
        this.act(this.urls.round, { format: this.roundFormat, home_team_id: this.roundHome || null, away_team_id: this.roundAway || null });
    },
    finishEvent() {
        if (confirm('Finalizar o evento e gerar o relatório? Jogos em andamento serão encerrados com o placar atual.')) this.act(this.urls.finishEvent);
    },
    // ---- Telão compartilhado e TV -----------------------------------------
    async openLiveShare() {
        this.liveShareOpen = true;
        if (!this.liveUrl) {
            const res = await this.act(this.urls.liveLink);
            if (res?.url) this.liveUrl = res.url;
        }
    },
    async regenerateLiveLink() {
        if (!confirm('Gerar um novo link? Quem tem o link antigo (inclusive TVs conectadas) para de ver o telão.')) return;
        const res = await this.act(this.urls.liveLink, { regenerate: true });
        if (res?.url) this.liveUrl = res.url;
    },
    get liveShareText() {
        return `📺 Acompanhe ao vivo: ${this.state.event.title}\nPlacar, próximos times e jogadores em tempo real:\n${this.liveUrl}`;
    },
    async copyLiveLink() {
        try {
            await navigator.clipboard.writeText(this.liveUrl);
            toast('Link copiado!');
        } catch {
            toast('Não foi possível copiar. Segure o link para copiar.', 'error');
        }
    },
    async shareLiveLink() {
        if (navigator.share) {
            try {
                await navigator.share({ title: this.state.event.title, text: '📺 Acompanhe ao vivo', url: this.liveUrl });
            } catch {
                /* cancelado */
            }
        } else {
            this.copyLiveLink();
        }
    },
    async pairTv() {
        const res = await this.act(this.urls.tvPair, { code: this.tvCode, event: this.state.event.uuid });
        if (res) this.tvCode = '';
    },
    // ---- Pagamentos e mensagens para o grupo ------------------------------
    brl(cents) {
        return (Number(cents || 0) / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    },
    whatsapp(text) {
        window.open(`https://wa.me/?text=${encodeURIComponent(text)}`, '_blank', 'noopener');
    },
    names(list, max = 25) {
        const n = list.map((p) => p.short || p.name);
        return n.length > max ? `${n.slice(0, max).join(', ')} +${n.length - max}` : n.join(', ');
    },
    get reminderText() {
        const e = this.state.event;
        const ps = this.state.participants.filter((p) => !p.left);
        const confirmed = ps.filter((p) => p.status === 'confirmed');
        const pending = ps.filter((p) => p.status === 'approved');
        const free = Math.max(0, e.max - e.occupied);
        return [
            `⚽ ${e.title} — ${e.when}${e.venue ? ' · ' + e.venue : ''}`,
            `✅ Confirmados (${confirmed.length}/${e.max})${confirmed.length ? ': ' + this.names(confirmed) : ''}`,
            pending.length ? `⏳ Falta confirmar: ${this.names(pending)}` : null,
            free ? `🟢 ${free} ${free === 1 ? 'vaga aberta' : 'vagas abertas'}` : '🔴 Lista cheia',
            `Confirme aqui: ${e.url}`,
        ].filter(Boolean).join('\n');
    },
    get charge() {
        const ps = this.state.participants.filter((p) => ['approved', 'confirmed'].includes(p.status));
        return { paid: ps.filter((p) => p.paid).map((p) => p.short), unpaid: ps.filter((p) => !p.paid).map((p) => p.short) };
    },
    get chargeText() {
        const e = this.state.event;
        const c = this.charge;
        return [
            `💰 ${e.title} — ${e.when}`,
            `Valor: ${this.brl(e.price_cents)} por pessoa`,
            e.pix_key ? `Pix: ${e.pix_key}` : null,
            c.unpaid.length ? `⏳ Falta pagar (${c.unpaid.length}): ${c.unpaid.join(', ')}` : '🎉 Todo mundo pagou!',
            c.paid.length ? `✅ Pagaram (${c.paid.length}): ${c.paid.join(', ')}` : null,
        ].filter(Boolean).join('\n');
    },
    async shareCharge() {
        this.generating = true;
        try {
            const el = document.getElementById('charge-card');
            const blob = await renderToBlob(el, { scale: 1080 / el.offsetWidth });
            await shareOrDownload(blob, 'solvplay-pagamentos.png', { title: this.state.event.title, text: this.chargeText });
        } catch {
            toast('Não foi possível gerar a imagem.', 'error');
        } finally {
            this.generating = false;
        }
    },

    playIcon(type) {
        return { score: '⚽', own_goal: '🙃', highlight: '🎬', save: '🧤', card: '🟨', sub: '🔁' }[type] || '•';
    },
});
