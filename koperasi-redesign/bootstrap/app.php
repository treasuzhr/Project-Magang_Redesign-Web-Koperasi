<?php

use App\Http\Middleware\PreventPrivatePageCaching;
use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\EnforceSessionLifetime;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trimStrings(except: ['captcha']);
        $middleware->alias(['role' => RequireRole::class]);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, PreventPrivatePageCaching::class);
        $middleware->appendToGroup('web', [
            AuthenticateSession::class,
            EnforceSessionLifetime::class,
            RequirePasswordChange::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, \Throwable $exception, Request $request): Response {
            if ($response->getStatusCode() === 403 && $request->hasSession()) {
                $request->session()->forget('url.intended');
            }

            return $response;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (\Throwable $exception, Request $request) {
            if (preg_match('/\Aadmin(?:\/|\z)/', $request->path()) === 1 || $request->expectsJson()) {
                return null;
            }

            if ($exception instanceof AuthenticationException
                || $exception instanceof ValidationException
                || $exception instanceof HttpResponseException) {
                return null;
            }

            $status = match (true) {
                $exception instanceof TokenMismatchException => 419,
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                default => 500,
            };

            if (! in_array($status, [403, 404, 419, 429, 500, 503], true)) {
                return null;
            }

            $content = [
                403 => ['Akses ditolak', 'Anda tidak memiliki izin untuk membuka halaman ini.', false],
                404 => ['Halaman tidak ditemukan', 'Halaman yang Anda cari belum tersedia atau alamatnya sudah berubah.', false],
                419 => ['Sesi Anda sudah berakhir', 'Silakan masuk kembali untuk melanjutkan.', true],
                429 => ['Mohon tunggu sebentar', 'Ada terlalu banyak permintaan dalam waktu singkat. Silakan coba lagi nanti.', false],
                500 => ['Terjadi kendala', 'Maaf, halaman ini belum dapat ditampilkan. Silakan coba lagi nanti.', false],
                503 => ['Layanan sedang diperbarui', 'Kami sedang menyiapkan layanan agar dapat digunakan kembali. Silakan kunjungi lagi nanti.', false],
            ][$status];
            $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];

            return response()->view('errors.page', [
                'code' => $status,
                'heading' => $content[0],
                'message' => $content[1],
                'showLogin' => $content[2],
            ], $status, $headers);
        });
    })->create();
