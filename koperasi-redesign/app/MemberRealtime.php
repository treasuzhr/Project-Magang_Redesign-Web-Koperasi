<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class MemberRealtime
{
    public const HEADER = 'X-Member-Refresh';

    private const AREAS = [
        'anggota.dashboard' => 'dashboard',
        'anggota.pesanan.index' => 'orders',
        'anggota.pesanan.detail' => 'orders',
        'anggota.pinjaman.index' => 'loans',
        'anggota.pinjaman.riwayat' => 'loans',
        'anggota.pinjaman.detail' => 'loans',
        'anggota.simpanan.tab' => 'savings',
        'anggota.simpanan.detail' => 'savings',
    ];

    public static function area(Request $request): ?string
    {
        return self::AREAS[$request->route()?->getName()] ?? null;
    }

    public static function isDataRequest(Request $request): bool
    {
        return $request->isMethod('GET') && $request->header(self::HEADER) === '1' && self::area($request) !== null;
    }

    public static function view(View $view): View|Response
    {
        if (! self::isDataRequest(request())) {
            return $view;
        }

        return response($view->fragments(), 200, [
            self::HEADER => '1',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
