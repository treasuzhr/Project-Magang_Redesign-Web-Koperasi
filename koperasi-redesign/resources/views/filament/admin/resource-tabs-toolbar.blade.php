<div class="primkop-resource-tabs">
    <div
        role="tablist"
        aria-label="Filter daftar"
        class="primkop-tabs"
        x-data="{
            selectRelative(direction) {
                const tabs = [...this.$el.querySelectorAll('[role=&quot;tab&quot;]')];
                const current = tabs.findIndex((tab) => tab.getAttribute('aria-selected') === 'true');
                const next = (current + direction + tabs.length) % tabs.length;
                tabs[next]?.focus();
                tabs[next]?.click();
            },
            selectBoundary(last) {
                const tabs = [...this.$el.querySelectorAll('[role=&quot;tab&quot;]')];
                const next = last ? tabs[tabs.length - 1] : tabs[0];
                next?.focus();
                next?.click();
            }
        }"
        x-on:keydown.right.prevent="selectRelative(1)"
        x-on:keydown.left.prevent="selectRelative(-1)"
        x-on:keydown.home.prevent="selectBoundary(false)"
        x-on:keydown.end.prevent="selectBoundary(true)"
    >
        @foreach ($this->getCachedTabs() as $tabKey => $tab)
            @php
                $tabLabel = $tab->getLabel() ?? $this->generateTabLabel($tabKey);
                $tabLabel = match ($tabLabel) {
                    'Perlu diproses' => 'Diajukan',
                    'Siap dicairkan' => 'Siap cair',
                    default => $tabLabel,
                };
                $tabBadge = $tab->getBadge();
                $isActive = (string) $this->activeTab === (string) $tabKey;
            @endphp
            <button
                type="button"
                role="tab"
                aria-selected="{{ $isActive ? 'true' : 'false' }}"
                tabindex="{{ $isActive ? '0' : '-1' }}"
                class="primkop-tab {{ $isActive ? 'is-active' : '' }}"
                wire:click="$set('activeTab', @js($tabKey))"
            >
                @if ($isActive && $tab->getIcon())
                    <x-filament::icon :icon="$tab->getIcon()" />
                @endif
                <span>{{ $tabLabel }}</span>
                @if (filled($tabBadge))
                    <span class="primkop-tab-count">{{ $tabBadge }}</span>
                @endif
            </button>
        @endforeach
    </div>
</div>
