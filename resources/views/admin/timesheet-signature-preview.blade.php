<div class="sign26" :class="{stack26: doc.arrangement === 'stacked', bottom26: '{{ $zone }}' === 'bottom'}"
     x-show="slots('{{ $zone }}', {{ $page }}).length">
    <template x-for="role in slots('{{ $zone }}', {{ $page }})" :key="role">
        <section class="block26" :style="{textAlign: doc.blocks[role].align, paddingTop: doc.blocks[role].spacing + 'px'}">
            <strong x-text="doc.blocks[role].label"></strong>
            <div>
                <svg viewBox="0 0 200 44" aria-label="Sample signature only" role="img"
                     :style="{width: doc.blocks[role].width + '%',height:'auto',display:'inline-block',verticalAlign:'bottom'}">
                    <rect x="1" y="1" width="198" height="42" rx="6" fill="#edf3fa"/>
                    <text x="100" y="28" text-anchor="middle" font-size="16" font-style="italic" fill="#476684">SAMPLE ONLY</text>
                </svg>
            </div>
            <div class="line26" x-show="doc.blocks[role].line"></div>
            <div x-show="doc.blocks[role].name" x-text="sampleNames[role]"></div>
            <div x-show="doc.blocks[role].designation" x-text="roles[role]"></div>
            <div x-show="doc.blocks[role].date" x-text="dates[doc.blocks[role].format]"></div>
        </section>
    </template>
</div>
