import { loadLeaflet, TILE_URL, TILE_ATTR, pinIcon } from './leaflet';

/** Mapa estático pequeno com o pino da partida. */
export default (config) => ({
    async init() {
        const { L } = await loadLeaflet();
        const map = L.map(this.$el, { zoomControl: false, dragging: !L.Browser.mobile, scrollWheelZoom: false, attributionControl: false }).setView([config.lat, config.lng], 16);
        L.tileLayer(TILE_URL, { attribution: TILE_ATTR, maxZoom: 19 }).addTo(map);
        L.marker([config.lat, config.lng], { icon: pinIcon(L, { emoji: config.emoji, color: config.color }), interactive: false }).addTo(map);
    },
});
