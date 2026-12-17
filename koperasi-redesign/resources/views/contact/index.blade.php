@extends('layouts.public')

@section('title', 'Kontak | Primkop Pullahta Hankam')
@section('description', 'Alamat, telepon, dan jam layanan Primkop Pullahta Hankam di lingkungan Pusdatin Kemhan.')

@section('content')
    <main class="contact-page">
        <div class="page-width">
            <header class="contact-intro">
                <p class="section-eyebrow">Kontak Primkop</p>
                <h1>Kontak <span>Kami</span></h1>
            </header>

            <section class="contact-grid" aria-label="Informasi kontak dan lokasi">
                <article class="contact-location" data-contact-map>
                    <iframe class="contact-location__map" src="{{ config('site_content.map_embed_url') }}" title="Peta lokasi Pusdatin Kemhan" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen tabindex="-1"></iframe>
                    <div class="contact-location__overlay">
                    <span class="contact-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                    </span>
                    <p class="section-eyebrow">Kunjungi kami</p>
                    <h2>Primkop Pullahta Hankam</h2>
                    <address>{!! nl2br(e($siteContent['contact_address'])) !!}</address>
                    <button class="button button--primary contact-location__activate" type="button" data-map-activate aria-expanded="false">Jelajahi peta</button>
                    </div>
                    <button class="contact-location__close" type="button" data-map-close hidden>Tutup peta ×</button>
                    @if (filled($siteContent['map_url']) && \App\SiteContent::allowedLink($siteContent['map_url']) && in_array(strtolower((string) parse_url($siteContent['map_url'], PHP_URL_SCHEME)), ['http', 'https'], true))
                        <a class="contact-location__maps-link" href="{{ $siteContent['map_url'] }}" target="_blank" rel="noopener noreferrer">Buka di Google Maps</a>
                    @endif
                </article>

                <div class="contact-details">
                    <article class="contact-card">
                        <span class="contact-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><path d="m7 3 3 5-2 2a16 16 0 0 0 6 6l2-2 5 3-1 4C10 22 2 14 3 4Z"/></svg>
                        </span>
                        <div>
                            <h2>Telepon</h2>
                            <p class="contact-card__value">{{ $siteContent['phone'] }}</p>
                            <p>Hubungi koperasi pada jam layanan.</p>
                        </div>
                    </article>
                    <article class="contact-card">
                        <span class="contact-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                        </span>
                        <div>
                            <h2>Jam layanan</h2>
                            <p class="contact-card__value">{{ $siteContent['service_hours'] }}</p>
                        </div>
                    </article>
                    @if (filled($siteContent['email']) && \App\SiteContent::allowedLink('mailto:'.$siteContent['email']))
                        <article class="contact-card">
                            <span class="contact-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg>
                            </span>
                            <div>
                                <h2>Email</h2>
                                <p class="contact-card__value"><a href="mailto:{{ $siteContent['email'] }}">{{ $siteContent['email'] }}</a></p>
                            </div>
                        </article>
                    @endif
                    <p class="contact-note">Untuk pertanyaan seputar keanggotaan, simpanan, pinjaman, atau pesanan, silakan hubungi atau kunjungi koperasi.</p>
                </div>
            </section>
        </div>
    </main>
@endsection
