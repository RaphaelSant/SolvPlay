import { toast } from '../http';
import { renderToBlob, shareOrDownload } from '../share-image';

/** Compartilhamento do relatório: link, WhatsApp, Web Share API e imagem (modern-screenshot). */
export default (config) => ({
    generating: false,
    whatsapp() {
        const text = `${config.text}\n${config.url}`;
        window.open(`https://wa.me/?text=${encodeURIComponent(text)}`, '_blank', 'noopener');
    },
    async native() {
        if (navigator.share) {
            try {
                await navigator.share({ title: config.title, text: config.text, url: config.url });
            } catch {
                /* cancelado */
            }
        } else {
            await navigator.clipboard.writeText(config.url);
            toast('Link copiado!');
        }
    },
    async image() {
        this.generating = true;
        try {
            const blob = await renderToBlob(document.getElementById(config.target));
            await shareOrDownload(blob, 'solvplay-relatorio.png', { title: config.title, text: config.text });
        } catch {
            toast('Não foi possível gerar a imagem.', 'error');
        } finally {
            this.generating = false;
        }
    },
});
