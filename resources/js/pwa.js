import { toast } from './http';

/** PWA: registra o service worker e controla o botão "Instalar app". */
export default function setupPwa(Alpine) {
    const base = document.querySelector('meta[name="app-base"]')?.content || '/';
    if ('serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', () => navigator.serviceWorker.register(base + 'sw.js', { scope: base }).catch(() => {}));
    }

    const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

    Alpine.store('pwa', {
        prompt: null,
        installed: standalone,
        ios,
        get canShow() {
            return !this.installed && (this.prompt !== null || this.ios);
        },
        async install() {
            if (this.prompt) {
                this.prompt.prompt();
                const { outcome } = await this.prompt.userChoice;
                this.prompt = null;
                if (outcome === 'accepted') this.installed = true;
            } else if (this.ios) {
                toast('No iPhone: toque em Compartilhar (quadrado com a seta ⬆️) e depois em "Adicionar à Tela de Início".');
            }
        },
    });

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        Alpine.store('pwa').prompt = e;
    });
    window.addEventListener('appinstalled', () => {
        Alpine.store('pwa').installed = true;
        Alpine.store('pwa').prompt = null;
        toast('SolvPlay instalado! 🎉');
    });
}
