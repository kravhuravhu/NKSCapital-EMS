<script>
function timesheetDesigner(draft, saveUrl, labels) {
    return {
        settings: draft.settings,
        revision: draft.revision,
        labels,
        saved: JSON.stringify(draft.settings),
        busy: false,
        error: '',
        notice: '',
        get dirty() { return this.saved !== JSON.stringify(this.settings) },
        get available() { return Object.keys(labels).filter(key => !this.settings.columns.includes(key)) },
        get markStyle() {
            const mark = this.settings.watermark
            return {
                left: mark.x_percent + '%', top: mark.y_percent + '%',
                width: mark.width_percent + '%', opacity: mark.opacity_percent / 100,
                transform: 'translate(-' + mark.x_percent + '%, -' + mark.y_percent + '%)'
            }
        },
        move(index, step) {
            const list = this.settings.columns
            if (index + step < 0 || index + step >= list.length) return
            const [item] = list.splice(index, 1)
            list.splice(index + step, 0, item)
        },
        remove(key) {
            if (!['date', 'total'].includes(key)) {
                this.settings.columns = this.settings.columns.filter(k => k !== key)
            }
        },
        async save(field) {
            if (this.busy) return
            this.busy = true
            this.error = this.notice = ''
            const snapshot = JSON.stringify(this.settings)
            try {
                const body = JSON.stringify({
                    settings: JSON.parse(snapshot), revision: this.revision,
                    schema_version: draft.schema_version, password: field.value
                })
                field.value = ''
                const response = await fetch(saveUrl, {
                    method: 'POST', mode: 'same-origin', credentials: 'same-origin', redirect: 'error',
                    headers: {
                        'Content-Type': 'application/json', Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }, body
                })
                const data = await response.json()
                if (!response.ok || data.revision !== this.revision + 1) {
                    this.error = response.status < 500 && data.message
                        ? data.message : 'Save could not be confirmed. Your edits are still here.'
                    return
                }
                this.revision = data.revision
                this.saved = snapshot
                this.notice = 'Draft saved. Published timesheets are unchanged.'
            } catch {
                this.error = 'Save could not be confirmed. Check your connection and sign-in before retrying.'
            } finally {
                this.busy = false
            }
        }
    }
}
</script>
