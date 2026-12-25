<?php

namespace App\Http\Controllers;

use App\LoanWorkflow;
use App\MemberOverview;
use App\Models\Pinjaman;
use App\Models\PinjamanJenis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminLoanDocumentController extends Controller
{
    public function __invoke(Pinjaman $pinjaman, MemberOverview $overview, Request $request): StreamedResponse
    {
        abort_unless(LoanWorkflow::canView($pinjaman, auth()->user()), 403);
        $document = $request->query('document', 'akad_document');
        abort_unless(is_string($document) && isset(PinjamanJenis::DOCUMENT_PATHS[$document]), 404);
        $path = $overview->privateDocumentPath($pinjaman->{PinjamanJenis::DOCUMENT_PATHS[$document]});
        abort_if($path === null, 404);

        return Storage::disk('local')->download($path, basename($path));
    }
}
