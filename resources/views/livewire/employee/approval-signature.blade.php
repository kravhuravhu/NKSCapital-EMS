<section class="panel mb-3 p-3" aria-labelledby="approval-signature-title" x-data="approvalSignature">
    <h2 id="approval-signature-title">Approval signature</h2>
    <p>Type, draw, or upload your signature. Your saved signature is used when you finalize an approval.</p>

    @if ($signature)
        <p><strong>Current signature</strong></p>
        <img src="data:image/png;base64,{{ base64_encode($signature->signature_png) }}"
             width="320" height="100" class="img-fluid mb-3" alt="Your saved approval signature">
    @endif

    <div wire:ignore>
        <canvas x-ref="pad" width="640" height="200"
                class="border rounded d-block mb-2"
                style="width: 100%; max-width: 640px; height: auto; touch-action: none; background: white;"
                aria-label="Draw your signature"
                @pointerdown="start($event)" @pointermove="move($event)"
                @pointerup="stop($event)" @pointercancel="stop($event)"
                @lostpointercapture="stop($event)"></canvas>

        <div class="d-flex flex-wrap gap-2 mb-2 align-items-end">
            <label class="flex-grow-1">
                Type your signature
                <input type="text" class="form-control" maxlength="80" autocomplete="name"
                       x-model="typedText" @input="renderTyped()" :disabled="busy"
                       placeholder="Enter the name you sign with">
            </label>
            <label>
                Font style
                <select class="form-select" x-model="font" @change="renderTyped()" :disabled="busy">
                    <option value="cursive">Signature script</option>
                    <option value="serif">Classic serif</option>
                    <option value="sans-serif">Clean sans serif</option>
                </select>
            </label>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-2">
            <button type="button" class="nks-btn nks-btn--outline" @click="clear()" :disabled="busy">Clear canvas</button>
            <label>
                Upload signature
                <input type="file" class="form-control" accept="image/png,image/jpeg" :disabled="busy" @change="upload($event)">
            </label>
            <button type="button" class="nks-btn nks-btn--primary" @click="save()" :disabled="busy || ! source">
                Save signature
            </button>
        </div>
        <p role="alert" x-text="error" x-show="error"></p>
        <p role="status" x-show="busy">Saving signature…</p>
    </div>
</section>
