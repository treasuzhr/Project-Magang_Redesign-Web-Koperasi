<?php

namespace App;

use App\Models\Kategori;
use App\Models\Produk;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DatabaseProductSource implements ProductSource
{
    public function __construct(private PublicImageUrl $images) {}

    public function slugFor(Produk $product): string
    {
        $slug = Str::slug($product->nama);

        return $slug !== '' ? $product->id.'-'.$slug : (string) $product->id;
    }

    public function categories(): array
    {
        $decoration = collect(config('product_categories', []))->keyBy('slug');

        return Kategori::withCount(['produks' => fn ($q) => $q->where('aktif', true)])->orderBy('id')->get()->map(fn ($category): array => [
            'slug' => $category->slug, 'name' => $category->nama, 'products_count' => $category->produks_count,
            'description' => $decoration->get($category->slug)['description'] ?? '',
            'image' => $this->images->resolve($category->foto),
        ])->all();
    }

    public function categoryDescription(?string $slug): ?string
    {
        if (! is_string($slug) || $slug === '') {
            return null;
        }

        $description = collect(config('product_categories', []))->firstWhere('slug', $slug)['description'] ?? null;

        return is_string($description) && $description !== '' ? $description : null;
    }

    public function product(Produk $product): array
    {
        $slug = $this->slugFor($product);

        return ['id' => $product->id, 'slug' => $slug, 'url' => route('products.show', $slug),
            'name' => $product->nama, 'display_name' => ProductDisplayName::format($product->nama),
            'price' => $product->harga, 'category' => $product->kategori?->slug, 'category_label' => $product->kategori?->nama,
            'image' => $this->images->resolve($product->foto), 'description' => $product->deskripsi];
    }

    public function findActiveByRouteParam(string $param): ?Produk
    {
        if (! preg_match('/\A([1-9][0-9]*)(?:-[a-z0-9-]+)?\z/', $param, $matches)) {
            return null;
        }

        return Produk::with('kategori')
            ->where('aktif', true)
            ->find((int) $matches[1]);
    }

    public function related(Produk $product, int $limit = 4): Collection
    {
        if ($product->kategori_id === null) {
            return collect();
        }

        return Produk::with('kategori')
            ->where('aktif', true)
            ->where('kategori_id', $product->kategori_id)
            ->whereKeyNot($product->id)
            ->orderBy('nama')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(fn (Produk $item): array => $this->product($item));
    }

    public function paginate(array $filters, bool $invalid, int $page, int $perPage): LengthAwarePaginator
    {
        $query = Produk::with('kategori')->where('aktif', true);
        if ($invalid) {
            $query->whereRaw('1 = 0');
        }
        if ($filters['q'] !== '') {
            $query->where('nama', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['q']).'%');
        }
        if ($filters['kategori'] !== '') {
            $query->whereHas('kategori', fn ($q) => $q->where('slug', $filters['kategori']));
        }
        if ($filters['min'] !== '') {
            $query->where('harga', '>=', (int) $filters['min']);
        }
        if ($filters['max'] !== '') {
            $query->where('harga', '<=', (int) $filters['max']);
        }
        $sort = $filters['urut'];

        return $query->orderBy(str_starts_with($sort, 'price') ? 'harga' : 'nama', str_ends_with($sort, 'desc') ? 'desc' : 'asc')
            ->orderBy('id')->paginate($perPage, ['*'], 'page', $page)->through(fn (Produk $product): array => $this->product($product));
    }

    public function all(): Collection
    {
        return Produk::with('kategori')->where('aktif', true)->orderBy('nama')->get()->map(fn (Produk $product): array => $this->product($product));
    }

    public function isExample(): bool
    {
        return false;
    }
}
