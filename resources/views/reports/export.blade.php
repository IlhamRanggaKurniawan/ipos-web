<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
        h1 { font-size: 15px; margin: 0; }
        .meta { color: #555; margin: 2px 0 10px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #eee; text-align: left; border: 1px solid #999; padding: 3px 5px; }
        td { border: 1px solid #ccc; padding: 2px 5px; }
        .r { text-align: right; }
        tr.header td { background: #f3f4f6; font-weight: bold; }
        tr.sub td, tr.total td { font-weight: bold; }
        tr.total td { border-top: 2px solid #333; }
        tfoot td { font-weight: bold; background: #f5f5f5; }
        .notice { margin-top: 8px; color: #555; font-style: italic; }
        @media print { .noprint { display: none; } }
    </style>
</head>
<body>
@php($right = fn ($i) => in_array($columns[$i]['type'] ?? 'text', ['money', 'qty'], true) ? 'r' : '')
<h1>{{ $company }}</h1>
<h1>{{ $title }}</h1>
<div class="meta">{{ $subtitle }} @if($subtitle) | @endif Dicetak {{ $printedAt }}</div>
<table>
    <thead><tr>@foreach($columns as $c)<th class="{{ in_array($c['type'] ?? 'text', ['money','qty'], true) ? 'r' : '' }}">{{ $c['label'] }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach($rows as $row)
        <tr class="{{ $row['style'] }}">@foreach($row['cells'] as $i => $cell)<td class="{{ $right($i) }}">{{ $cell }}</td>@endforeach</tr>
    @endforeach
    @if(count($rows) === 0)<tr><td colspan="{{ count($columns) }}">Tidak ada data.</td></tr>@endif
    </tbody>
    @if($totals)
        <tfoot><tr>@foreach($totals as $i => $cell)<td class="{{ $right($i) }}">{{ $i === 0 && $cell === '' ? 'TOTAL' : $cell }}</td>@endforeach</tr></tfoot>
    @endif
</table>
@if($notice)<div class="notice">{{ $notice }}</div>@endif
@if($print)<script>window.onload = () => window.print();</script>@endif
</body>
</html>
