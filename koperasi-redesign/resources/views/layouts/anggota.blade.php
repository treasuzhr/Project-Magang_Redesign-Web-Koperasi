@extends(\App\MemberRealtime::isDataRequest(request()) ? 'layouts.anggota-fragments' : 'layouts.public')

@section('content')
    @php($realtimeArea = \App\MemberRealtime::area(request()))
    <main class="member-portal" @if ($realtimeArea !== null)
        data-member-realtime="{{ $realtimeArea }}"
        data-member-record="{{ request()->route('id') }}"
        data-member-channel="anggota.{{ auth()->user()->anggota->id }}"
        data-member-session-url="{{ route('anggota.realtime.session', absolute: false) }}"
        data-login-url="{{ route('login', absolute: false) }}"
        data-request-debug="{{ config('app.debug') ? '1' : '0' }}"
        data-member-auth-url="{{ route('anggota.realtime.auth', absolute: false) }}"
        data-member-csrf="{{ csrf_token() }}"
        data-member-echo="{{ json_encode(config('filament.broadcasting.echo'), JSON_THROW_ON_ERROR) }}"
    @endif>
        @yield('member-content')
        @include('anggota.partials.table-styles')
    </main>
    @if ($realtimeArea !== null)
        @vite('resources/js/member-realtime.js')
    @endif
@endsection
