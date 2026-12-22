// Carregado sob demanda: só páginas com mapa baixam o Leaflet.
export async function loadLeaflet() {
    const L = await import('leaflet');
    const { MarkerClusterGroup } = await import('leaflet.markercluster');
    return { L, MarkerClusterGroup };
}

export const TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
export const TILE_ATTR = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';

export function pinIcon(L, { emoji, color, full = false, badge = null, active = false }) {
    const safeEmoji = String(emoji || '🏅').slice(0, 4);
    const safeColor = /^#[0-9a-f]{6}$/i.test(color) ? color : '#12649E';
    const badgeHtml = badge !== null ? `<b class="sp-badge">${Number(badge)}</b>` : '';
    return L.divIcon({
        className: 'sp-pin-wrap',
        html: `<div style="position:relative"><div class="sp-pin ${full ? 'is-full' : ''} ${active ? 'is-active' : ''}" style="background:${safeColor}"><span>${safeEmoji}</span></div>${badgeHtml}</div>`,
        iconSize: [42, 42],
        iconAnchor: [6, 42],
    });
}

export function meIcon(L) {
    return L.divIcon({ className: 'sp-pin-wrap', html: '<div class="sp-me"></div>', iconSize: [18, 18], iconAnchor: [9, 9] });
}

export function getPosition(timeout = 10000) {
    return new Promise((resolve, reject) => {
        if (!navigator.geolocation) return reject(new Error('Seu navegador não suporta GPS.'));
        // o timeout do navegador só conta depois que a pessoa responde ao pedido de permissão
        const timer = setTimeout(() => reject(new Error('Não foi possível obter sua localização.')), timeout + 500);
        navigator.geolocation.getCurrentPosition(
            (p) => { clearTimeout(timer); resolve({ lat: p.coords.latitude, lng: p.coords.longitude }); },
            (e) => { clearTimeout(timer); reject(new Error(e.code === 1 ? 'Permissão de localização negada.' : 'Não foi possível obter sua localização.')); },
            { enableHighAccuracy: true, timeout, maximumAge: 60000 },
        );
    });
}
