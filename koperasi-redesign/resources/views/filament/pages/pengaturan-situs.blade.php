<x-filament-panels::page>
    <form id="site-settings-form" wire:submit="save" class="pt-4">
        {{ $this->form }}
    </form>
</x-filament-panels::page>

@script
<script>
    const updateBannerOrder = (event) => {
        const pond = event.target;
        if (!pond.closest('.banner-image-order')) return;

        requestAnimationFrame(() => {
            event.detail.pond.getFiles().forEach((file, index) => {
                const item = pond.querySelector(`#filepond--item-${file.id}`);
                if (item) item.dataset.bannerPosition = index + 1;
            });
        });
    };

    $wire.$el.addEventListener('FilePond:updatefiles', updateBannerOrder);
    $wire.$el.addEventListener('FilePond:reorderfiles', updateBannerOrder);
</script>
@endscript
