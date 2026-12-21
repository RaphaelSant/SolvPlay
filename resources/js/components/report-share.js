import { toast } from '../http';

/** Compartilhamento do relatório: link, WhatsApp, Web Share API e imagem (html2canvas). */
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
            const { default: html2canvas } = await import('html2canvas');
            const canvas = await html2canvas(document.getElementById(config.target), { backgroundColor: '#0B2D47', scale: 2, useCORS: true });
            const blob = await new Promise((r) => canvas.toBlob(r, 'image/png'));
            const file = new File([blob], 'solvplay-relatorio.png', { type: 'image/png' });
            if (navigator.canShare?.({ files: [file] })) {
                await navigator.share({ files: [file], title: config.title, text: config.text });
            } else {
                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = file.name;
                a.click();
                URL.revokeObjectURL(a.href);
                toast('Imagem baixada! Agora é só postar. 📸');
            }
        } catch (e) {
            if (e?.name !== 'AbortError') toast('Não foi possível gerar a imagem.', 'error');
        } finally {
            this.generating = false;
        }
    },
});
