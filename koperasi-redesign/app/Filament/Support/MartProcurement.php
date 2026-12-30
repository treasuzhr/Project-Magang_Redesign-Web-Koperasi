<?php

namespace App\Filament\Support;

use App\Models\ItemPesananPengadaan;
use App\Models\PesananPengadaan;
use App\Models\Produk;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class MartProcurement
{
    public const PROCESSED = 'Order ini sudah diproses.';

    public function create(User $admin, array $quantities): PesananPengadaan
    {
        $this->authorize($admin);
        $quantities = $this->validateQuantities($quantities, 'quantities', 1);
        if ($quantities === []) {
            throw ValidationException::withMessages(['order' => 'Pilih minimal satu produk untuk membuat draf.']);
        }

        return $this->withNumberRetry(function () use ($admin, $quantities): PesananPengadaan {
            $this->lockAdmin($admin);
            $products = $this->lockProducts(array_keys($quantities));
            $this->ensureProductsNotReserved($products);

            return $this->createDraft($admin, $products, $quantities);
        });
    }

    /** @return array{order: ?PesananPengadaan, count: int, skipped: int} */
    public function createFromSuggestions(User $admin, array $ids, bool $includeInactive): array
    {
        $this->authorize($admin);

        return $this->withNumberRetry(function () use ($admin, $ids, $includeInactive): array {
            $this->lockAdmin($admin);
            $products = $this->lockSuggestedProducts($ids, $includeInactive);
            $reserved = $this->reservations($products->modelKeys())->lockForUpdate()->pluck('produk_id');
            $eligible = $products->except($reserved->all());
            $quantities = $eligible->mapWithKeys(fn (Produk $product): array => [$product->id => $product->suggestedRestockQuantity()])->all();

            return [
                'order' => $eligible->isEmpty() ? null : $this->createDraft($admin, $eligible, $quantities),
                'count' => $eligible->count(),
                'skipped' => $reserved->unique()->count(),
            ];
        });
    }

    /** @return array{order: ?PesananPengadaan, added: bool} */
    public function addSuggestedProduct(User $admin, int $productId, bool $includeInactive): array
    {
        $this->authorize($admin);

        return $this->withNumberRetry(function () use ($admin, $productId, $includeInactive): array {
            $this->lockAdmin($admin);
            $draft = PesananPengadaan::query()->where('dibuat_oleh', $admin->id)
                ->where('status', PesananPengadaan::DRAFT)->latest('created_at')->orderByDesc('id')->lockForUpdate()->first();
            $products = $this->lockSuggestedProducts([$productId], $includeInactive);
            $product = $products->get($productId);
            if ($product === null) {
                return ['order' => null, 'added' => false];
            }

            $reserved = $this->reservations([$productId])->lockForUpdate()->first();
            if ($reserved !== null) {
                return ['order' => $reserved->pesanan, 'added' => false];
            }

            $quantity = $product->suggestedRestockQuantity();
            if ($draft === null) {
                $draft = $this->createDraft($admin, $products, [$productId => $quantity]);
            } else {
                $this->save($draft->items()->make(), [
                    'produk_id' => $product->id,
                    'nama_produk' => $product->nama,
                    'jumlah_dipesan' => $quantity,
                ]);
            }

            return ['order' => $draft, 'added' => true];
        });
    }

    public function update(User $admin, int $id, array $quantities): void
    {
        $this->authorize($admin);
        DB::transaction(function () use ($id, $quantities): void {
            $order = $this->lockDraft($id);
            $quantities = $this->validateQuantities($quantities, 'quantities', 1);
            $products = $this->lockProducts(array_keys($quantities));
            $this->ensureProductsNotReserved($products, $id);
            $this->syncItems($order, $products, $quantities);
        }, attempts: 3);
    }

    public function cancel(User $admin, int $id): void
    {
        $this->authorize($admin);
        DB::transaction(function () use ($id): void {
            $this->save($this->lockDraft($id), ['status' => PesananPengadaan::CANCELLED, 'dibatalkan_pada' => now()]);
        }, attempts: 3);
    }

    public function release(User $admin, int $id, array $received, ?array $expectedOrdered = null): void
    {
        $this->authorize($admin);
        DB::transaction(function () use ($admin, $id, $received, $expectedOrdered): void {
            $order = $this->lockDraft($id);
            $items = $order->items()->orderBy('id')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'Tambahkan minimal satu produk sebelum merilis order.']);
            }
            if ($items->contains('produk_id', null)) {
                throw ValidationException::withMessages(['order' => 'Hapus produk yang sudah tidak ada, lalu simpan draf sebelum merilis.']);
            }

            $ordered = $items->pluck('jumlah_dipesan', 'id')->all();
            if (array_diff_key($received, $ordered) || array_diff_key($ordered, $received) || ($expectedOrdered !== null && $ordered !== $expectedOrdered)) {
                throw ValidationException::withMessages(['order' => 'Isi order sudah berubah. Buka kembali konfirmasi rilis.']);
            }
            $received = $this->validateQuantities($received, 'received', 0);
            if (max($received) === 0) {
                throw ValidationException::withMessages(['order' => 'Minimal satu produk harus diterima.']);
            }

            $products = $this->lockProducts($items->pluck('produk_id')->all());
            foreach ($items as $item) {
                $product = $products[$item->produk_id];
                $quantity = $received[$item->id];
                $before = $product->stok;
                if ($quantity > 0) {
                    Produk::query()->whereKey($product->id)->increment('stok', $quantity);
                }

                $this->save($item, ['jumlah_diterima' => $quantity, 'stok_sebelum' => $before, 'stok_sesudah' => $before + $quantity]);
            }

            $this->save($order, ['status' => PesananPengadaan::RELEASED, 'dirilis_oleh' => $admin->id, 'dirilis_pada' => now()]);
        }, attempts: 3);
    }

    private function authorize(User $admin): void
    {
        abort_unless($admin->isMarketAdmin(), 403);
    }

    private function lockDraft(int $id): PesananPengadaan
    {
        $order = PesananPengadaan::query()->lockForUpdate()->findOrFail($id);
        if (! $order->isDraft()) {
            throw ValidationException::withMessages(['order' => self::PROCESSED]);
        }

        return $order;
    }

    private function lockProducts(array $ids): Collection
    {
        $products = Produk::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($products->count() !== count($ids)) {
            throw ValidationException::withMessages(['order' => 'Ada produk yang sudah tidak tersedia. Periksa kembali isi order.']);
        }

        return $products;
    }

    private function ensureProductsNotReserved(Collection $products, ?int $currentOrder = null): void
    {
        $reserved = $this->reservations($products->modelKeys())
            ->when($currentOrder !== null, fn ($query) => $query->where('pesanan_pengadaan_id', '!=', $currentOrder))
            ->lockForUpdate()->first();

        if ($reserved !== null) {
            throw ValidationException::withMessages(['order' => "{$products[$reserved->produk_id]->nama} sudah di {$reserved->pesanan->nomor}. Pilih produk lain."]);
        }
    }

    private function reservations(array $ids): Builder
    {
        return ItemPesananPengadaan::query()->whereIn('produk_id', $ids)
            ->whereRelation('pesanan', 'status', PesananPengadaan::DRAFT);
    }

    private function lockAdmin(User $admin): void
    {
        $this->authorize(User::query()->lockForUpdate()->findOrFail($admin->id));
    }

    private function lockSuggestedProducts(array $ids, bool $includeInactive): Collection
    {
        return Produk::query()->whereKey($ids)->where('stok', '<=', config('toko.low_stock_threshold'))
            ->when(! $includeInactive, fn (Builder $query): Builder => $query->where('aktif', true))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    private function createDraft(User $admin, Collection $products, array $quantities): PesananPengadaan
    {
        $order = new PesananPengadaan;
        $this->save($order, ['nomor' => $this->nextNumber(), 'dibuat_oleh' => $admin->id]);
        $this->syncItems($order, $products, $quantities);

        return $order;
    }

    private function withNumberRetry(Closure $operation): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction($operation, attempts: 3);
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= 3 || ! str_contains($exception->getMessage(), 'nomor')) {
                    throw $exception;
                }
            }
        }
    }

    private function nextNumber(): string
    {
        $prefix = 'PGD-'.now(config('filament.admin_timezone'))->year.'-';
        $last = PesananPengadaan::query()->where('nomor', 'like', $prefix.'%')
            ->orderByDesc('nomor')->lockForUpdate()->value('nomor');
        $sequence = (int) substr((string) $last, -4) + 1;
        if ($sequence > 9999) {
            throw ValidationException::withMessages(['order' => 'Nomor order restok untuk tahun ini sudah habis.']);
        }

        return sprintf('%s%04d', $prefix, $sequence);
    }

    private function validateQuantities(array $quantities, string $field, int $minimum): array
    {
        $message = "Isi jumlah dengan angka bulat, minimal {$minimum}.";
        Validator::make([$field => $quantities], ["{$field}.*" => ['required', 'integer', "min:{$minimum}"]], [
            "{$field}.*.required" => $message,
            "{$field}.*.integer" => $message,
            "{$field}.*.min" => $message,
        ])->validate();

        return array_map('intval', $quantities);
    }

    private function syncItems(PesananPengadaan $order, Collection $products, array $quantities): void
    {
        $order->items()->where(fn ($query) => $query->whereNull('produk_id')->orWhereNotIn('produk_id', $products->modelKeys()))->delete();
        $existing = $order->items()->get()->keyBy('produk_id');
        foreach ($products as $product) {
            $item = $existing[$product->id] ?? $order->items()->make();
            $this->save($item, [
                'produk_id' => $product->id,
                'nama_produk' => $item->exists ? $item->nama_produk : $product->nama,
                'jumlah_dipesan' => $quantities[$product->id],
            ]);
        }
    }

    private function save(Model $model, array $attributes): void
    {
        if (! $model->forceFill($attributes)->save()) {
            throw new RuntimeException('Order restok gagal disimpan.');
        }
    }
}
