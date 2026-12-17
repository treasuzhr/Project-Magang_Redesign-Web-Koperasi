@extends('layouts.public')

@section('title', 'Tentang Kami | Primkop Pullahta Hankam')
@section('description', 'Profil dan Struktur Pengurus Koperasi Primkop Pullahta Hankam.')

@section('content')
    @php
        $peopleById = $people->keyBy('id');
        $activePeriods = $people->pluck('periode')->unique()->sort()->values();
        $groups = [
            'pembina' => ['title' => 'Pembina'],
            'pengurus' => ['title' => 'Pengurus dan Pengawas'],
            'unit' => ['title' => 'Kepala Unit'],
        ];
        $aboutHours = $siteContent['service_hours'] === '07.30–15.00 WIB'
            ? '07:30 - 15:00'
            : $siteContent['service_hours'];
    @endphp

    <main class="about-page about-editorial" data-about-page>
        <div class="page-width">
            <section class="about-overview" aria-label="Profil koperasi">
                <header class="about-intro">
                    <p class="section-eyebrow home-reveal">Tentang Kami</p>
                    <h1 data-about-heading>Primkop Pullahta <span class="about-title-accent">Hankam</span></h1>
                    <div class="home-reveal">
                        <p>{!! nl2br(e($siteContent['about_history'])) !!}</p>
                    </div>
                </header>
                <figure class="about-portrait" data-about-visual>
                    <div class="about-portrait__crop" data-about-photo-reveal>
                        <img src="{{ $aboutImageUrl }}" alt="Toko Def.MART, unit usaha Primkop Pullahta Hankam" fetchpriority="high">
                    </div>
                </figure>
                <dl class="about-facts home-reveal" aria-label="Informasi koperasi">
                    <div class="about-fact"><dt>Didirikan</dt><dd><span class="about-fact__value">23 Jan 1989</span></dd></div>
                    <div class="about-fact"><dt>Jam Kerja</dt><dd><span class="about-fact__value">{{ $aboutHours }}</span></dd></div>
                    <div class="about-fact"><dt>Telepon</dt><dd><a class="about-fact__value" href="tel:{{ $siteContent['phone'] }}">{{ $siteContent['phone'] }}</a><small class="about-fact__note">Aktif di jam kerja</small></dd></div>
                </dl>
            </section>

            @if (filled($siteContent['about_vision']) || filled($siteContent['about_mission']))
                <section class="about-overview" aria-label="Visi dan misi">
                    @if (filled($siteContent['about_vision']))
                        <div class="home-reveal"><h2>Visi</h2><p>{!! nl2br(e($siteContent['about_vision'])) !!}</p></div>
                    @endif
                    @if (filled($siteContent['about_mission']))
                        <div class="home-reveal"><h2>Misi</h2><p>{!! nl2br(e($siteContent['about_mission'])) !!}</p></div>
                    @endif
                </section>
            @endif

            <section class="organization-section" aria-labelledby="organization-title" data-organization>
                <div class="organization-heading about-section-heading"><p class="section-eyebrow">Orang di balik Primkop</p><h2 id="organization-title" data-about-heading>Struktur Pengurus Koperasi</h2><p>Susunan pengurus dan hubungan pelaporan Primkop Pullahta Hankam.</p>@if ($activePeriods->isNotEmpty())<p>Periode {{ $activePeriods->implode(', ') }}</p>@endif</div>
                <div class="about-filters" role="group" aria-label="Filter pengurus" hidden>
                    @foreach (['all' => 'Semua', 'pembina' => 'Pembina', 'pengurus' => 'Pengurus', 'pengawas' => 'Pengawas', 'unit' => 'Kepala Unit'] as $value => $label)
                        <button type="button" data-organization-filter="{{ $value }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>
                <p class="about-filter-status sr-only" data-organization-status role="status" aria-live="polite">{{ $people->count() }} pengurus ditampilkan.</p>
                @if ($people->isEmpty())
                    <p class="empty-state">Informasi pengurus belum tersedia.</p>
                @else
                    @foreach ($groups as $groupKey => $group)
                        <section class="about-people-group" data-people-group="{{ $groupKey }}" aria-labelledby="group-{{ $groupKey }}">
                            <header><div><h3 id="group-{{ $groupKey }}">{{ $group['title'] }}</h3></div><span class="about-swipe-hint" aria-hidden="true">Geser untuk melihat ↔</span></header>
                            <ul class="about-people-grid about-people-grid--{{ $groupKey }}">
                                @foreach ($people as $person)
                                    @php
                                        $personGroup = in_array($person->kelompok, ['pembina', 'pengurus', 'unit'], true)
                                            ? $person->kelompok
                                            : (str_starts_with($person->jabatan, 'Pembina') ? 'pembina' : (str_starts_with($person->jabatan, 'Ka Unit') ? 'unit' : 'pengurus'));
                                        $parent = $peopleById->get($person->atasan_id);
                                        if ($parent?->periode !== $person->periode || $parent?->is($person)) {
                                            $parent = null;
                                        }
                                    @endphp
                                    @if ($personGroup === $groupKey)
                                        @include('components.organization-node', ['person' => $person, 'group' => $personGroup, 'parent' => $parent])
                                    @endif
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                @endif
                <dialog class="about-person-dialog" id="about-person-dialog" data-person-dialog aria-labelledby="person-dialog-name">
                    <button type="button" class="about-person-dialog__close" data-dialog-close aria-label="Tutup detail pengurus">×</button>
                    <div class="about-person-dialog__photo"><img data-dialog-photo alt="" hidden><span data-dialog-initials aria-hidden="true"></span></div>
                    <div class="about-person-dialog__copy"><p class="section-eyebrow">Pengurus Primkop</p><h2 id="person-dialog-name"></h2><p data-dialog-position></p><div data-dialog-report></div></div>
                </dialog>
            </section>

            <section class="about-contact home-reveal" data-cursor-glow aria-labelledby="about-contact-title">
                <div><p class="section-eyebrow">Mari terhubung</p><h2 id="about-contact-title" data-about-heading>Ada pertanyaan seputar keanggotaan?</h2></div>
                <div class="about-contact__actions"><a class="button button--primary" href="tel:{{ $siteContent['phone'] }}">Hubungi {{ $siteContent['phone'] }}</a><button class="button about-contact__copy" type="button" data-copy-phone hidden>Salin nomor</button><span class="sr-only" role="status" data-copy-status></span></div>
            </section>
        </div>
    </main>
@endsection
