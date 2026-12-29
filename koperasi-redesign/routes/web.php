<?php

use App\DatabaseNewsSource;
use App\DatabaseProductSource;
use App\Http\Controllers\AdminLoanDocumentController;
use App\Http\Controllers\AdminMemberTemplateController;
use App\Http\Controllers\AdminProductTemplateController;
use App\Http\Controllers\AdminQueueSessionController;
use App\Http\Controllers\AdminSavingsTemplateController;
use App\Http\Controllers\AdminShuTemplateController;
use App\Http\Controllers\AdminXlsxExportController;
use App\Http\Controllers\AnggotaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\LoginCaptchaController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ProductController;
use App\Http\Middleware\PreventPrivatePageCaching;
use App\Http\Middleware\RequirePasswordChange;
use App\Models\Pengurus;
use App\PublicImageUrl;
use App\SiteContent;
use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

$newsArticles = static fn (): Collection => app(DatabaseNewsSource::class)->articles();

Route::get('/', function (DatabaseProductSource $source, SiteContent $content, PublicImageUrl $imageUrl) use ($newsArticles) {
    $categories = $source->categories();
    $news = $newsArticles()->all();
    $siteContent = $content->current();
    $heroImages = collect($siteContent['hero_images'])
        ->filter(fn (mixed $path): bool => is_string($path) && $imageUrl->exists($path))
        ->map(fn (string $path): string => $imageUrl->resolve($path))
        ->values();
    if ($heroImages->isEmpty()) {
        $heroImages->push($imageUrl->resolve(config('site_content.defaults.hero_image')));
    }

    return view('welcome', [
        'categories' => $categories,
        'news' => $news,
        'siteContent' => $siteContent,
        'memberCount' => $content->memberCountLabel(),
        'aboutImageUrl' => app(PublicImageUrl::class)->resolve($siteContent['about_image']),
        'heroImages' => $heroImages,
    ]);
})->middleware(PreventPrivatePageCaching::class)->name('home');

Route::get('/berita', function () use ($newsArticles) {
    $filters = request()->validate(['page' => ['nullable', 'integer', 'min:1']]);
    $allArticles = $newsArticles();
    $remaining = $allArticles->slice(1)->values();
    $page = (int) ($filters['page'] ?? 1);
    $articles = new LengthAwarePaginator($remaining->forPage($page, 8)->values(), $remaining->count(), 8, $page, ['path' => route('news.index')]);
    abort_if($page > $articles->lastPage(), 404);

    return view('news.index', [
        'featured' => $allArticles->first(),
        'articles' => $articles,
    ]);
})->middleware(PreventPrivatePageCaching::class)->name('news.index');

Route::get('/berita/{slug}', function (string $slug) use ($newsArticles) {
    $articles = $newsArticles();
    $article = $articles->firstWhere('slug', $slug);

    if ($article === null) {
        return response()->view('news.not-found', [], 404);
    }

    $related = $articles->where('slug', '!=', $slug)->take(2)->values();

    return view('news.show', compact('article', 'related'));
})->middleware(PreventPrivatePageCaching::class)->name('news.show');

Route::get('/tentang-kami', function (SiteContent $content) {
    $people = Pengurus::query()->where('aktif', true)->with('atasan')->orderBy('urutan')->orderBy('id')->get();
    $siteContent = $content->current();

    return view('about.index', [
        'people' => $people,
        'siteContent' => $siteContent,
        'aboutImageUrl' => app(PublicImageUrl::class)->resolve($siteContent['about_image']),
    ]);
})->middleware(PreventPrivatePageCaching::class)->name('about');

Route::redirect('/tentang', '/tentang-kami');

Route::get('/kontak', fn (SiteContent $content) => view('contact.index', ['siteContent' => $content->current()]))
    ->middleware(PreventPrivatePageCaching::class)->name('contact');

Route::get('/produk', [ProductController::class, 'index'])->middleware(PreventPrivatePageCaching::class)->name('products.index');
Route::get('/produk/{product}', [ProductController::class, 'show'])->middleware(PreventPrivatePageCaching::class)->name('products.show');

