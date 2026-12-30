<x-filament-panels::page>
    <x-filament::section :heading="$dateLabel">
        <div class="mb-4">
            <label for="mart-report-date" class="mb-1 block text-sm font-medium">Tanggal rekap</label>
            <x-filament::input.wrapper :valid="$dateError === ''" class="max-w-xs">
                <x-filament::input
                    id="mart-report-date"
                    type="date"
                    value="{{ $reportDate ?: $today }}"
                    max="{{ $today }}"
                    wire:change="$set('reportDate', $event.target.value)"
                    aria-describedby="{{ $dateError === '' ? null : 'mart-date-error' }}"
                />
            </x-filament::input.wrapper>
            @if ($dateError !== '')
                <p id="mart-date-error" role="alert" class="mt-1 text-sm text-danger-600">{{ $dateError }}</p>
            @endif
        </div>
        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <dt>Pesanan masuk</dt>
                <dd class="text-xl font-semibold">{{ $ordersReceived }}</dd>
            </div>
            <div>
                <dt>Pesanan selesai</dt>
                <dd class="text-xl font-semibold">{{ $ordersCompleted }}</dd>
            </div>
            <div>
                <dt>Nilai pesanan selesai</dt>
                <dd class="text-xl font-semibold">Rp {{ number_format($completedOrderValue, 0, ',', '.') }}</dd>
            </div>
        </dl>
    </x-filament::section>

    @if (auth()->user()?->isMarketAdmin())
        @livewire(\App\Filament\Support\MartStockRecap::class)
    @endif

    <x-filament::section heading="Stok tersedia saat ini">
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
