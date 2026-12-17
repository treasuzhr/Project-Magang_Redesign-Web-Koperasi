<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;

class AdminQueueSessionController
{
    public function __invoke(Request $request): Response
    {
        $response = response()->noContent()->header('Cache-Control', 'no-store');
        if (! $request->boolean('probe') || ! config('filament.broadcasting.echo')) {
            return $response;
        }

        $options = config('broadcasting.connections.reverb.options');
        $url = sprintf('%s://%s:%d/up', $options['scheme'], $options['host'], $options['port']);
        $available = rescue(fn (): bool => Http::connectTimeout(1)->timeout(1)->withoutRedirecting()
            ->get($url)->json('health') === 'OK', false, report: false);

        return $response->header('X-Admin-Reverb-Ready', $available ? '1' : '0');
    }
}
