document.addEventListener('alpine:init', () => {
    window.Alpine.data('approvalSignature', () => ({
        source: null,
        pointer: null,
        busy: false,
        error: '',
        typedText: '',
        font: 'cursive',

        renderTyped() {
            if (this.busy || ! this.$refs.pad) return;
            const pad = this.$refs.pad;
            const ctx = pad.getContext('2d');
            ctx.clearRect(0, 0, pad.width, pad.height);
            this.error = '';

            if (! this.typedText.trim()) {
                this.source = null;
                return;
            }

            const text = this.typedText.trim().slice(0, 80);
            const family = this.font === 'serif' ? 'Georgia, serif'
                : this.font === 'sans-serif' ? 'Arial, sans-serif'
                : 'cursive';
            let size = 72;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillStyle = '#111827';
            do {
                ctx.font = `italic ${size}px ${family}`;
                size -= 2;
            } while (ctx.measureText(text).width > pad.width - 48 && size >= 24);
            ctx.fillText(text, pad.width / 2, pad.height / 2, pad.width - 48);
            this.source = 'typed';
        },

        point(event) {
            const pad = this.$refs.pad;
            const rect = pad.getBoundingClientRect();

            return [
                (event.clientX - rect.left) * pad.width / rect.width,
                (event.clientY - rect.top) * pad.height / rect.height,
            ];
        },

        start(event) {
            if (this.busy || this.pointer !== null || event.button !== 0) return;
            if (this.source !== 'drawn') this.clear();

            this.pointer = event.pointerId;
            this.source = 'drawn';
            this.error = '';
            const pad = this.$refs.pad;
            const ctx = pad.getContext('2d');
            const [x, y] = this.point(event);
            pad.setPointerCapture(event.pointerId);
            ctx.strokeStyle = '#111827';
            ctx.lineWidth = 3;
            ctx.lineCap = 'round';
            ctx.beginPath();
            ctx.moveTo(x, y);
            ctx.lineTo(x + 0.1, y);
            ctx.stroke();
        },

        move(event) {
            if (event.pointerId !== this.pointer || this.busy) return;
            const ctx = this.$refs.pad.getContext('2d');
            const [x, y] = this.point(event);
            ctx.lineTo(x, y);
            ctx.stroke();
            ctx.beginPath();
            ctx.moveTo(x, y);
        },

        stop(event) {
            if (event.pointerId === this.pointer) this.pointer = null;
        },

        clear() {
            const pad = this.$refs.pad;
            pad.getContext('2d').clearRect(0, 0, pad.width, pad.height);
            this.source = null;
            this.pointer = null;
            this.typedText = '';
            this.error = '';
        },

        async upload(event) {
            if (this.busy) return;
            const file = event.target.files[0];
            event.target.value = '';
            if (! file) return;

            this.error = '';
            if (! ['image/png', 'image/jpeg'].includes(file.type) || file.size > 2 * 1024 * 1024) {
                this.error = 'Choose a PNG or JPEG image up to 2 MB.';
                return;
            }

            const url = URL.createObjectURL(file);
            const image = new Image();
            image.src = url;
            try {
                await image.decode();
                if (this.busy || ! this.$refs.pad) return;
                const pad = this.$refs.pad;
                const scale = Math.min(pad.width / image.width, pad.height / image.height);
                const width = image.width * scale;
                const height = image.height * scale;
                this.clear();
                pad.getContext('2d').drawImage(image, (pad.width - width) / 2, (pad.height - height) / 2, width, height);
                this.source = 'uploaded';
            } catch {
                this.error = 'This image could not be read. Choose a valid PNG or JPEG.';
            } finally {
                URL.revokeObjectURL(url);
            }
        },

        async save() {
            if (this.busy || ! this.source || this.pointer !== null) return;
            this.busy = true;
            this.error = '';
            try {
                const png = this.$refs.pad.toDataURL('image/png').split(',')[1];
                await this.$wire.saveApprovalSignature(this.source, png);
            } catch {
                this.error = 'The signature could not be saved. Try again.';
            } finally {
                this.busy = false;
            }
        },
    }));
});
