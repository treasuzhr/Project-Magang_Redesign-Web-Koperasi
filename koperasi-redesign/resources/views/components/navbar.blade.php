@php
    $user = auth()->user();
    $isMember = $user?->role === 'anggota';
    $isMemberDashboard = request()->routeIs('anggota.dashboard');
    $member = $isMember ? $user->anggota : null;
    $profile = $member ? app(\App\MemberOverview::class)->memberProfile($member->setRelation('user', $user)) : null;
    $accountName = $profile['name'] ?? $user?->name;
@endphp

<header class="site-header">
    <div class="navbar page-width">
        <a class="brand" href="{{ route('home') }}#beranda" aria-label="Primkop Pullahta Hankam, beranda">
            <img src="{{ asset('assets/images/logo/Logo PRIMKOP.png') }}" alt="Primkop Pullahta Hankam">
        </a>
        <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="primary-navigation" aria-label="Buka menu navigasi">
            <span></span><span></span><span></span>
        </button>
        <nav class="nav-links" id="primary-navigation" aria-label="Navigasi utama">
            <a class="nav-link {{ request()->routeIs('home') ? 'nav-link--active' : '' }}"
                href="{{ route('home') }}#beranda" @if (request()->routeIs('home')) aria-current="page" @endif>Beranda</a>
            <a class="nav-link {{ request()->routeIs('about') ? 'nav-link--active' : '' }}"
                href="{{ route('about') }}" @if (request()->routeIs('about')) aria-current="page" @endif>Tentang</a>
            <a class="nav-link {{ request()->routeIs('products.*') ? 'nav-link--active' : '' }}"
                href="{{ route('products.index') }}" @if (request()->routeIs('products.*')) aria-current="page" @endif>Produk</a>
            <a class="nav-link {{ request()->routeIs('news.*') ? 'nav-link--active' : '' }}"
                href="{{ route('news.index') }}" @if (request()->routeIs('news.*')) aria-current="page" @endif>Berita</a>
            <a class="nav-link {{ request()->routeIs('contact') ? 'nav-link--active' : '' }}"
                href="{{ route('contact') }}" @if (request()->routeIs('contact')) aria-current="page" @endif>Kontak</a>
            @if ($isMember)
                <a @class(['nav-link', 'nav-member-dashboard', 'nav-link--active' => $isMemberDashboard])
                    href="{{ route('anggota.dashboard') }}" @if ($isMemberDashboard) aria-current="page" @endif>Dashboard</a>
            @endif
        </nav>
        <div class="nav-actions">
            <a class="cart-link" href="{{ route('cart.index') }}" aria-label="Keranjang">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2l2.1 10.1a2 2 0 0 0 2 1.6h8.8a2 2 0 0 0 1.9-1.4L22 8H6M10 20a1 1 0 1 1-2 0 1 1 0 0 1 2 0Zm9 0a1 1 0 1 1-2 0 1 1 0 0 1 2 0Z"/></svg>
            </a>
            @guest
                <a class="button button--login" href="{{ url('/login') }}">Masuk</a>
            @else
                <details class="nav-user">
                    @if ($isMember)
                        <summary class="nav-user__avatar" aria-label="Menu pengguna: {{ $accountName }}">
                            <span aria-hidden="true">{{ $profile['initials'] ?? mb_substr($accountName, 0, 1) }}</span>
                            @if ($profile['avatar_url'] ?? null)
                                <img src="{{ $profile['avatar_url'] }}" alt="" onerror="this.hidden=true">
                            @endif
                        </summary>
                    @else
                        <summary class="nav-user__trigger" aria-label="Menu pengguna: {{ $accountName }}">
                            <span>{{ $accountName }}</span>
                        </summary>
                    @endif
                    <div class="nav-user__menu">
                        @if ($isMember)
                            <p class="nav-user__name">{{ $accountName }}</p>
                        @else
                            <a href="{{ route(App\Http\Controllers\AuthController::dashboardRoute($user)) }}">Dashboard</a>
                        @endif
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit">Keluar</button>
                        </form>
                    </div>
                </details>
            @endguest
        </div>
    </div>
</header>
