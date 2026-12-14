<details>
    <summary>Signatures</summary>
    <p>Sample marks only. These slots do not grant approval or change the workflow.</p>
    <label>Arrangement
        <select x-model="doc.arrangement">
            <option value="paired">Side by side · two per row</option>
            <option value="stacked">Stacked</option>
        </select>
    </label>
    <label>Page break
        <select x-model="doc.page_break">
            <option value="auto">Keep blocks together in the flow</option>
            <option value="new">Start signatures on a new page</option>
        </select>
    </label>
    <small x-show="doc.page_break === 'new'">The separate page follows the notes. Bottom slots stay at the foot of that page.</small>
    <small x-show="doc.page_break === 'auto'">Position sets the section. Arrows reorder slots within each section.</small>
    <template x-for="(role, index) in doc.order" :key="role">
        <div class="slot26">
            <div class="row22">
                <label style="flex:1"><input type="checkbox" x-model="doc.blocks[role].visible"> <span x-text="roles[role]"></span></label>
                <button type="button" class="mini" :aria-label="'Move up ' + roles[role]" :disabled="index === 0" @click="shiftRole(index,-1)">↑</button>
                <button type="button" class="mini" :aria-label="'Move down ' + roles[role]" :disabled="index === doc.order.length-1" @click="shiftRole(index,1)">↓</button>
            </div>
            <details x-show="doc.blocks[role].visible">
                <summary>Signature settings</summary>
                <label>Signature label<input maxlength="80" x-model="doc.blocks[role].label"></label>
                <label>Position
                    <select x-model="doc.blocks[role].position">
                        <option value="totals">Below totals</option>
                        <option value="notes">Below notes</option>
                        <option value="bottom">Bottom of page</option>
                    </select>
                </label>
                <label>Alignment
                    <select x-model="doc.blocks[role].align">
                        <option value="left">Left</option><option value="center">Centre</option><option value="right">Right</option>
                    </select>
                </label>
                <label>Signature width <span x-text="doc.blocks[role].width + '%'"></span>
                    <input type="range" min="10" max="100" x-model.number="doc.blocks[role].width">
                </label>
                <label>Space above <span x-text="doc.blocks[role].spacing + ' px'"></span>
                    <input type="range" min="0" max="40" x-model.number="doc.blocks[role].spacing">
                </label>
                <div class="fields25">
                    @foreach (['line'=>'Signature line','name'=>'Name','designation'=>'Designation','date'=>'Signed date'] as $key => $caption)
                        <label><input type="checkbox" x-model="doc.blocks[role].{{ $key }}"> {{ $caption }}</label>
                    @endforeach
                </div>
                <label x-show="doc.blocks[role].date">Date format
                    <select x-model="doc.blocks[role].format">
                        <template x-for="(example, format) in dates" :key="format">
                            <option :value="format" x-text="example"></option>
                        </template>
                    </select>
                </label>
            </details>
        </div>
    </template>
    <small x-show="!visibleRoles.length">No sample signatures selected. Existing approvals remain unchanged.</small>
</details>
<details>
    <summary>Page and information</summary>
    <small>A4 margins in millimetres</small>
    <div class="pair25">
        @foreach (['top','right','bottom','left'] as $edge)
            <label>{{ ucfirst($edge) }} <span x-text="doc.margins.{{ $edge }} + ' mm'"></span>
                <input type="range" min="0" max="35" x-model.number="doc.margins.{{ $edge }}">
            </label>
        @endforeach
    </div>
    @foreach (['employee'=>'Employee details', 'notes'=>'Notes'] as $key => $caption)
        <label>{{ $caption }}
            <select x-model="doc.{{ $key }}">
                @if ($key === 'employee')
                    <option value="above">Above title</option><option value="below">Below title</option>
                @else
                    <option value="before">Before table</option><option value="hidden">Hide notes</option>
                @endif
                <option value="after">After table</option>
            </select>
        </label>
        <label>{{ $caption }} alignment
            <select x-model="doc.{{ $key }}_align">
                <option value="left">Left</option><option value="center">Centre</option><option value="right">Right</option>
            </select>
        </label>
    @endforeach
</details>
<details>
    <summary>Table and totals</summary>
    @foreach (['height'=>['Minimum row height',16,70],'padding'=>['Cell padding',0,12],'size'=>['Heading font size',8,18],'thickness'=>['Border width',1,4]] as $key => $range)
        <label>{{ $range[0] }} <span x-text="doc.table.{{ $key }} + ' px'"></span>
            <input type="range" min="{{ $range[1] }}" max="{{ $range[2] }}" x-model.number="doc.table.{{ $key }}">
        </label>
    @endforeach
    <div class="pair25">
        <label>Heading font<select x-model="doc.table.font"><option value="sans">Sans serif</option><option value="serif">Serif</option><option value="mono">Monospace</option></select></label>
        <label>Table border<select x-model="doc.table.border"><option value="none">None</option><option value="solid">Solid</option><option value="dashed">Dashed</option><option value="dotted">Dotted</option></select></label>
        @foreach (['heading'=>'Header fill','text'=>'Header text','colour'=>'Line colour','stripe'=>'Stripe colour'] as $key => $caption)
            <label>{{ $caption }}<input type="color" x-model="doc.table.{{ $key }}"></label>
        @endforeach
    </div>
    <div class="fields25">
        <label><input type="checkbox" x-model="doc.table.bold"> Bold headings</label>
        <label><input type="checkbox" x-model="doc.table.striped"> Alternate rows</label>
        <label><input type="checkbox" x-model="doc.table.grid"> Full grid</label>
    </div>
    <label>Totals label<input maxlength="40" x-model="doc.totals.label"></label>
    <div class="pair25">
        <label>Totals fill<input type="color" x-model="doc.totals.fill"></label>
        <label>Hours alignment<select x-model="doc.totals.align"><option value="left">Left</option><option value="center">Centre</option><option value="right">Right</option></select></label>
    </div>
    <label><input type="checkbox" x-model="doc.totals.bold"> Bold totals</label>
</details>
