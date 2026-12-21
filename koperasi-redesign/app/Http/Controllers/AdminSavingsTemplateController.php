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
        $user = auth()->user();
        abort_unless($user?->role === 'admin' || $user?->isSavingsUnitHead(), 403);

        $type = request()->query('jenis', 'wajib');
        abort_unless(in_array($type, SimpananTransaksi::JENIS_LEDGER, true), 404);

        if (request()->query('format') === 'xlsx') {
            return response()->streamDownload(function () use ($type): void {
                $writer = new Writer;
                $writer->openToFile('php://output');
                try {
                    $writer->getCurrentSheet()->setName('setoran');
                    $writer->getCurrentSheet()->setColumnWidthForRange(24, 1, count(SavingsCsvImporter::HEADERS));
                    $writer->addRow(Row::fromValues(SavingsCsvImporter::HEADERS, (new Style)->setFontBold()));
                    $writer->addRow(Row::fromValues(['000000000000000001', $type, 100000, today()->toDateString(), 'CONTOH - hapus baris ini']));
                } finally {
                    $writer->close();
                }
            }, 'templat-setoran.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        return response()->streamDownload(function () use ($type): void {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, SavingsCsvImporter::HEADERS, ',', '"', '');
            fputcsv($stream, ['000000000000000001', $type, '100000', today()->format('Y-m-d'), 'CONTOH - hapus baris ini'], ',', '"', '');
            fclose($stream);
        }, 'templat-setoran.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
