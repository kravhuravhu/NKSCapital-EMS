@props(['optional' => false])

<div class="nks-help" x-cloak>
    <p class="mb-1" role="status" x-show="uploadInProgress">Preparing file…</p>
    <p class="mb-1" role="status" x-show="uploadStatus === 'ready'">File ready.</p>
    <p class="mb-1 text-danger" role="alert" x-show="uploadStatus === 'failed'">
        The file could not be uploaded. Check its type and size, then choose it again.
    </p>
    <p class="mb-1" role="status" x-show="uploadStatus === 'cancelled'">Upload cancelled. Choose the file again.</p>

    @if ($optional)
        <button type="button" class="nks-btn nks-btn--outline nks-btn--sm"
                x-show="uploadStatus !== 'idle' && ! uploadInProgress" x-on:click="removeUpload">
            Remove attachment
        </button>
    @endif
</div>
