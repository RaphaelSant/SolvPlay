import { api, toast } from '../http';
import { loadLeaflet, TILE_URL, TILE_ATTR, pinIcon, getPosition } from './leaflet';

/** Seleção do local da partida: clique no mapa, arraste do pino, GPS ou busca de endereço. */
export default (config) => {
    // Objetos Leaflet ficam fora do estado reativo do Alpine (Proxies quebram o Leaflet)
    const priv = { _markers: new Map() };
    return {
    lat: config.lat ? Number(config.lat) : null,
    lng: config.lng ? Number(config.lng) : null,
    name: config.name || '',
    address: config.address || '',
    city: config.city || '',
    query: '',
    results: [],
    searching: false,
    emoji: config.emoji || '📍',
    color: config.color || '#F17A1C',

    async init() {
        const { L } = await loadLeaflet();
        priv._L = L;
        const start = this.lat && this.lng ? [this.lat, this.lng] : [config.fallback.lat, config.fallback.lng];
        priv._map = L.map(this.$refs.map, { zoomControl: true }).setView(start, this.lat ? 16 : 12);
        L.tileLayer(TILE_URL, { attribution: TILE_ATTR, maxZoom: 19 }).addTo(priv._map);
        if (this.lat && this.lng) this.place(this.lat, this.lng, false);
        priv._map.on('click', (e) => this.place(e.latlng.lat, e.latlng.lng));
        // Atualiza cor/emoji do pino ao trocar a modalidade
        window.addEventListener('sport-changed', (e) => {
            this.emoji = e.detail.emoji;
            this.color = e.detail.color;
            if (priv._marker) priv._marker.setIcon(pinIcon(priv._L, { emoji: this.emoji, color: this.color }));
        });
        setTimeout(() => priv._map.invalidateSize(), 200);
    },

    place(lat, lng, reverse = true) {
        this.lat = +lat.toFixed(7);
        this.lng = +lng.toFixed(7);
        const L = priv._L;
        if (!priv._marker) {
            priv._marker = L.marker([lat, lng], { draggable: true, icon: pinIcon(L, { emoji: this.emoji, color: this.color }) }).addTo(priv._map);
            priv._marker.on('dragend', () => {
                const p = priv._marker.getLatLng();
                this.place(p.lat, p.lng);
            });
        } else {
            priv._marker.setLatLng([lat, lng]);
        }
        if (reverse) this.reverse();
    },

    async reverse() {
        try {
            const r = await api(`${config.reverseUrl}?lat=${this.lat}&lng=${this.lng}`);
            if (r.address && !this.address) this.address = r.address;
            if (r.city) this.city = r.city;
            if (r.name && !this.name) this.name = r.name;
        } catch {
            /* geocodificação reversa é opcional */
        }
    },

    async gps() {
        try {
            const p = await getPosition();
            priv._map.setView([p.lat, p.lng], 17);
            this.place(p.lat, p.lng);
            toast('Localização definida pelo GPS 📍');
        } catch (e) {
            toast(e.message, 'error');
        }
    },

    search() {
        clearTimeout(priv._t);
        if (this.query.trim().length < 3) {
            this.results = [];
            return;
        }
        priv._t = setTimeout(async () => {
            this.searching = true;
            try {
                this.results = await api(`${config.searchUrl}?q=${encodeURIComponent(this.query)}`);
                if (!this.results.length) toast('Nenhum endereço encontrado.', 'info');
            } catch (e) {
                toast(e.message, 'error');
            } finally {
                this.searching = false;
            }
        }, 500);
    },

    pick(r) {
        this.results = [];
        this.query = '';
        this.address = r.label.split(',').slice(0, 3).join(',');
        this.city = r.city || this.city;
        if (!this.name) this.name = r.name;
        priv._map.setView([r.lat, r.lng], 17);
        this.place(r.lat, r.lng, false);
    },

    useVenue(v) {
        this.name = v.name;
        this.address = v.address || '';
        this.city = v.city || '';
        priv._map.setView([v.lat, v.lng], 17);
        this.place(v.lat, v.lng, false);
    },
    };
};
