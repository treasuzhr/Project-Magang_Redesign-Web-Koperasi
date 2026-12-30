<x-filament::modal id="procurement-add" heading="Tambah produk" :close-by-clicking-away="false">
    <div class="space-y-3">
        <x-filament::input.wrapper>
            <x-filament::input type="search" placeholder="Cari nama produk" aria-label="Cari nama produk" wire:model.live.debounce.250ms="productSearch" />
        </x-filament::input.wrapper>
        @error('order') <p class="mart-procurement__error" role="alert">{{ $message }}</p> @enderror
        @forelse ($options as $option)
            <div wire:key="procurement-option-{{ $option->id }}" class="mart-procurement__meta justify-between">
                <span>{{ $option->nama }} · stok {{ $option->stok }}</span>
                <x-filament::button size="sm" wire:click="addProduct({{ $option->id }})">Pilih</x-filament::button>
            </div>
        @empty
            <p class="text-sm">{{ trim($productSearch) === '' ? 'Masukkan nama produk.' : 'Produk yang bisa ditambahkan tidak ditemukan.' }}</p>
        @endforelse
    </div>
</x-filament::modal>

<x-filament::modal id="procurement-release" :heading="'Rilis order '.$order->nomor.'?'" width="3xl"
    description="Setelah dirilis, order tidak bisa diubah." wire:submit.prevent="releaseOrder" :close-by-clicking-away="false">
    <div class="space-y-3">
        <p aria-live="polite" x-text="'Stok ' + Object.values($wire.received).filter(value => Number.isInteger(Number(value)) && Number(value) > 0).length + ' produk akan bertambah'"></p>
        @error('order') <p class="mart-procurement__error" role="alert">{{ $message }}</p> @enderror
        <div class="mart-procurement__scroll">
            <table class="mart-procurement__table">
                <thead>
                    <tr><th scope="col">Produk</th><th scope="col">Jumlah diterima</th><th scope="col">Stok setelah rilis</th></tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr wire:key="procurement-release-{{ $item->id }}">
                            <td>@include('filament.pages.mart-procurement-product', ['product' => $item->produk, 'name' => $item->nama_produk])</td>
                            <td>
                                <div class="mart-procurement__quantity">
                                    <x-filament::input.wrapper :valid="! $errors->has('received.'.$item->id)">
                                        <x-filament::input type="number" min="0" step="1" required wire:model="received.{{ $item->id }}" aria-label="Jumlah diterima {{ $item->nama_produk }}"
                                            x-on:input="$el.setCustomValidity('')" x-on:invalid="$el.setCustomValidity('Isi jumlah dengan angka bulat, minimal 0.')" />
                                    </x-filament::input.wrapper>
                                </div>
                                @error('received.'.$item->id) <p class="mart-procurement__error">{{ $message }}</p> @enderror
                            </td>
                            <td aria-live="polite" x-text="(() => {
                                const raw = $wire.received[@js($item->id)];
                                const amount = Number(raw);
                                const stock = @js($item->produk?->stok);
                                return 'Stok menjadi ' + (stock !== null && raw !== '' && Number.isInteger(amount) && amount >= 0 ? stock + amount : '–');
                            })()"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <x-slot name="footerActions">
        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="releaseOrder">
            <span wire:loading.remove wire:target="releaseOrder">Rilis ke stok</span>
            <span wire:loading wire:target="releaseOrder">Memproses...</span>
        </x-filament::button>
        <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'procurement-release' })">Batal</x-filament::button>
    </x-slot>
</x-filament::modal>

<x-filament::modal id="procurement-cancel" :heading="'Batalkan order '.$order->nomor.'?'" description="Stok tidak berubah."
    wire:submit.prevent="cancelOrder" :close-by-clicking-away="false">
    @error('order') <p class="mart-procurement__error" role="alert">{{ $message }}</p> @enderror
    <x-slot name="footerActions">
        <x-filament::button type="submit" color="danger" wire:loading.attr="disabled" wire:target="cancelOrder">Batalkan draf</x-filament::button>
        <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'procurement-cancel' })">Kembali</x-filament::button>
    </x-slot>
</x-filament::modal>
