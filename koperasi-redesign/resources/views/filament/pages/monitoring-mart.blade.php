<x-filament-panels::page>
    <x-filament::section :heading="$dateLabel">
        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <dt>Pesanan masuk</dt>
                <dd class="text-xl font-semibold">{{ $ordersToday }}</dd>
            </div>
            <div>
                <dt>Pesanan selesai</dt>
                <dd class="text-xl font-semibold">{{ $salesToday }}</dd>
            </div>
            <div>
                <dt>Nilai pesanan selesai</dt>
                <dd class="text-xl font-semibold">Rp {{ number_format($totalToday, 0, ',', '.') }}</dd>
            </div>
        </dl>
    </x-filament::section>

    <x-filament::section heading="Stok tersedia">
        <ul class="divide-y divide-gray-200">
            @forelse ($products as $product)
                <li wire:key="mart-stock-{{ $product->id }}" class="flex items-center justify-between gap-4 py-3">
                    <span>{{ $product->nama }}</span>
                    <x-filament::badge :color="$product->stok > 0 ? 'success' : 'warning'">
                        {{ $product->stok > 0 ? $product->stok : 'Stok habis' }}
                    </x-filament::badge>
                </li>
            @empty
                <li class="py-3">Belum ada produk aktif.</li>
            @endforelse
        </ul>
        @if ($products->hasPages())
            <div class="mt-4">{{ $products->links() }}</div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
