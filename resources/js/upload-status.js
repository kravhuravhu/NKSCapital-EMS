document.addEventListener('alpine:init', () => {
    window.Alpine.data('nksUploadStatus', (field) => ({
        uploadStatus: 'idle',
        uploadListeners: null,

        init() {
            this.uploadListeners = new AbortController();
            const uploadEvents = {
                'livewire-upload-start': 'uploading',
                'livewire-upload-finish': 'ready',
                'livewire-upload-error': 'failed',
                'livewire-upload-cancel': 'cancelled',
            };

            for (const [event, state] of Object.entries(uploadEvents)) {
                this.$root.addEventListener(event, ({ target }) => {
                    if (target === this.$refs.uploadInput) {
                        this.uploadStatus = state;
                        if (state === 'failed' || state === 'cancelled') target.value = '';
                    }
                }, { signal: this.uploadListeners.signal });
            }
        },

        destroy() {
            this.uploadListeners?.abort();
        },

        get uploadInProgress() {
            return ['uploading', 'clearing'].includes(this.uploadStatus);
        },

        get uploadBlocked() {
            return this.uploadInProgress || ['failed', 'cancelled'].includes(this.uploadStatus);
        },

        async removeUpload() {
            if (this.uploadInProgress) return;

            this.uploadStatus = 'clearing';
            try {
                await this.$wire.$set(field, null);
                this.$refs.uploadInput.value = '';
                this.uploadStatus = 'idle';
            } catch {
                this.uploadStatus = 'failed';
            }
        },
    }));
});
