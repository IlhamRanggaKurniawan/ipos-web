<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Cetak Barcode</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 12px; }
        .bar { margin-bottom: 12px; font-size: 13px; }
        .grid { display: flex; flex-wrap: wrap; gap: 6px; }
        .label { width: 55mm; border: 1px dashed #bbb; padding: 3mm; text-align: center; page-break-inside: avoid; }
        .label .name { font-size: 10px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .label svg { width: 100%; height: 14mm; }
        .label .text { font-size: 10px; letter-spacing: 1px; }
        @media print { .bar { display: none; } .label { border-color: transparent; } }
    </style>
</head>
<body>
    <div class="bar"><button onclick="window.print()">Cetak</button> {{ count($labels) }} label.</div>
    <div class="grid">
        @forelse ($labels as $l)
            <div class="label">
                <div class="name">{{ $l['name'] }}{{ $l['unit'] ? ' ('.$l['unit'].')' : '' }}</div>
                {!! $l['svg'] !!}
                <div class="text">{{ $l['text'] }}</div>
            </div>
        @empty
            <p>Tidak ada item untuk dicetak.</p>
        @endforelse
    </div>
</body>
</html>
