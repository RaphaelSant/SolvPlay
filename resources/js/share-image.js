import { toast } from './http';

/**
 * Gera PNG de um elemento da página. Usa modern-screenshot (o próprio navegador desenha
 * via SVG foreignObject), que entende as cores oklab/oklch do Tailwind 4 — o html2canvas não.
 */
export async function renderToBlob(el, { background = '#0B2D47', scale = 2, width, height } = {}) {
    await document.fonts?.ready;
    const { domToBlob } = await import('modern-screenshot');
    return domToBlob(el, { scale, backgroundColor: background, type: 'image/png', width, height });
}

/** Compartilha o PNG (celular) ou baixa o arquivo (desktop / gesto expirado). */
export async function shareOrDownload(blob, name, { title = '', text = '' } = {}) {
    const file = new File([blob], name, { type: 'image/png' });
    if (navigator.canShare?.({ files: [file] })) {
        try {
            await navigator.share({ files: [file], title, text });
            return 'shared';
        } catch (e) {
            if (e?.name === 'AbortError') return 'cancelled';
            // NotAllowedError: o gesto do usuário expirou enquanto a imagem era gerada — baixa
        }
    }
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    toast('Imagem baixada! Agora é só postar. 📸');
    return 'downloaded';
}
