/**
 * Receipt photo (spec section 5): opens the camera, shows a preview with Retake, and uploads with a progress bar.
 *
 * To work on slow mobile data the photo is shrunk IN THE PHONE first (max 1600 px wide, JPEG),
 * so a 4 MB camera photo usually uploads as ~300 KB. HEIC photos (iPhone) that the browser cannot
 * open are converted to JPEG with heic2any, which is only downloaded when such a photo is picked.
 * The server still checks and compresses the file again.
 */
const MAX_WIDTH = 1600;
const MAX_BYTES = 5 * 1024 * 1024;

async function decode(file) {
    try {
        return await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch (e) {
        const isHeic = /heic|heif/i.test(file.type) || /\.(heic|heif)$/i.test(file.name);
        if (!isHeic) throw e;
        const { default: heic2any } = await import('heic2any');
        const jpeg = await heic2any({ blob: file, toType: 'image/jpeg', quality: 0.9 });
        return await createImageBitmap(Array.isArray(jpeg) ? jpeg[0] : jpeg);
    }
}

async function shrink(file) {
    const bitmap = await decode(file);
    const scale = Math.min(1, MAX_WIDTH / bitmap.width);
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close?.();
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));
    return new File([blob], 'receipt.jpg', { type: 'image/jpeg' });
}

export default (existingUrl, messages) => ({
    preview: existingUrl || null,
    hasNew: false,
    busy: false,
    progress: 0,
    error: '',

    open(input) {
        this.$refs[input].value = '';
        this.$refs[input].click();
    },

    async picked(event) {
        const original = event.target.files?.[0];
        if (!original) return;
        this.error = '';
        this.busy = true;
        this.progress = 0;

        let file;
        try {
            file = await shrink(original);
        } catch (e) {
            this.busy = false;
            this.error = messages.unreadable;
            return;
        }
        if (file.size > MAX_BYTES) {
            this.busy = false;
            this.error = messages.tooBig;
            return;
        }

        if (this.hasNew && this.preview) URL.revokeObjectURL(this.preview);
        this.preview = URL.createObjectURL(file);
        this.hasNew = true;

        this.$wire.upload('photo', file,
            () => { this.busy = false; this.progress = 100; },
            () => { this.busy = false; this.error = messages.failed; },
            (e) => { this.progress = e.detail.progress; },
        );
    },
});
