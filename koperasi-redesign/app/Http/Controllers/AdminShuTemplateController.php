<?php

namespace App\Http\Controllers;

use App\ShuCsvImporter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminShuTemplateController
{
    public function __invoke(): StreamedResponse
    {
        abort_unless(auth()->user()?->role === 'admin', 403);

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
