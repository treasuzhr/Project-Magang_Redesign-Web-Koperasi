<?php

namespace App\Http\Controllers;

use App\MemberWorkbookImporter;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminMemberTemplateController extends Controller
{
    public function __invoke(): StreamedResponse
    {
        abort_unless(auth()->user()?->role === 'admin', 403);

        if (request()->query('format') === 'csv') {
            return response()->streamDownload(function (): void {
                $stream = fopen('php://output', 'wb');
                fwrite($stream, "\xEF\xBB\xBF");
                fputcsv($stream, MemberWorkbookImporter::PROFILE_HEADERS, ',', '"', '');
                fclose($stream);
            }, 'templat-impor-anggota.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response()->streamDownload(function (): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            try {
                $style = (new Style)->setFontBold();
                $writer->getCurrentSheet()->setName('m_anggota');
                $writer->getCurrentSheet()->setColumnWidthForRange(24, 1, count(MemberWorkbookImporter::PROFILE_HEADERS));
                $writer->addRow(Row::fromValues(MemberWorkbookImporter::PROFILE_HEADERS, $style));
            } finally {
                $writer->close();
            }
        }, 'templat-impor-anggota.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
