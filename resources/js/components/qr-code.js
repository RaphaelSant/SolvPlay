import QRCode from 'qrcode';

/** <div x-data="qrCode('https://...')"></div> → desenha o QR em SVG dentro do elemento. */
export default (text) => ({
    async init() {
        await this.draw();
    },
    async draw() {
        if (!text) return;
        this.$el.innerHTML = await QRCode.toString(text, { type: 'svg', margin: 1, errorCorrectionLevel: 'M', color: { dark: '#0B1F33', light: '#FFFFFF' } });
        this.$el.querySelector('svg')?.setAttribute('class', 'block h-full w-full');
    },
});
