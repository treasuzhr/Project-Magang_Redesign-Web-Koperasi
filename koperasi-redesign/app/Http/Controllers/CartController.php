<?php

namespace App\Http\Controllers;

use App\Checkout;
use App\DatabaseProductSource;
use App\Models\Produk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CartController extends Controller
{
    public function index(Request $request): View
    {
        $pendingAddition = $request->user()?->role === 'anggota'
            ? $request->session()->pull('cart.pending_addition')
            : null;

        return view('cart.index', ['checkout' => false, 'pendingAddition' => $pendingAddition]);
    }

    public function addForGuest(Request $request): RedirectResponse
    {
        abort_if($request->user(), 403);
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.Checkout::MAX_QUANTITY],
        ], [
            'product_id.required' => 'Produk tidak valid.',
            'product_id.integer' => 'Produk tidak valid.',
            'product_id.min' => 'Produk tidak valid.',
            'quantity.required' => 'Jumlah produk wajib diisi.',
            'quantity.integer' => 'Jumlah produk harus bilangan bulat.',
            'quantity.min' => 'Jumlah produk minimal 1.',
            'quantity.max' => 'Jumlah produk maksimal 99.',
        ]);
        $product = Produk::query()->where('aktif', true)->findOrFail($data['product_id']);
        if ($data['quantity'] > $product->stok) {
            throw ValidationException::withMessages([
                'quantity' => $product->stok > 0 ? 'Jumlah melebihi stok tersedia.' : 'Stok produk habis.',
            ]);
        }
        $request->session()->put('cart.pending_addition', [
            'id' => (int) $data['product_id'],
            'qty' => (int) $data['quantity'],
        ]);
        $request->session()->put([
            'url.intended' => route('cart.index'),
            'checkout.return_to_cart' => true,
        ]);

        return redirect()->route('login')
            ->with('status', 'Silakan masuk untuk menambahkan pesanan ke keranjang.');
    }

    public function products(Request $request, DatabaseProductSource $source): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:'.Checkout::MAX_ITEMS], 'ids.*' => ['required', 'integer', 'min:1', 'distinct']]);
        $products = Produk::with('kategori')->where('aktif', true)->whereIn('id', $data['ids'])->orderBy('id')->get()->map(fn (Produk $product): array => $source->product($product));

        return response()->json(['products' => $products, 'html' => view('cart.items', compact('products'))->render()]);
    }

    public function showCheckout(Request $request): View|RedirectResponse
    {
        if (! $request->user()) {
            $request->session()->forget('checkout.return_to_cart');

            return redirect()->guest(route('login'))
                ->with('status', 'Silakan masuk untuk melanjutkan pemesanan.');
        }
        abort_unless($request->user()->role === 'anggota' && $request->user()->anggota()->where('status', 'aktif')->exists(), 403);
        $token = Str::random(40);
        $request->session()->put('checkout.token', $token);

        return view('cart.index', [
            'checkout' => true,
            'checkoutToken' => $token,
            'paymentNotice' => Checkout::PAYMENT_NOTICE,
            'pendingAddition' => $request->session()->pull('cart.pending_addition'),
        ]);
    }

    public function store(Request $request, Checkout $checkout): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.Checkout::MAX_ITEMS],
            'items.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:'.Checkout::MAX_QUANTITY],
            'catatan' => ['nullable', 'string', 'max:1000'], 'checkout_token' => ['required', 'string', 'size:40'],
        ], [
            'items.required' => 'Keranjang masih kosong.', 'items.array' => 'Data keranjang tidak valid.',
            'items.min' => 'Keranjang masih kosong.', 'items.max' => 'Keranjang maksimal 100 jenis produk.',
            'items.*.id.required' => 'Produk tidak valid.', 'items.*.id.integer' => 'Produk tidak valid.',
            'items.*.id.min' => 'Produk tidak valid.', 'items.*.id.distinct' => 'Produk yang sama tidak boleh diulang.',
            'items.*.qty.required' => 'Jumlah produk wajib diisi.', 'items.*.qty.integer' => 'Jumlah produk harus bilangan bulat.',
            'items.*.qty.min' => 'Jumlah produk minimal 1.', 'items.*.qty.max' => 'Jumlah produk maksimal 99.',
            'catatan.string' => 'Catatan harus berupa teks.', 'catatan.max' => 'Catatan maksimal 1000 karakter.',
            'checkout_token.required' => 'Buka kembali halaman checkout.', 'checkout_token.size' => 'Buka kembali halaman checkout.',
        ]);
        $completed = $request->session()->get('checkout.completed', []);
        $token = $data['checkout_token'];
        if (isset($completed[$token])) {
            $order = $request->user()->anggota->pesanans()->findOrFail($completed[$token]);
        } else {
            abort_unless(hash_equals((string) $request->session()->get('checkout.token', ''), $token), 419);
            $order = $checkout->place($request->user()->anggota, $data['items'], $data['catatan'] ?? null);
            $completed[$token] = $order->id;
            $request->session()->put('checkout.completed', array_slice($completed, -20, null, true));
        }

        return redirect()->route('anggota.pesanan.detail', ['id' => $order->id])
            ->with('status', 'Pesanan berhasil dibuat. Silakan ambil di Def.MART setelah status Siap diambil.')
            ->with('checkout.clear_cart', true);
    }
}
