@extends('layouts.portal', ['title' => 'Timesheet designer', 'breadcrumb' => 'Timesheet designer'])
@section('content')
<style>
.td22{--line:#8596ab55;--ink:#235792;font-size:14px;line-height:1.5}
.td22 .bar,.td22 .row22{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.td22 .bar{justify-content:space-between;margin-bottom:16px}
.td22 .box{padding:18px;border:1px solid var(--line);border-radius:14px;min-width:0}
.td22 .grid22{display:grid;grid-template-columns:minmax(285px,340px) minmax(0,1fr);gap:18px;align-items:start}
.td22 label{display:block;margin:10px 0;font-weight:500}
.td22 fieldset{border:0;padding:0;margin:0;min-width:0}
.td22 input:not([type=checkbox]),.td22 select,.td22 textarea{display:block;width:100%;font:inherit;padding:8px;color:inherit;background:transparent;border:1px solid var(--line);border-radius:7px}
.td22 option{background:white;color:#172942}
.td22 details{padding:13px 0;border-bottom:1px solid var(--line)}
.td22 summary{font-weight:650;cursor:pointer}
.td22 .mini{border:1px solid var(--line);border-radius:6px;background:transparent;padding:4px 9px;color:inherit;cursor:pointer}
.td22 button:disabled{opacity:.42;cursor:default}
.td22 .row22{margin-top:8px;gap:5px}
.td22 .row22 span{flex:1}
.td22 .desk{background:#e6ecf3;color:#273c58;position:sticky;top:12px;max-height:88vh;overflow:auto}
.td22 .paper{position:relative;box-sizing:border-box;display:flex;flex-direction:column;background:white;margin:auto;width:100%;max-width:680px;min-width:570px;padding:5%;box-shadow:0 4px 18px #1c34441c;font-size:12px;overflow-wrap:anywhere}
.td22 .paper.landscape{max-width:950px;aspect-ratio:297/210}
.td22 .paper.portrait{aspect-ratio:210/297}
.td22 .brand22{font-size:19px;font-weight:750;color:var(--ink)}
.td22 .paper h2{font-size:19px;margin:22px 0 6px;color:#142b48}
.td22 .paper table{width:100%;table-layout:fixed;border-collapse:collapse;font-size:11px;margin:20px 0}
.td22 .paper :is(td,th){padding:7px 3px;text-align:left;border-bottom:1px solid #d7e1ec;white-space:normal;overflow-wrap:anywhere}
.td22 .paper th{background:#203f64;color:white}
.td22 .paper .foot22{margin-top:auto;border-top:1px solid #d7e1ec;padding-top:10px;white-space:pre-line}
.td22 .paper th{overflow-wrap:normal;font-size:10px}
.td22 .paper th[data-field="description"]{white-space:nowrap}
.td22 .paper td[data-field="description"]{word-break:normal;overflow-wrap:break-word;hyphens:auto}
.td22 .paper{isolation:isolate}
.td22 .mark22{position:absolute;z-index:-1;max-height:100%;overflow:hidden;font-size:clamp(15px,3vw,40px);text-align:center;font-weight:bold;pointer-events:none}
.td22 [x-cloak]{display:none!important}
.td22 .pair25{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.td22 .pair25 label{min-width:0}
.td22 input[type=color]{height:38px;padding:3px;cursor:pointer}
.td22 .fields25{display:flex;gap:6px;flex-wrap:wrap;margin:6px 0 12px}
.td22 .fields25 button{font-size:12px}
.td22 .fields25 label{margin:0}
.td22 .slot26{border-top:1px solid var(--line);margin-top:8px}
.td22 .slot26 details{padding:0 0 8px;border:0;font-size:13px}
.td22 .sign26{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 6%;break-inside:avoid;margin-bottom:12px}
.td22 .sign26.stack26{grid-template-columns:1fr}
.td22 .block26{break-inside:avoid;line-height:1.4;font-size:11px;min-width:0}
.td22 .line26{border-top:1px solid #61728c;margin:4px 0}
.td22 .bottom26{margin-top:auto}
.td22 .paper .foot22.pinned26{margin-top:0}
.td22 .paper + .paper,.td22 .paper.next26{margin-top:18px;break-before:page}
.td22 .paper tr{break-inside:avoid}
.td22 .paper>*:not(.mark22){flex-shrink:0}
.td22 .problem{background:#ffefeb;color:#912c18;border-radius:8px;padding:12px}
@media(max-width:950px){.td22 .grid22{grid-template-columns:1fr}.td22 .desk{position:static;max-height:none}}
</style>
<section class="td22">
    <div class="bar">
        <a href="{{ route('portal.admin.client-templates', [], false) }}">← Client Templates</a>
        <label>Active client
            <select onchange="if(this.value) { const url = this.value; this.selectedIndex = Array.from(this.options).findIndex(o => o.defaultSelected); location.assign(url) }">
                <option value="" disabled @selected(!$clientId)>Select a client</option>
                @foreach ($clients as $id => $company)
                    <option value="{{ route('portal.admin.designer', $id, false) }}" @selected($clientId === $id)>{{ $company }} · #{{ $id }}</option>
                @endforeach
            </select>
        </label>
    </div>
    @if ($error)
        <p class="problem" role="alert">{{ $error }}</p>
    @elseif ($clients->isEmpty())
        <p class="box">Add an active client in Clients to start designing a timesheet.</p>
    @elseif (!$draft)
        <p class="box">Choose a client above to start a new layout or reopen its saved draft. Existing uploads stay in Client Templates.</p>
    @else
        @php
            $labels = ['date'=>'Date','day'=>'Day','project'=>'Project / Task','description'=>'Description','wfh'=>'WFH',
                'standard'=>'Standard','overtime'=>'Overtime','weekend_holiday'=>'Weekend / Holiday','total'=>'Total'];
            $samples = [
                ['11 Dec','Fri','QA-Training','Documentation','No','8.00','2.00','0.00','10.00'],
                ['13 Dec','Sun','QA-Project','Review','Yes','0.00','0.00','3.00','3.00'],
                ['14 Dec','Mon','Leave','Annual leave','—','8.00','0.00','0.00','8.00'],
                ['Totals','','','','','16.00','2.00','3.00','21.00'],
            ];
        @endphp
        @php
            $draft['documentDefaults'] = \App\Services\TimesheetDocumentLayout::defaults();
            $draft['roles'] = \App\Services\TimesheetDocumentLayout::ROLES;
            $draft['appearance'] = [
                'header' => \App\Services\ClientTimesheetLayout::appearance('header'),
                'footer' => \App\Services\ClientTimesheetLayout::appearance('footer'),
            ];
            $draft['samples'] = [
                'client' => $clients[$clientId], 'employee' => 'QA-Employee',
                'employee_no' => 'QA-001', 'project' => 'QA-Project', 'period' => 'December 2026',
            ];
            $logoData = $draft['logo_data'] ?? '';
            $watermarkData = $draft['watermark_data'] ?? '';
            unset($draft['logo_data'], $draft['watermark_data']);
        @endphp
        @include('admin.timesheet-designer-script')
        <div class="grid22" data-logo="{{ $logoData }}" data-watermark="{{ $watermarkData }}" x-cloak x-data="timesheetDesigner(@js($draft), @js(route('portal.admin.designer.save', $clientId, false)), @js($labels))"
            x-on:livewire:navigate.document="if ((dirty || busy) && !confirm('Leave the designer and discard unsaved changes?')) $event.preventDefault()"
            x-on:beforeunload.window="if (dirty || busy) { $event.preventDefault(); $event.returnValue = true }">
            <form class="box" x-on:submit.prevent="save($refs.secret)" method="post">
                <div class="bar">
                    <strong>{{ $clients[$clientId] }}</strong>
                    <small x-text="dirty ? 'Unsaved changes' : revision ? 'Draft · revision ' + revision : 'New draft'"></small>
                </div>
                <fieldset x-bind:disabled="busy">
                    <label>Template name<input required maxlength="120" x-model="settings.name" x-on:invalid="notify('warning', 'Template name required')"></label>
                    <small>Printed title supports [[month]], [[year]] and [[period]] (month and year).</small>
                    <button type="button" x-show="!settings.name.includes('[[')" x-on:click="useMonthlyTitle()">Use timesheet month and year</button>
                    <small x-show="separate">Signatures start on a separate page.</small>
                    <button type="button" x-show="separate" x-on:click="doc.page_break = 'auto'">Fit signatures below the table when space allows</button>
                    <button type="button" x-show="doc.order.some(role => doc.blocks[role].format !== 'd M Y')"
                            x-on:click="doc.order.forEach(role => doc.blocks[role].format = 'd M Y')">Use 14 Dec 2026 date style for all signatures</button>
                    <label>Page orientation
                        <select x-model="settings.orientation"><option value="portrait">Portrait</option><option value="landscape">Landscape</option></select>
                    </label>
                    <details open>
                        <summary>Client logo</summary>
                        <small>PNG or JPEG · 1 MiB max · up to 2048 × 2048 px</small>
                        <label><span x-text="logo ? 'Replace logo' : 'Upload logo'"></span>
                            <input type="file" accept="image/png,image/jpeg" x-bind:disabled="reading" x-on:change="chooseImage($event.target, 'logo')">
                        </label>
                        <p x-show="reading" role="status">Reading image…</p>
                        <p class="problem" x-show="logoError" role="alert" x-text="logoError"></p>
                        <div x-show="logo">
                            <label>Logo alignment
                                <select x-model="settings.header.logo_align">
                                    <option value="left">Left</option><option value="center">Center</option><option value="right">Right</option>
                                </select>
                            </label>
                            <label>Logo width <span x-text="settings.header.logo_width_percent + '%'"></span>
                                <input type="range" min="5" max="100" x-model.number="settings.header.logo_width_percent">
                            </label>
                            <button type="button" class="mini" :disabled="reading" @click="logo = ''; logoError = ''">Remove logo</button>
                            <p><small>Set header display to None to show the logo alone.</small></p>
                        </div>
                        <button type="button" class="mini" x-show="logo !== savedLogo" :disabled="reading"
                            @click="logo = savedLogo; logoError = ''">Undo logo change</button>
                    </details>
                    @foreach (['header'=>'Header','watermark'=>'Watermark','footer'=>'Footer'] as $part => $caption)
                        <details @if ($part === 'header') open @endif>
                            <summary>{{ $caption }}</summary>
                            @if ($part !== 'footer')
                                <label>Display<select x-model="settings.{{ $part }}.type">
                                    <option value="none">None</option><option value="text">Text</option>
                                    @if ($part === 'watermark')
                                        <option value="image">Image</option>
                                    @endif
                                </select></label>
                                @if ($part === 'header')
                                    <label x-show="logo && settings.header.type === 'text'">Header layout
                                        <select x-model="settings.header.layout">
                                            <option value="stacked">Stacked</option>
                                            <option value="inline">Side by side</option>
                                        </select>
                                        <small x-show="inlineHeader">Logo alignment controls the order. Widths shrink to fit the row.</small>
                                    </label>
                                @else
                                    <div x-show="settings.watermark.type === 'image'">
                                        <label><span x-text="watermark ? 'Replace watermark' : 'Upload watermark'"></span>
                                            <input type="file" accept="image/png,image/jpeg" :disabled="reading"
                                                @change="chooseImage($event.target, 'watermark')">
                                        </label>
                                        <small>PNG or JPEG · 1 MiB max · up to 2048 × 2048 px</small>
                                        <p role="alert" class="problem" x-show="markError" x-text="markError"></p>
                                    </div>
                                    <div class="row22">
                                        <button type="button" class="mini" x-show="watermark" :disabled="reading"
                                            @click="watermark = ''; markError = ''; if (settings.watermark.type === 'image') settings.watermark.type = 'none'">Remove watermark image</button>
                                        <button type="button" class="mini" x-show="watermark !== savedWatermark" :disabled="reading"
                                            @click="watermark = savedWatermark; settings.watermark.type = originalType; markError = ''">Undo image change</button>
                                    </div>
                                @endif
                            @endif
                            <div @if ($part !== 'footer') x-show="settings.{{ $part }}.type !== 'none'" @endif>
                                <label @if ($part === 'watermark') x-show="settings.watermark.type === 'text'" @endif>{{ $caption }} text<textarea x-ref="{{ $part }}Content" rows="2" maxlength="{{ $part === 'footer' ? 500 : 255 }}" x-model="settings.{{ $part }}.text"></textarea></label>
                                @if ($part !== 'watermark')
                                    <small>Insert a field at the cursor</small>
                                    <div class="fields25">
                                        @foreach (\App\Services\ClientTimesheetLayout::FIELDS as $field => $label)
                                            <button class="mini" type="button" @click="insertField('{{ $part }}', '{{ $field }}', $refs.{{ $part }}Content)">+ {{ $label }}</button>
                                        @endforeach
                                    </div>
                                    <label>Alignment<select x-model="settings.{{ $part }}.align">
                                        <option value="left">Left</option><option value="center">Center</option><option value="right">Right</option>
                                    </select></label>
                                @endif
                                @if ($part === 'footer')
                                    <label><input type="checkbox" x-model="settings.footer.page_numbers"> Show page numbers</label>
                                    <div x-show="settings.footer.page_numbers" class="pair25">
                                        <label>Format
                                            <select x-model="settings.footer.page_format">
                                                <option value="full">Page 1 of 1</option>
                                                <option value="short">Page 1</option>
                                                <option value="fraction">1 / 1</option>
                                                <option value="number">1</option>
                                            </select>
                                        </label>
                                        <label>Page alignment
                                            <select x-model="settings.footer.page_align">
                                                <option value="inherit">Use footer</option>
                                                <option value="left">Left</option>
                                                <option value="center">Center</option>
                                                <option value="right">Right</option>
                                            </select>
                                        </label>
                                    </div>
                                @else
                                    @foreach (($part === 'header' ? ['width'=>'Width'] : ['width'=>'Width','x'=>'Horizontal position','y'=>'Vertical position','opacity'=>'Opacity']) as $key => $label)
                                        <label>{{ $label }} <span x-text="settings.{{ $part }}.{{ $key }}_percent + '%'"></span>
                                            <input type="range" min="{{ in_array($key,['x','y']) ? 0 : 1 }}" max="100" x-model.number="settings.{{ $part }}.{{ $key }}_percent">
                                        </label>
                                    @endforeach
                                @endif
                            </div>
                            @if ($part !== 'watermark')
                                <details>
                                    <summary>{{ $caption }} style and spacing</summary>
                                    <div class="pair25">
                                        <label>Font
                                            <select x-model="settings.{{ $part }}.style.font">
                                                <option value="sans">Sans serif</option>
                                                <option value="serif">Serif</option>
                                                <option value="mono">Monospace</option>
                                            </select>
                                        </label>
                                        <label>Text colour<input type="color" x-model="settings.{{ $part }}.style.colour"></label>
                                    </div>
                                    <div class="fields25">
                                        @foreach (['bold', 'italic', 'underline'] as $attribute)
                                            <label><input type="checkbox" x-model="settings.{{ $part }}.style.{{ $attribute }}"> {{ ucfirst($attribute) }}</label>
                                        @endforeach
                                    </div>
                                    <label>Font size <span x-text="settings.{{ $part }}.style.size + ' px'"></span>
                                        <input type="range" min="8" max="36" x-model.number="settings.{{ $part }}.style.size">
                                    </label>
                                    <label>Spacing {{ $part === 'header' ? 'below header' : 'above footer' }}
                                        <span x-text="settings.{{ $part }}.style.spacing + ' px'"></span>
                                        <input type="range" min="0" max="48" x-model.number="settings.{{ $part }}.style.spacing">
                                    </label>
                                    <label>Border
                                        <select x-model="settings.{{ $part }}.style.border">
                                            <option value="none">None</option><option value="solid">Solid</option>
                                            <option value="dashed">Dashed</option><option value="dotted">Dotted</option>
                                        </select>
                                    </label>
                                    <div class="pair25" x-show="settings.{{ $part }}.style.border !== 'none'">
                                        <label>Line colour<input type="color" x-model="settings.{{ $part }}.style.border_colour"></label>
                                        <label>Line width <span x-text="settings.{{ $part }}.style.border_width + ' px'"></span>
                                            <input type="range" min="1" max="5" x-model.number="settings.{{ $part }}.style.border_width">
                                        </label>
                                    </div>
                                </details>
                            @endif
                        </details>
                    @endforeach
                    @include('admin.timesheet-document-controls')
                    <details>
                        <summary>Columns</summary>
                        <small>Date and Total are required. Drag a slider to change its share of the available width.</small>
                        <template x-for="(key, i) in settings.columns" :key="key">
                            <div class="row22">
                                <span x-text="labels[key] + ' · ' + Math.round(parseFloat(columnWidth(key))) + '%'"></span>
                                <button class="mini" type="button" :aria-label="'Move up ' + labels[key]" :disabled="!i" @click="move(i,-1)">↑</button>
                                <button class="mini" type="button" :aria-label="'Move down ' + labels[key]" :disabled="i === settings.columns.length-1" @click="move(i,1)">↓</button>
                                <button class="mini" type="button" :aria-label="'Hide ' + labels[key]" :disabled="['date','total'].includes(key)" @click="remove(key)">×</button>
                                <input type="range" min="3" max="60" :aria-label="labels[key] + ' width'" x-model.number="doc.widths[key]">
                            </div>
                        </template>
                        <div class="row22"><template x-for="key in available" :key="key">
                            <button class="mini" type="button" @click="settings.columns.push(key)" x-text="'+ ' + labels[key]"></button>
                        </template></div>
                    </details>
                    <label>Confirm your password<input type="password" autocomplete="current-password" x-ref="secret" required x-on:invalid="notify('warning', 'Password required', 'Confirm your password to save this draft.')"></label>
                    <div class="bar">
                        <button type="submit" :disabled="reading || busy" class="nks-btn nks-btn--primary" x-text="busy ? 'Saving…' : 'Save draft'"></button>
                        <button type="button" class="mini" @click="location.reload()">Reload</button>
                    </div>
                    <div class="bar">
                        <button class="mini" type="button" :disabled="!revision || dirty || reading || busy"
                            @click="window.open(saveUrl + '/preview?revision=' + revision, '_blank', 'noopener')">Preview PDF</button>
                        <button class="mini" type="button" :disabled="!revision || dirty || reading || busy || published == revision"
                            @click="publishLayout($refs.secret)">Publish layout</button>
                    </div>
                    <small x-text="published ? 'Published revision ' + published : 'No published layout'"></small>
                    <small>Save before previewing. Re-enter your password to publish for future PDFs. Existing files stay unchanged.</small>
                    <details>
                        <summary>Publication history <span x-text="historyRows.length"></span></summary>
                        <small x-show="!historyRows.length">No published versions yet.</small>
                        <small>Restore switches future PDFs to an earlier layout. Your saved draft stays editable. Enter your password above to restore.</small>
                        <div style="max-height:22rem;overflow:auto">
                            <template x-for="(item,index) in historyRows" :key="item.id">
                                <section style="padding:10px 0;border-bottom:1px solid #d7e1ec">
                                    <strong x-text="'Revision ' + item.revision + (index === 0 ? ' · Active' : '')"></strong>
                                    <small x-text="'#' + item.id + (item.restored_from ? ' · Restored from #' + item.restored_from : ' · Published') +
                                        (item.actor_id ? ' · User #' + item.actor_id : '') + ' · ' + (item.created_at ?? '')"></small>
                                    <div class="bar">
                                        <button type="button" class="mini" @click="window.open(saveUrl + '/preview?event=' + item.id, '_blank', 'noopener')">Preview PDF</button>
                                        <button type="button" class="mini" :disabled="busy || dirty || reading || published == item.revision"
                                            @click="publishLayout($refs.secret,item)">Restore</button>
                                    </div>
                                </section>
                            </template>
                        </div>
                    </details>
                </fieldset>
                <p role="alert" class="problem" x-show="error" x-text="error"></p>
                <p role="status" x-show="notice && !dirty" x-text="notice"></p>
            </form>
            <aside class="box desk" aria-label="Sample timesheet">
                <div class="bar"><strong>Live preview</strong><small>Sample data · A4 · Draft only</small></div>
                @foreach ([1, 2] as $page)
                @if ($page === 2)
                    <template x-if="separate">
                @endif
                <div class="paper {{ $page === 2 ? 'next26' : '' }}" :class="settings.orientation" :style="pageStyle">
                    <div class="mark22" x-show="settings.watermark.type === 'text'" :style="markStyle" x-text="settings.watermark.text"></div>
                    <template x-if="settings.watermark.type === 'image' && watermark">
                        <img class="mark22" alt="Watermark preview" :src="watermark" :style="markStyle"
                             style="display:block;height:auto;object-fit:contain">
                    </template>
                    <div :style="{...rowStyle, ...edgeStyle('header')}">
                    <div x-show="logo" :style="logoStyle">
                        <template x-if="logo">
                            <img alt="Client logo" :src="logo" :style="{width: inlineHeader ? '100%' : settings.header.logo_width_percent + '%'}"
                                 style="display:inline-block;height:auto;max-width:100%;vertical-align:middle;margin-bottom:10px">
                        </template>
                    </div>
                    <div class="brand22" x-show="settings.header.type === 'text'" :style="{...textStyle, ...typeStyle('header'), whiteSpace: 'normal'}">
                        <span style="display:inline-block;white-space:pre-wrap" :style="{width: inlineHeader ? '100%' : settings.header.width_percent + '%'}" x-text="displayText('header')"></span>
                    </div>
                    </div>
                    @if ($page === 1)
                    <div x-show="doc.employee === 'above'" :style="{textAlign:doc.employee_align}">QA-Employee · December 2026</div>
                    <h2 x-text="documentTitle"></h2>
                    <div x-show="doc.employee === 'below'" :style="{textAlign:doc.employee_align}">QA-Employee · December 2026</div>
                    <div x-show="doc.notes === 'before'" :style="{textAlign:doc.notes_align}">QA-Notes · Monthly work summary</div>
                    <table>
                        <thead><tr><template x-for="key in settings.columns" :key="key"><th :data-field="key" :style="cellStyle(key,-1)" x-text="labels[key]"></th></template></tr></thead>
                        <tbody>
                            @foreach ($samples as $sample)
                                <tr x-data="{ cells: @js(array_combine(array_keys($labels), $sample)) }">
                                    <template x-for="key in settings.columns" :key="key">
                                        <td :data-field="key" :style="cellStyle(key, {{ $loop->last ? "'total'" : $loop->index }})"
                                            x-text="{{ $loop->last ? "key === 'date' ? doc.totals.label : " : '' }}cells[key]"></td>
                                    </template>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @else
                        <h2 x-text="documentTitle"></h2>
                        <div>QA-Employee · Signatures · Sample only</div>
                    @endif
                    @include('admin.timesheet-signature-preview', ['zone' => 'totals'])
                    @if ($page === 1)
                        <div x-show="doc.employee === 'after'" :style="{textAlign:doc.employee_align}">QA-Employee · December 2026</div>
                        <div x-show="doc.notes === 'after'" :style="{textAlign:doc.notes_align}">QA-Notes · Monthly work summary</div>
                    @endif
                    @include('admin.timesheet-signature-preview', ['zone' => 'notes'])
                    @include('admin.timesheet-signature-preview', ['zone' => 'bottom'])
                    <div class="foot22" :class="{pinned26: slots('bottom', {{ $page }}).length > 0}" :style="{...edgeStyle('footer'), textAlign: settings.footer.align, whiteSpace: 'normal'}">
                        <div :style="typeStyle('footer')" x-text="displayText('footer')"></div>
                        <div x-show="settings.footer.page_numbers" :style="{...typeStyle('footer'), textAlign: settings.footer.page_align}" x-text="pageLabel({{ $page }})"></div>
                    </div>
                </div>
                @if ($page === 2)
                    </template>
                @endif
                @endforeach
            </aside>
        </div>
    @endif
</section>
@endsection
