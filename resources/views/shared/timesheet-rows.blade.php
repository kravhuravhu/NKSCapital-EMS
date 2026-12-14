@php
    $columns = ['regular' => 'Standard', 'overtime' => 'Overtime', 'weekend' => 'Weekend / Holiday', 'total' => 'Total'];
@endphp
<div style="{{ ($printSheet ?? false) ? '' : 'overflow-x:auto' }}">
    <table class="{{ $tableClass }}" style="width:100%;border-collapse:collapse;{{ ($printSheet ?? false) ? 'table-layout:fixed' : 'min-width:880px' }}">
        <thead>
            <tr>
                @foreach (['Date' => 11, 'Day' => 6, 'Project / Task' => 16, 'Description' => 24, 'WFH' => 6] as $label => $width)
                    <th scope="col" style="width:{{ $width }}%">{{ $label }}</th>
                @endforeach
                @foreach ($columns as $label)
                    <th scope="col" style="text-align:right">{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($sheetReport['groups'] as $date => $tasks)
                @foreach ($tasks as $task)
                    <tr>
                        @if ($loop->first)
                            <td rowspan="{{ count($tasks) }}">{{ \Carbon\Carbon::parse($date)->format('d M Y') }}</td>
                            <td rowspan="{{ count($tasks) }}">{{ \Carbon\Carbon::parse($date)->format('D') }}</td>
                        @endif
                        <td style="white-space:normal;word-wrap:break-word">{{ $task['project'] }}</td>
                        <td style="white-space:normal;word-wrap:break-word">{{ $task['description'] !== '' ? $task['description'] : '—' }}</td>
                        <td>{{ $task['wfh'] }}</td>
                        @foreach ($columns as $key => $label)
                            <td style="text-align:right;font-variant-numeric:tabular-nums">{{ number_format($task[$key], 2) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            @endforeach

            <tr>
                <td colspan="5"><strong>Total hours</strong></td>
                @foreach ($columns as $key => $label)
                    <td style="text-align:right"><strong>{{ number_format($sheetReport['totals'][$key], 2) }}</strong></td>
                @endforeach
            </tr>
        </tbody>
    </table>
</div>