Route::get('/login', [AuthController::class, 'create'])->middleware(PreventPrivatePageCaching::class)->name('login');
Route::post('/login', [AuthController::class, 'store'])->name('login.submit');
Route::get('/login/captcha', LoginCaptchaController::class)
    ->middleware('throttle:60,1')->name('login.captcha');
Route::post('/logout', [AuthController::class, 'destroy'])->middleware(PreventPrivatePageCaching::class)->name('logout');

Route::middleware([PreventPrivatePageCaching::class, 'auth'])->group(function () {
    Route::get('/ganti-password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::post('/ganti-password', [PasswordController::class, 'update'])->name('password.update');
});

Route::middleware([PreventPrivatePageCaching::class, 'auth', 'role:anggota'])->group(function () {
    Route::post('/anggota/broadcasting/auth', [BroadcastController::class, 'authenticate'])->name('anggota.realtime.auth');
    Route::get('/anggota/realtime/sesi', AdminQueueSessionController::class)->name('anggota.realtime.session');

    Route::get('/anggota', [AnggotaController::class, 'dashboard'])->name('anggota.dashboard');
    Route::get('/anggota/ubah-password', [PasswordController::class, 'edit'])->name('anggota.password.edit');
    Route::post('/anggota/ubah-password', [PasswordController::class, 'update'])->name('anggota.password.update');
    Route::get('/anggota/ubah-avatar', [AnggotaController::class, 'avatarEdit'])->name('anggota.avatar.edit');
    Route::post('/anggota/ubah-avatar', [AnggotaController::class, 'uploadAvatar'])->name('anggota.avatar.upload');
    Route::delete('/anggota/ubah-avatar', [AnggotaController::class, 'deleteAvatar'])->name('anggota.avatar.delete');

    Route::get('/anggota/simpanan', [AnggotaController::class, 'savingsRedirect'])->name('anggota.simpanan.index');
    Route::post('/anggota/simpanan/tarik', [AnggotaController::class, 'submitSavingsWithdrawal'])
        ->middleware('throttle:savings-withdrawal')->block(10, 10)->name('anggota.simpanan.withdrawal.store');
    Route::get('/anggota/simpanan/{jenis}/{tahun}', [AnggotaController::class, 'savingsDetail'])
        ->whereNumber('tahun')
        ->name('anggota.simpanan.detail');
    Route::get('/anggota/simpanan/{jenis}', [AnggotaController::class, 'savingsIndex'])
        ->name('anggota.simpanan.tab');

    Route::get('/anggota/shu', [AnggotaController::class, 'shuIndex'])->name('anggota.shu.index');
    Route::get('/anggota/shu/{tahun}', [AnggotaController::class, 'shuDetail'])
        ->whereNumber('tahun')
        ->name('anggota.shu.detail');

    Route::get('/anggota/pinjaman', [AnggotaController::class, 'loanIndex'])->name('anggota.pinjaman.index');
    Route::get('/anggota/pinjaman/ajukan', [AnggotaController::class, 'loanApplication'])->name('anggota.pinjaman.ajukan');
    Route::get('/anggota/pinjaman/template-akad', [AnggotaController::class, 'loanAkadTemplate'])->name('anggota.pinjaman.akad-template');
    Route::get('/anggota/pinjaman/simulasi', [AnggotaController::class, 'simulateLoan'])->middleware('throttle:60,1')->name('anggota.pinjaman.simulasi');
    Route::post('/anggota/pinjaman/ajukan', [AnggotaController::class, 'submitLoanApplication'])->middleware('throttle:loan-application')->name('anggota.pinjaman.submit');
    Route::get('/anggota/pinjaman/riwayat', [AnggotaController::class, 'loanHistory'])->name('anggota.pinjaman.riwayat');
    Route::get('/anggota/pinjaman/{id}/akad', [AnggotaController::class, 'loanAkad'])->whereNumber('id')->name('anggota.pinjaman.akad');
    Route::get('/anggota/pinjaman/{id}', [AnggotaController::class, 'loanDetail'])->whereNumber('id')->name('anggota.pinjaman.detail');

    Route::get('/anggota/pesanan', [AnggotaController::class, 'orderIndex'])->name('anggota.pesanan.index');
    Route::get('/anggota/pesanan/{id}', [AnggotaController::class, 'orderDetail'])
        ->whereNumber('id')
        ->name('anggota.pesanan.detail');
    Route::post('/anggota/pesanan/{id}/batal', [AnggotaController::class, 'cancelOrder'])
        ->whereNumber('id')
        ->name('anggota.pesanan.cancel');

    Route::get('/anggota/dokumen', [AnggotaController::class, 'documentIndex'])->name('anggota.dokumen.index');
    Route::get('/anggota/dokumen/{id}/lihat', [AnggotaController::class, 'viewDocument'])
        ->whereNumber('id')
        ->name('anggota.dokumen.view');
    Route::get('/anggota/dokumen/{id}/unduh', [AnggotaController::class, 'downloadDocument'])
        ->whereNumber('id')
        ->name('anggota.dokumen.download');

    Route::get('/anggota/segera-hadir', function () {
        return view('anggota.segera-hadir');
    })->name('anggota.soon');

});

Route::middleware([PreventPrivatePageCaching::class, 'auth', 'role:anggota'])->group(function () {
    Route::get('/keranjang', [CartController::class, 'index'])->name('cart.index');
    Route::get('/keranjang/produk', [CartController::class, 'products'])->middleware('throttle:120,1')->name('cart.products');
});
Route::post('/keranjang/tambah', [CartController::class, 'addForGuest'])->middleware('throttle:30,1')->name('cart.add-for-guest');
Route::get('/checkout', [CartController::class, 'showCheckout'])->middleware(PreventPrivatePageCaching::class)->name('checkout.show');
Route::post('/checkout', [CartController::class, 'store'])
    ->middleware([PreventPrivatePageCaching::class, 'auth', 'role:anggota', 'throttle:checkout'])->block(10, 10)->name('checkout.store');

Route::get('/admin/pinjaman/{pinjaman}/akad', AdminLoanDocumentController::class)
    ->middleware([PreventPrivatePageCaching::class, 'auth', RequirePasswordChange::class])
    ->whereNumber('pinjaman')->name('admin.pinjaman.akad');

Route::get('/admin/simpanan-template.csv', AdminSavingsTemplateController::class)
    ->middleware([PreventPrivatePageCaching::class, 'auth', RequirePasswordChange::class])
    ->name('admin.simpanan.template');

Route::middleware([PreventPrivatePageCaching::class, 'auth', 'role:admin,admin_market', RequirePasswordChange::class])->group(function () {
    Route::get('/admin/produk-template.csv', AdminProductTemplateController::class)->name('admin.produk.template');
    Route::get('/admin/export/pesanan.xlsx', [AdminXlsxExportController::class, 'orders'])->name('admin.export.pesanan');
});

Route::middleware([PreventPrivatePageCaching::class, 'auth', 'role:admin', RequirePasswordChange::class])->group(function () {
    Route::get('/admin/shu-template.csv', AdminShuTemplateController::class)->name('admin.shu.template');
    Route::get('/admin/anggota-template.xlsx', AdminMemberTemplateController::class)->name('admin.anggota.template');
    Route::get('/admin/export/anggota.xlsx', [AdminXlsxExportController::class, 'members'])->name('admin.export.anggota');
    Route::get('/admin/export/simpanan.xlsx', [AdminXlsxExportController::class, 'savings'])->name('admin.export.simpanan');
    Route::get('/admin/export/shu.xlsx', [AdminXlsxExportController::class, 'shu'])->name('admin.export.shu');
    Route::get('/admin/export/pinjaman.xlsx', [AdminXlsxExportController::class, 'loans'])->name('admin.export.pinjaman');
});

Route::middleware([PreventPrivatePageCaching::class, 'auth', 'role:admin,juru_bayar,kepala_unit,ketua_primkop', RequirePasswordChange::class])->group(function () {
    Route::post('/broadcasting/auth', [BroadcastController::class, 'authenticate'])->name('admin.queue.broadcast-auth');
    Route::get('/admin/antrean/sesi', AdminQueueSessionController::class)->name('admin.queue.session');
});
