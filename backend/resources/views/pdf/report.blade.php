@extends('pdf.layout')
@section('title', $table->title)
@section('content')
    @php($format = [\App\Modules\Reporting\Services\ReportTable::class, 'formatCell'])
    <h1>{{ $table->title }}</h1>
    <p class="muted">{{ $table->subtitle }}</p>
    <table>
        <thead>
        <tr>
            @foreach($table->columns as $column)
                <th class="{{ in_array($column['type'], ['money', 'number', 'percent']) ? 'num' : '' }}">{{ $column['label'] }}</th>
            @endforeach
        </tr>
        </thead>
        <tbody>
        @forelse($table->rows as $row)
            <tr>
                @foreach($table->columns as $key => $column)
                    <td class="{{ in_array($column['type'], ['money', 'number', 'percent']) ? 'num' : '' }}">{{ $format($row[$key] ?? null, $column['type']) }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($table->columns) }}" class="muted">Aucune donnée sur cette période.</td></tr>
        @endforelse
        @if($table->totals)
            <tr class="total">
                @foreach($table->columns as $key => $column)
                    <td class="{{ in_array($column['type'], ['money', 'number', 'percent']) ? 'num' : '' }}">
                        @php($value = $table->totals[$key] ?? null)
                        {{ is_string($value) ? $value : ($value === null ? '' : $format($value, $column['type'])) }}
                    </td>
                @endforeach
            </tr>
        @endif
        </tbody>
    </table>
@endsection
