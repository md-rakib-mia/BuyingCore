@extends('documents.layout')

@section('title', $title)
@section('doc_title', $title)
@section('doc_subtitle')
    <div class="muted">Generated {{ $generatedAt }}</div>
@endsection

@section('content')
@if(!empty($filters))
    <table class="meta">
        @foreach($filters as $label => $value)
            <tr><td>{{ $label }}</td><td>{{ $value }}</td></tr>
        @endforeach
    </table>
@endif

<h2>{{ count($rows) }} {{ count($rows) === 1 ? 'row' : 'rows' }}</h2>
<table class="grid">
    <thead><tr>@foreach($columns as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse($rows as $row)
        <tr>@foreach($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ count($columns) }}" class="muted">No data for the selected filters.</td></tr>
    @endforelse
    </tbody>
</table>
@endsection
