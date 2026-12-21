import { api, toast, poll } from '../http';
import { clockOf, formatClock, alarm, unlockAudio } from '../timer';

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
        if (this.busy || this.scoreModal || this.subModal || this.lateModal) return;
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
    /** Quem pode entrar: fora deste jogo, agrupado por time (e sem time). */
    get subCandidates() {
        const g = this.current;
        if (!g) return [];
        const inGame = new Set([...g.lineup.home, ...g.lineup.away].filter((m) => !m.out).map((m) => m.id));
        const available = this.state.participants.filter(
            (p) => ['approved', 'confirmed'].includes(p.status) && !p.left && !inGame.has(p.id),
        );
        const groups = this.state.teams
            .map((t) => ({ label: t.name, color: t.color, players: available.filter((p) => p.team_id === t.id) }))
            .filter((grp) => grp.players.length);
        const free = available.filter((p) => !p.team_id);
        if (free.length) groups.push({ label: 'Sem time', color: '#94A3B8', players: free });

        return groups.map((grp) => ({ ...grp, players: grp.players.map((p) => ({ id: p.id, name: p.short, arrival_order: p.arrival_order })) }));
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
        if (confirm(`Encerrar o jogo ${g.sequence} com ${g.home.score} x ${g.away.score}?`)) this.act(this.url('finish', g.id));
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
    playIcon(type) {
        return { score: '⚽', own_goal: '🙃', highlight: '🎬', save: '🧤', card: '🟨', sub: '🔁' }[type] || '•';
    },
});
