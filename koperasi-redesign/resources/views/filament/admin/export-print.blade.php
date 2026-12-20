<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            color: #22362b;
            background: #f2f6f1;
            font: 14px/1.45 system-ui, sans-serif;
        }
        .report {
            max-width: 1440px;
            margin: 32px auto;
            padding: 32px;
            border: 1px solid #d9e4d9;
            border-radius: 20px;
            background: #fff;
        }
        .report-header {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            padding: 0 0 20px;
            margin-bottom: 24px;
            border-bottom: 2px solid #82ab50;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 9px;
            margin: 0 0 10px;
            color: #375148;
            font-size: 0.85em;
            font-weight: 650;
        }
        .brand img { width: 26px; height: 26px; object-fit: contain; }
        h1 { margin: 0; color: #143d2e; font-size: 2.2em; line-height: 1.1; }
        .report-date { margin: 7px 0 0; color: #4d6156; font-size: 0.9em; }
        .print-button {
            min-height: 42px;
            padding: 8px 17px;
            border: 0;
            border-radius: 999px;
            background: #143d2e;
            color: #fff;
            font: inherit;
            font-weight: 650;
            cursor: pointer;
        }
        .print-button:hover { background: #235740; }
        .print-button:focus-visible { outline: 2px solid #487632; outline-offset: 3px; }
        .report-table { overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; font-variant-numeric: tabular-nums; }
        th, td {
            padding: 9px 10px;
            border-bottom: 1px solid #dce5db;
            text-align: left;
            vertical-align: top;
            overflow-wrap: anywhere;
        }
        thead th { background: #e4eee0; color: #143d2e; font-weight: 700; }
        tbody tr:nth-child(even) { background: #f5f8f4; }
        @media screen and (max-width: 1488px) {
            .report { margin-inline: 24px; }
        }
        @media screen and (max-width: 600px) {
            .report { margin: 12px; padding: 16px; border-radius: 12px; }
            .report-table table { min-width: 620px; }
        }
        @media print {
            body { background: #fff; font-size: 8pt; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .report { max-width: none; margin: 0; padding: 0; border: 0; border-radius: 0; }
            .report-header { margin-bottom: 4mm; padding-bottom: 3mm; break-inside: avoid; break-after: avoid; }
            .brand { margin-bottom: 2mm; }
            .brand img { width: 6mm; height: 6mm; }
            .print-button { display: none; }
            .report-table { overflow: visible; }
            thead { display: table-header-group; }
            th, td { padding: 1.5mm 1.6mm; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <main class="report">
        <header class="report-header">
            <div>
                <p class="brand"><img src="{{ asset('favicon.svg') }}" alt=""> PRIMKOP Pullahta Hankam</p>
                <h1>{{ $title }}</h1>
                <p class="report-date">Diekspor {{ $exportedOn }}</p>
            </div>
            <button type="button" class="print-button" onclick="window.print()">Cetak / Simpan PDF</button>
        </header>
        <div class="report-table">
            <table aria-label="{{ $title }}">
                <thead><tr>
                    @foreach ($headers as $header)
                        <th scope="col">{{ ucfirst(str_replace('_', ' ', $header)) }}</th>
                    @endforeach
                </tr></thead>
                <tbody>
