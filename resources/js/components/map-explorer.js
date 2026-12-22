import { api, toast } from '../http';
import { loadLeaflet, TILE_URL, TILE_ATTR, pinIcon, meIcon, getPosition } from './leaflet';

/** Mapa principal: busca partidas próximas com filtros. */
export default (config) => {
    // Objetos Leaflet ficam fora do estado reativo do Alpine (Proxies quebram o Leaflet)
    const priv = { _markers: new Map() };
    return {
    endpoint: config.endpoint,
    center: config.center,
    filters: { sport: [], radius: 15, date: '', period: '', has_slots: false, level: 'all' },
    events: [],
    selected: null,
    loading: false,
    sheet: 'peek', // peek | open (mobile)
    showFilters: false,
    located: false,
    locating: false, // esperando o GPS antes da 1ª busca (sem localização salva)

    async init() {
        const { L, MarkerClusterGroup } = await loadLeaflet();
        priv._L = L;
        priv._map = L.map(this.$refs.map, { zoomControl: false, attributionControl: false }).setView([this.center.lat, this.center.lng], 13);
        L.tileLayer(TILE_URL, { attribution: TILE_ATTR, maxZoom: 19 }).addTo(priv._map);
        L.control.zoom({ position: 'topright' }).addTo(priv._map);
        // Crédito no topo: no mobile a lista cobre a parte de baixo do mapa
        L.control.attribution({ position: 'topleft' }).addTo(priv._map);

        priv._cluster = new MarkerClusterGroup({
            showCoverageOnHover: false,
            maxClusterRadius: 50,
            iconCreateFunction: (c) => L.divIcon({ className: 'marker-cluster-sp', html: `<div>${c.getChildCount()}</div>`, iconSize: [44, 44] }),
        });
        priv._map.addLayer(priv._cluster);
        priv._circle = L.circle([this.center.lat, this.center.lng], { radius: this.filters.radius * 1000, color: '#12649E', weight: 1, fillOpacity: 0.04, dashArray: '4 6', interactive: false }).addTo(priv._map);

        priv._map.on('moveend', () => this.queueSearch());
        priv._map.on('click', () => (this.selected = null));
        this.$watch('filters', () => this.queueSearch(0), { deep: true });

        if (config.hasSavedLocation) {
            this.search();
            return;
        }
        // Sem localização salva: espera o GPS (até 4s) antes da 1ª busca, para não
        // mostrar por um instante as partidas do centro padrão (São Paulo).
        this.locating = true;
        await this.locate(true, 4000);
        this.locating = false;
        this.queueSearch(0);
    },

    queueSearch(delay = 350) {
        clearTimeout(priv._debounce);
        priv._debounce = setTimeout(() => this.search(), delay);
    },

    async search() {
        if (!priv._map) return;
        const c = priv._map.getCenter();
        priv._circle.setLatLng(c).setRadius(this.filters.radius * 1000);
        const params = new URLSearchParams({ lat: c.lat.toFixed(5), lng: c.lng.toFixed(5), radius: this.filters.radius, level: this.filters.level });
        this.filters.sport.forEach((s) => params.append('sport[]', s));
        if (this.filters.date) params.set('date', this.filters.date);
        if (this.filters.period) params.set('period', this.filters.period);
        if (this.filters.has_slots) params.set('has_slots', 1);

        priv._abort?.abort();
        priv._abort = new AbortController();
        this.loading = true;
        try {
            const data = await api(`${this.endpoint}?${params}`, { signal: priv._abort.signal });
            this.events = data.events;
            this.renderMarkers();
        } catch (e) {
            if (e.name !== 'AbortError') toast(e.message, 'error');
        } finally {
            this.loading = false;
        }
    },

    renderMarkers() {
        const L = priv._L;
        priv._cluster.clearLayers();
        priv._markers.clear();
        for (const ev of this.events) {
            const m = L.marker([ev.lat, ev.lng], {
                icon: pinIcon(L, { emoji: ev.sport.emoji, color: ev.sport.color, full: ev.slots === 0, badge: ev.slots > 0 ? ev.slots : null }),
                title: ev.title,
                keyboard: true,
            });
            m.on('click', (e) => {
                L.DomEvent.stopPropagation(e);
                this.select(ev, false);
            });
            priv._markers.set(ev.id, m);
            priv._cluster.addLayer(m);
        }
    },

    toggleSheet() {
        this.sheet = this.sheet === 'open' ? 'peek' : 'open';
    },

    // Gesto vertical no topo da lista (mobile): para cima abre, para baixo recolhe
    sheetTouchStart(e) {
        priv._touch = { x: e.touches[0].clientX, y: e.touches[0].clientY };
    },

    sheetTouchEnd(e) {
        if (!priv._touch) return;
        const dx = e.changedTouches[0].clientX - priv._touch.x;
        const dy = e.changedTouches[0].clientY - priv._touch.y;
        priv._touch = null;
        if (Math.abs(dy) < 30 || Math.abs(dy) < Math.abs(dx)) return;
        this.sheet = dy < 0 ? 'open' : 'peek';
    },

    select(ev, fly = true) {
        this.selected = ev;
        this.sheet = 'peek';
        if (fly) priv._map.flyTo([ev.lat, ev.lng], Math.max(priv._map.getZoom(), 15), { duration: 0.6 });
    },

    async locate(silent = false, timeout = 10000) {
        try {
            const pos = await getPosition(timeout);
            this.located = true;
            priv._map.setView([pos.lat, pos.lng], 14);
            if (priv._me) priv._me.setLatLng([pos.lat, pos.lng]);
            else priv._me = priv._L.marker([pos.lat, pos.lng], { icon: meIcon(priv._L), interactive: false }).addTo(priv._map);
        } catch (e) {
            if (!silent) toast(e.message, 'error');
        }
    },

    toggleSport(id) {
        const i = this.filters.sport.indexOf(id);
        i === -1 ? this.filters.sport.push(id) : this.filters.sport.splice(i, 1);
    },

    clearFilters() {
        this.filters = { sport: [], radius: 15, date: '', period: '', has_slots: false, level: 'all' };
    },

    get activeFilterCount() {
        const f = this.filters;
        return f.sport.length + (f.date ? 1 : 0) + (f.period ? 1 : 0) + (f.has_slots ? 1 : 0) + (f.level !== 'all' ? 1 : 0) + (f.radius !== 15 ? 1 : 0);
    },

    occupancy(ev) {
        return Math.min(100, Math.round((ev.occupied / Math.max(1, ev.max)) * 100));
    },

    dateOptions() {
        const out = [];
        const fmt = new Intl.DateTimeFormat('pt-BR', { weekday: 'short', day: '2-digit' });
        for (let i = 0; i < 7; i++) {
            const d = new Date();
            d.setDate(d.getDate() + i);
            const iso = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
            out.push({ iso, label: i === 0 ? 'Hoje' : i === 1 ? 'Amanhã' : fmt.format(d).replace('.', '') });
        }
        return out;
    },
    };
};
