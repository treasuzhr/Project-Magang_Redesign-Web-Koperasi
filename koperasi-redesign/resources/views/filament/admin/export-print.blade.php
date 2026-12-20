<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { font: 14px system-ui, sans-serif; margin: 24px; color: #17251d; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #b6c4b9; text-align: left; padding: 5px; overflow-wrap: anywhere; }
        button { margin-bottom: 12px; }
        @media print {
            body { font-size: 10px; margin: 0; }
            button { display: none; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    <table>
        <thead><tr>
            @foreach ($headers as $header)
                <th scope="col">{{ str_replace('_', ' ', $header) }}</th>
            @endforeach
        </tr></thead>
        <tbody>
