/**
 * Reduz a foto escolhida no próprio navegador antes do envio (fotos de celular têm
 * vários MB). Gera JPEG com no máximo `max` px no maior lado e troca o arquivo do input.
 * Se o navegador não conseguir ler a imagem (ex.: HEIC no desktop), mantém o original.
 */
export default ({ max = 1024, quality = 0.85 } = {}) => ({
    preview: null,
    working: false,

    async pick(event) {
        const input = event.target;
        const file = input.files?.[0];
        if (!file || !file.type.startsWith('image/')) return;
        this.working = true;
        try {
            const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
            const scale = Math.min(1, max / Math.max(bitmap.width, bitmap.height));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(bitmap.width * scale);
            canvas.height = Math.round(bitmap.height * scale);
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#fff'; // PNG transparente vira fundo branco no JPEG
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            bitmap.close?.();
            const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
            if (blob && blob.size < file.size) {
                const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';
                const dt = new DataTransfer();
                dt.items.add(new File([blob], name, { type: 'image/jpeg', lastModified: Date.now() }));
                input.files = dt.files;
            }
            this.preview = URL.createObjectURL(input.files[0]);
        } catch {
            this.preview = null; // segue com o arquivo original; o servidor valida
        } finally {
            this.working = false;
        }
    },
});
