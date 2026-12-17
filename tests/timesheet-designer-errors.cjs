// Run with Node 18+ from the repository root. No network or database required.
const assert = require('node:assert/strict')
const fs = require('node:fs')
const vm = require('node:vm')
const script = fs.readFileSync('resources/views/admin/timesheet-designer-script.blade.php', 'utf8')
    .trim().replace(/^<script>|<\/script>$/g, '')

async function check(action, status, payload, title, message) {
    let toast
    const context = {
        document: { querySelector: () => ({ content: 'test' }) },
        window: { nksToast: (...args) => { toast = args } },
        confirm: () => true,
        fetch: async () => new Response(typeof payload === 'string' ? payload : JSON.stringify(payload), { status })
    }
    vm.runInNewContext(script, context)
    const draft = {
        revision: 7, published: 5, samples: { client: 'QA-Test' }, appearance: {},
        settings: { header: {}, footer: {}, watermark: { type: 'none' },
            document: { totals: { label: 'Total' }, order: [] } }
    }
    const editor = context.timesheetDesigner(draft, '/test', {})
    const field = { value: 'dummy' }
    if (action === 'save') {
        editor.settings.name = 'QA-Unsaved'
        await editor.save(field)
        assert.equal(editor.settings.name, 'QA-Unsaved')
        assert.equal(editor.dirty, status !== 200)
    } else {
        await editor.publishLayout(field, action === 'restore' ? { id: 1, revision: 4 } : null)
    }
    assert.equal(toast?.[1], title)
    if (message) assert.match(toast[2], message)
    assert.equal(field.value, '')
    assert.equal(editor.busy, false)
    assert.equal(editor.revision, action === 'save' && status === 200 ? 8 : 7)
    assert.equal(editor.published, status !== 200 || action === 'save' ? 5 : action === 'restore' ? 4 : 7)
    console.log('PASS', action, status, title)
}

async function main() {
    for (const action of ['save', 'publish', 'restore']) {
        await check(action, 422, {field:'password', message:'Incorrect password.'}, 'Password confirmation failed', /Incorrect password/)
        for (const code of [401, 419]) await check(action, code, '<html>Expired</html>', 'Session expired', /Sign in/)
    }
    await check('save', 422, {field:'layout', message:'Invalid margin.'}, 'Invalid layout settings', /Invalid margin/)
    await check('save', 409, {message:'Draft changed.'}, 'Editing conflict')
    await check('save', 413, 'Too large', 'Upload failed')
    await check('save', 429, {message:'Please wait.'}, 'Draft not saved', /Please wait/)
    await check('save', 200, {revision:8}, 'Draft saved')
    await check('publish', 200, {revision:7, history:[]}, 'Layout published')
    await check('restore', 200, {revision:4, history:[]}, 'Layout restored')
}
main().catch(error => { console.error(error); process.exitCode = 1 })

function checkMonthlyLayout() {
    const context = {}
    vm.runInNewContext(script, context)
    const editor = context.timesheetDesigner({
        samples: {period:'November 2026'}, appearance:{},
        settings: {name:'QA-December Timesheet', header:{}, footer:{}, watermark:{type:'none'},
            document:{order:['l1'], blocks:{l1:{visible:true, position:'notes'}}, page_break:'new'}}
    }, '/test', {})
    assert.equal(editor.documentTitle, 'QA-December Timesheet')
    editor.useMonthlyTitle()
    assert.equal(editor.settings.name, 'QA-[[period]] Timesheet')
    assert.equal(editor.documentTitle, 'QA-November 2026 Timesheet')
    assert.equal(editor.dirty, true)
    editor.settings.name = '[[year]] / [[month]]'
    assert.equal(editor.documentTitle, '2026 / November')
    assert.equal(editor.slots('notes', 2).length, 1)
    editor.doc.page_break = 'auto'
    assert.equal(editor.slots('notes', 1).length, 1)
    assert.equal(editor.slots('notes', 2).length, 0)
    console.log('PASS monthly title and signature page selection')
}
checkMonthlyLayout()
