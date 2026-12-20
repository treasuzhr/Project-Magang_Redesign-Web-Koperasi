<?php

namespace App\Http\Controllers;

use App\Models\SimpananTransaksi;
use App\SavingsCsvImporter;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminSavingsTemplateController extends Controller
{
    public function __invoke(): StreamedResponse
    {
        $type = request()->query('jenis', 'wajib');
        abort_unless(in_array($type, SimpananTransaksi::JENIS_LEDGER, true), 404);

        if (request()->query('format') === 'xlsx') {
            abort_unless(in_array($type, ['pokok', 'wajib'], true), 404);
            $sheetName = $type === 'pokok' ? 'simpanan_pokok' : 'simpanan_wajib_'.today()->year;
            $headers = $type === 'pokok'
                ? ['id', 'nrp_nip', 'tanggal', 'jumlah', 'flag']
                : ['no', 'nrp_nip', 'nama', 'pangkat', ...array_map('strtoupper', SavingsCsvImporter::MONTH_COLUMNS)];

            return response()->streamDownload(function () use ($sheetName, $headers): void {
                $writer = new Writer;
                $writer->openToFile('php://output');
                try {
                    $writer->getCurrentSheet()->setName($sheetName);
                    $writer->getCurrentSheet()->setColumnWidth(23, 2);
                    $writer->addRow(Row::fromValues($headers, (new Style)->setFontBold()));
                } finally {
                    $writer->close();
                }
            }, $sheetName.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        return response()->streamDownload(function () use ($type): void {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['nip', 'jenis', 'jumlah', 'tanggal', 'keterangan'], ',', '"', '');
            fputcsv($stream, ['000000000000000001', $type, '100000', today()->format('Y-m-d'), 'CONTOH - hapus baris ini'], ',', '"', '');
            fclose($stream);
        }, 'templat-setoran.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
