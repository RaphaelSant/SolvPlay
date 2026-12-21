const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content;

/** fetch JSON com CSRF; lança Error com a mensagem do servidor (422/403/500). */
export async function api(url, { method = 'GET', body, signal } = {}) {
    const res = await fetch(url, {
        method,
        signal,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
            ...(method !== 'GET' ? { 'X-CSRF-TOKEN': csrf() } : {}),
        },
        body: body !== undefined ? JSON.stringify(body) : undefined,
    });
    let data = null;
    try {
        data = await res.json();
    } catch {
        /* resposta sem corpo */
    }
    if (!res.ok) {
        const firstError = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
        const err = new Error(firstError || data?.message || (res.status === 419 ? 'Sessão expirada. Recarregue a página.' : 'Algo deu errado. Tente novamente.'));
        err.status = res.status;
        throw err;
    }
    return data;
}

/** Toast simples, sem dependências. type: success | error | info */
export function toast(message, type = 'success') {
    let box = document.getElementById('toasts');
    if (!box) {
        box = document.createElement('div');
        box.id = 'toasts';
        box.className = 'fixed inset-x-0 top-3 z-[2000] flex flex-col items-center gap-2 px-3 pointer-events-none';
        document.body.appendChild(box);
    }
    const el = document.createElement('div');
    const color = { success: 'bg-deep', error: 'bg-red-600', info: 'bg-primary' }[type] || 'bg-deep';
    el.className = `${color} text-white text-sm font-medium px-4 py-2.5 rounded-xl shadow-lg animate-pop pointer-events-auto max-w-md`;
    el.setAttribute('role', 'status');
    el.textContent = message;
    box.appendChild(el);
    setTimeout(() => {
        el.style.transition = 'opacity .3s, transform .3s';
        el.style.opacity = '0';
        el.style.transform = 'translateY(-6px)';
        setTimeout(() => el.remove(), 300);
    }, 3200);
}

/** Polling que pausa com a aba oculta. Retorna função para parar. */
export function poll(fn, ms) {
    let timer = null;
    let stopped = false;
    const tick = async () => {
        if (stopped) return;
        if (!document.hidden) {
            try {
                await fn();
            } catch {
                /* ignora falhas transitórias */
            }
        }
        timer = setTimeout(tick, ms);
    };
    timer = setTimeout(tick, ms);
    const onVisible = () => !document.hidden && fn().catch(() => {});
    document.addEventListener('visibilitychange', onVisible);
    return () => {
        stopped = true;
        clearTimeout(timer);
        document.removeEventListener('visibilitychange', onVisible);
    };
}
