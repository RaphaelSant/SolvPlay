/**
 * Cronômetro de jogo. O servidor envia { duration, elapsed, running, paused } e o
 * cliente conta localmente a partir do instante em que recebeu os dados.
 */
export function clockOf(timer, receivedAt, now = Date.now()) {
    if (!timer) return null;
    const elapsed = timer.elapsed + (timer.running ? Math.max(0, (now - receivedAt) / 1000) : 0);
    const remaining = timer.duration ? timer.duration - elapsed : null;

    return {
        elapsed,
        remaining,
        hasDuration: !!timer.duration,
        over: remaining !== null && remaining <= 0,
        paused: !!timer.paused,
        running: !!timer.running,
    };
}

const mmss = (sec) => {
    const s = Math.max(0, Math.floor(sec));
    return `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
};

/** Regressivo (10:00 → 00:00, depois +00:12 de acréscimo) ou progressivo sem duração. */
export function formatClock(clock) {
    if (!clock) return '';
    if (!clock.hasDuration) return mmss(clock.elapsed);
    if (clock.remaining > 0) return mmss(Math.ceil(clock.remaining));

    return '+' + mmss(-clock.remaining);
}

let audio = null;

/** Libera o áudio (navegadores exigem um toque do usuário antes de tocar som). */
export function unlockAudio() {
    try {
        audio ??= new (window.AudioContext || window.webkitAudioContext)();
        if (audio.state === 'suspended') audio.resume();
    } catch {
        audio = null;
    }
}

/** Apito de fim de tempo: três bipes + vibração. */
export function alarm() {
    try {
        navigator.vibrate?.([400, 150, 400, 150, 400]);
    } catch {}
    unlockAudio();
    if (!audio) return;
    const t0 = audio.currentTime;
    [0, 0.35, 0.7].forEach((offset, i) => {
        const osc = audio.createOscillator();
        const gain = audio.createGain();
        osc.type = 'square';
        osc.frequency.value = i === 2 ? 1320 : 880;
        gain.gain.setValueAtTime(0.0001, t0 + offset);
        gain.gain.exponentialRampToValueAtTime(0.25, t0 + offset + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, t0 + offset + (i === 2 ? 0.6 : 0.25));
        osc.connect(gain).connect(audio.destination);
        osc.start(t0 + offset);
        osc.stop(t0 + offset + 0.65);
    });
}
