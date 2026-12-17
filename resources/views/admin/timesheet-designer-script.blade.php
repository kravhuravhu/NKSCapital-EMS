<script>
function timesheetDesigner(draft, saveUrl, labels) {
    draft.settings.document ??= draft.documentDefaults
    const header = draft.settings.header
    const footer = draft.settings.footer
    for (const part of ['header', 'footer']) {
        draft.settings[part].style = { ...draft.appearance[part], ...draft.settings[part].style }
    }
    footer.page_format ??= 'full'
    footer.page_align ??= 'inherit'
    header.layout ??= 'stacked'
    header.logo_align ??= header.align
    header.logo_width_percent ??= 25
    return {
        watermark: '',
        savedWatermark: '',
        markError: '',
        originalType: draft.settings.watermark.type,
        logo: '',
        savedLogo: '',
        reading: false,
        logoError: '',
        init() {
            this.watermark = this.savedWatermark = this.$el.dataset.watermark || ''
            this.logo = this.savedLogo = this.$el.dataset.logo || ''
        },
        notify(type, title, message = '') {
            if (typeof window.nksToast === 'function') {
                window.nksToast(type, title, message, type === 'success' ? 5200 : 8500)
            }
        },
        get documentTitle() {
            const period = draft.samples.period
            const [month, year] = period.split(' ')
            const fields = {period, month, year}
            return this.settings.name.replace(/\[\[(period|month|year)\]\]/g, (_, key) => fields[key])
        },
        useMonthlyTitle() {
            const name = this.settings.name.trim()
            const fixed = /\b(January|February|March|April|May|June|July|August|September|October|November|December)(?: +\d{4})?\b/i
            const title = fixed.test(name) ? name.replace(fixed, '[[period]]') : (name || 'Timesheet') + ' [[period]]'
            if (title.length > 120) return this.notify('warning', 'Shorten the template name before adding the period.')
            this.settings.name = title
        },
        displayText(part) {
            return (this.settings[part].text || '').replace(/\[\[([a-z_]+)\]\]/g, (match, name) =>
                Object.hasOwn(draft.samples, name) ? draft.samples[name] : match)
        },
        insertField(part, key, input) {
            const value = input.value
            const token = '[[' + key + ']]'
            const start = input.selectionStart
            const updated = value.slice(0, start) + token + value.slice(input.selectionEnd)
            if (updated.length > input.maxLength) {
                this.notify('warning', 'Text limit reached', 'Shorten the text before inserting another field.')
                return
            }
            this.settings[part].text = updated
            this.$nextTick(() => {
                input.focus()
                input.setSelectionRange(start + token.length, start + token.length)
            })
        },
        typeStyle(part) {
            const s = this.settings[part].style
            return {
                fontFamily: {sans: 'Arial, sans-serif', serif: 'Georgia, serif', mono: 'monospace'}[s.font],
                fontSize: s.size + 'px', color: s.colour, fontWeight: s.bold ? 700 : 400,
                fontStyle: s.italic ? 'italic' : 'normal', textDecoration: s.underline ? 'underline' : 'none',
                whiteSpace: 'pre-wrap', textAlign: this.settings[part].align
            }
        },
        edgeStyle(part) {
            const s = this.settings[part].style
            const side = part === 'header' ? 'Bottom' : 'Top'
            return {
                ['border' + side]: s.border === 'none' ? '0px none transparent' : s.border_width + 'px ' + s.border + ' ' + s.border_colour,
                ['padding' + side]: s.spacing + 'px'
            }
        },
        roles: draft.roles,
        dates: {'d M Y': '14 Dec 2026', 'd/m/Y': '14/12/2026', 'Y-m-d': '2026-12-14', 'd M Y H:i': '14 Dec 2026 16:30'},
        sampleNames: {employee: 'QA-Employee', l1: 'QA-Manager', l2: 'QA-Director', client: 'QA-Client'},
        get doc() { return this.settings.document },
        get visibleRoles() { return this.doc.order.filter(key => this.doc.blocks[key].visible) },
        get separate() { return this.doc.page_break === 'new' && this.visibleRoles.length > 0 },
        slots(zone, page) {
            if (page !== (this.separate ? 2 : 1)) return []
            return this.visibleRoles.filter(role => this.doc.blocks[role].position === zone)
        },
        shiftRole(index, step) {
            const order = this.doc.order
            if (index + step < 0 || index + step >= order.length) return
            const [role] = order.splice(index, 1)
            order.splice(index + step, 0, role)
        },
        pageLabel(page) {
            const count = this.separate ? 2 : 1
            return {full: 'Page ' + page + ' of ' + count, short: 'Page ' + page,
                number: String(page), fraction: page + ' / ' + count}[this.settings.footer.page_format]
        },
        get pageStyle() {
            const m = this.doc.margins
            const width = this.settings.orientation === 'landscape' ? 297 : 210
            return {padding: [m.top,m.right,m.bottom,m.left].map(n => n * 100 / width + '%').join(' ')}
        },
        cellStyle(key, row) {
            const t = this.doc.table
            const line = t.border === 'none' ? 'none' : t.thickness + 'px ' + t.border + ' ' + t.colour
            const style = {
                height: t.height + 'px', padding: t.padding + 'px', border: t.grid ? line : 'none',
                borderBottom: line, whiteSpace: 'normal', overflowWrap: 'anywhere'
            }
            if (row === -1) return {...style, width: this.columnWidth(key), backgroundColor: t.heading,
                color: t.text, fontSize: t.size + 'px', fontWeight: t.bold ? 700 : 400,
                fontFamily: {sans: 'Arial, sans-serif', serif: 'Georgia, serif', mono: 'monospace'}[t.font]}
            if (row === 'total') return {...style, backgroundColor: this.doc.totals.fill,
                fontWeight: this.doc.totals.bold ? 700 : 400, textAlign: key === 'date' ? 'left' : this.doc.totals.align}
            return {...style, backgroundColor: t.striped && row % 2 ? t.stripe : 'transparent'}
        },
        get inlineHeader() {
            return this.logo && this.settings.header.type === 'text' && this.settings.header.layout === 'inline'
        },
        get rowStyle() {
            if (!this.inlineHeader) return {}
            const h = this.settings.header
            return {
                display: 'flex', gap: '3%', alignItems: 'center',
                flexDirection: h.logo_align === 'right' ? 'row-reverse' : 'row',
                justifyContent: h.logo_align === 'center' ? 'center' : 'space-between'
            }
        },
        get logoStyle() {
            const h = this.settings.header
            return this.inlineHeader
                ? { width: h.logo_width_percent + '%', minWidth: '0', flexShrink: 1 }
                : { textAlign: h.logo_align }
        },
        get textStyle() {
            const h = this.settings.header
            return this.inlineHeader
                ? { width: h.width_percent + '%', minWidth: '0', textAlign: h.align, flexShrink: 1 }
                : { textAlign: h.align }
        },
        columnWidth(key) {
            const widths = this.doc.widths
            const total = this.settings.columns.reduce((sum, k) => sum + widths[k], 0)
            return 100 * widths[key] / total + '%'
        },
        async chooseImage(input, target) {
            const key = target === 'logo' ? 'logoError' : 'markError'
            const reject = message => {
                this[key] = message
                this.notify('error', 'Image could not be loaded', message)
            }
            const file = input.files[0]
            input.value = ''
            if (!file || this.busy || this.reading) return
            this[key] = this.notice = ''
            if (!['image/png', 'image/jpeg'].includes(file.type) || !file.size || file.size > 1048576) {
                reject('Select a PNG or JPEG up to 1 MiB.')
                return
            }
            this.reading = true
            try {
                const url = await new Promise((resolve, reject) => {
                    const reader = new FileReader()
                    reader.onload = () => resolve(reader.result)
                    reader.onerror = reject
                    reader.readAsDataURL(file)
                })
                const image = new Image()
                image.src = url
                await image.decode()
                if (Math.max(image.naturalWidth, image.naturalHeight) > 2048) {
                    reject('Choose an image no larger than 2048 × 2048 pixels.')
                    return
                }
                this[target] = url
            } catch {
                reject('Could not open this image. Select another PNG or JPEG.')
            } finally {
                this.reading = false
            }
        },
        settings: draft.settings,
        revision: draft.revision,
        saveUrl,
        published: draft.published ?? null,
        historyRows: draft.history ?? [],
        async readResult(response, saving) {
            if ([401, 419].includes(response.status)) {
                this.error = 'Sign in again and refresh the designer. Copy any unsaved changes before refreshing.'
                this.notify('warning', 'Session expired', this.error)
                return null
            }
            const data = await response.json()
            if (response.status !== 422) return data ?? {}

            const password = data.field === 'password' || data.errors?.password
            const title = password ? 'Password confirmation failed' :
                saving ? 'Invalid layout settings' : 'Publication request invalid'
            this.error = data.errors?.password?.[0] || data.message || 'Review the submitted values and try again.'
            this.notify('warning', title, this.error)
            return null
        },
        async publishLayout(field, source = null) {
            if (!field.value) return this.notify('warning', 'Password required', 'Enter your password to publish.')
            if (this.busy || this.dirty || !this.revision || this.reading) return
            const target = source ? source.revision : this.revision
            const action = source ? 'Restore' : 'Publish'
            if (!confirm(action + ' revision ' + target + ' for ' + draft.samples.client +
                '? Only future PDFs will change. The saved draft and existing PDFs will stay unchanged.')) return
            this.busy = true
            this.error = this.notice = ''
            try {
                const body = JSON.stringify({revision: this.revision, password: field.value,
                    expected: this.historyRows[0]?.id ?? 0, restore: source?.id ?? null})
                field.value = ''
                const response = await fetch(saveUrl + '/publish', {
                    method: 'POST', mode: 'same-origin', credentials: 'same-origin', redirect: 'error',
                    headers: {'Content-Type': 'application/json', Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body
                })
                const result = await this.readResult(response, false)
                if (result === null) return
                if (!response.ok || Number(result.revision) !== Number(target)) {
                    this.notify('error', 'Publication failed', response.status === 409 ? 'Reload the latest revision.' : 'Check your session and publication storage.')
                    return
                }
                this.historyRows = result.history
                this.published = result.revision
                this.notice = 'Published revision ' + result.revision
                this.notify('success', source ? 'Layout restored' : 'Layout published', this.notice)
            } catch {
                this.notify('error', 'Publication unconfirmed', 'Reload to check the published revision.')
            } finally {
                this.busy = false
            }
        },
        labels,
        saved: JSON.stringify(draft.settings),
        busy: false,
        error: '',
        notice: '',
        get dirty() { return this.watermark !== this.savedWatermark || this.logo !== this.savedLogo || this.saved !== JSON.stringify(this.settings) },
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
            if (this.busy || this.reading) return
            if (!this.doc.totals.label.trim() || this.doc.order.some(key => !this.doc.blocks[key].label.trim())) {
                this.error = 'Provide a totals label and a label for every signature slot.'
                this.notify('warning', 'Label required', this.error)
                return
            }
            if (this.settings.watermark.type === 'image' && !this.watermark) {
                this.error = 'Select a watermark image or choose Text or None.'
                this.notify('warning', 'Watermark required', this.error)
                return
            }
            this.busy = true
            this.error = this.notice = ''
            const snapshot = JSON.stringify(this.settings)
            try {
                const change = this.logo === this.savedLogo ? {}
                    : this.logo ? { logo_upload: this.logo.split(',')[1] } : { remove_logo: true }
                if (this.watermark !== this.savedWatermark) {
                    if (this.watermark) change.watermark_upload = this.watermark.split(',')[1]
                    else change.remove_watermark = true
                }
                const body = JSON.stringify({
                    ...change,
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
                if (response.status === 413) {
                    this.error = 'The server rejected the image size. Try smaller images.'
                    this.notify('error', 'Upload failed', this.error)
                    return
                }
                const data = await this.readResult(response, true)
                if (data === null) return
                if (!response.ok || data.revision !== this.revision + 1) {
                    this.error = response.status < 500 && data.message
                        ? data.message : 'Save could not be confirmed. Your edits are still here.'
                    const warning = [409, 429].includes(response.status)
                    this.notify(warning ? 'warning' : 'error',
                        response.status === 409 ? 'Editing conflict' : 'Draft not saved', this.error)
                    return
                }
                this.revision = data.revision
                this.savedWatermark = this.watermark
                this.originalType = this.settings.watermark.type
                this.savedLogo = this.logo
                this.saved = snapshot
                this.notice = 'Draft saved. Published timesheets are unchanged.'
                this.notify('success', 'Draft saved', 'Revision ' + this.revision + ' · Published timesheets are unchanged.')
            } catch {
                this.error = 'Save could not be confirmed. Check your connection and sign-in before retrying.'
                this.notify('error', 'Save failed', this.error)
            } finally {
                this.busy = false
            }
        }
    }
}
</script>
