<?php

namespace App\Http\Controllers;

use App\ShuCsvImporter;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminShuTemplateController
{
    public function __invoke(): StreamedResponse
    {
        abort_unless(auth()->user()?->role === 'admin', 403);

        if (request()->query('format') === 'xlsx') {
            return response()->streamDownload(function (): void {
                $writer = new Writer;
                $writer->openToFile('php://output');
                try {
                    $writer->getCurrentSheet()->setName('t_shu');
                    $columns = array_keys(ShuCsvImporter::COOPERATIVE_COLUMNS);
                    $writer->addRow(Row::fromValues($columns, (new Style)->setFontBold()));
                    foreach ($columns as $index => $header) {
                        $writer->getCurrentSheet()->setColumnWidth(max(20, strlen($header) + 3), $index + 1);
                    }
                } finally {
                    $writer->close();
                }
            }, 'templat-shu-koperasi.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        return response()->streamDownload(function (): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, ShuCsvImporter::HEADERS, ',', '"', '');
            fputcsv($file, [
                'CONTOH', 2030, 100000, 250000, 12345, 50000, 678, 10000, 500,
                2000, 100, 1000, 50, 150, 13823,
            ], ',', '"', '');
            fclose($file);
        }, 'template-impor-shu-anggota.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
