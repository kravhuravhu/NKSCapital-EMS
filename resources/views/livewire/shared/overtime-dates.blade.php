<fieldset class="mb-3 oa-form-full">
    <legend class="nks-label">Dates and hours</legend>
    @if (empty($dateOptions))
        <p class="nks-help">Select an employee to see available dates.</p>
    @endif
    @foreach ($overtimeDates as $index => $entry)
        <div class="d-flex flex-wrap gap-2 mb-2" wire:key="overtime-date-{{ $index }}">
            <select wire:model="overtimeDates.{{ $index }}.date" class="nks-select w-auto" aria-label="Overtime date {{ $index + 1 }}">
                <option value="">Select a date</option>
                @foreach ($dateOptions as $date => $option)
                    <option value="{{ $date }}" @disabled($option['blocked'])>{{ $option['label'] }}</option>
                @endforeach
            </select>
            @isset($requestProjects)
                <select wire:model="overtimeDates.{{ $index }}.project_id" class="nks-select w-auto" aria-label="Project for date {{ $index + 1 }}">
                    <option value="">All projects including Other (manual task)</option>
                    @foreach ($requestProjects as $project)
                        <option value="{{ $project['id'] }}">{{ $project['name'] ?: $project['project_code'] }}</option>
                    @endforeach
                </select>
            @endisset
            <input type="number" wire:model="overtimeDates.{{ $index }}.hours" min="0.5" max="24" step="0.01"
                   class="nks-input w-auto" placeholder="Hours" aria-label="Hours for date {{ $index + 1 }}">
            <button type="button" class="nks-btn nks-btn--outline"
                    wire:click="removeOvertimeDate({{ $index }})">Remove</button>
        </div>
    @endforeach
    <button type="button" class="nks-btn nks-btn--outline" wire:click="addOvertimeDate"
            @disabled(empty($dateOptions) || count($overtimeDates) >= 31)>Add date</button>
</fieldset>
