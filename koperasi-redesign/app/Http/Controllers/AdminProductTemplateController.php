<?php

namespace App\Http\Controllers;

use App\ProductCsvImporter;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminProductTemplateController extends Controller
{
    public function __invoke(): StreamedResponse
    {
        abort_unless(auth()->user()?->isMarketAdmin(), 403);

        if (request()->query('format') === 'xlsx') {
            return response()->streamDownload(function (): void {
                $writer = new Writer;
                $writer->openToFile('php://output');
                try {
                    $writer->getCurrentSheet()->setName('produk');
                    $writer->getCurrentSheet()->setColumnWidthForRange(22, 1, count(ProductCsvImporter::HEADERS));
                    $writer->addRow(Row::fromValues(ProductCsvImporter::HEADERS, (new Style)->setFontBold()));
                } finally {
                    $writer->close();
                }
            }, 'templat-produk.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        return response()->streamDownload(function (): void {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ProductCsvImporter::HEADERS, ',', '"', '');
            fclose($stream);
        }, 'templat-produk.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
