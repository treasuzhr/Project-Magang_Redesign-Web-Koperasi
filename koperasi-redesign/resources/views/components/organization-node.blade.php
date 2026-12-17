@php
    $imageService = app(\App\PublicImageUrl::class);
    $hasPhoto = $imageService->exists($person->foto);
    $initials = collect(explode(' ', explode(',', $person->nama)[0]))->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('');
    $filter = $person->jabatan === 'Pengawas' ? 'pengawas' : $group;
    $photoUrl = $imageService->resolve($person->foto);
@endphp
<li class="about-member home-reveal" data-person-id="{{ $person->id }}" data-person-filter="{{ $filter }}" data-parent-id="{{ $parent?->id ?? '' }}" style="--reveal-delay: {{ ($loop->index % 4) * 100 }}ms">
    <article class="org-person" id="org-person-{{ $person->id }}" tabindex="-1">
        <figure class="org-person__portrait">
            <button class="org-person__open" type="button" data-person-open aria-label="Lihat detail {{ $person->nama }}, {{ $person->jabatan }}" aria-haspopup="dialog" aria-controls="about-person-dialog">
                @if ($hasPhoto)
                    <img src="{{ $photoUrl }}" alt="{{ $person->nama }} — {{ $person->jabatan }}" loading="lazy">
                @else
                    <span class="org-person__initials" aria-hidden="true">{{ $initials }}</span>
                @endif
                <span class="org-person__detail-label" aria-hidden="true">Lihat profil</span>
            </button>
            @if ($parent)
                <p class="org-person__report"><span>Melapor kepada</span><strong>{{ $parent->nama }}</strong></p>
            @endif
        </figure>
        <div class="org-person__identity"><h4>{{ $person->nama }}</h4><p>{{ $person->jabatan }}</p></div>
    </article>
</li>
