@extends('layouts.anggota')

@section('member-content')
    @include('anggota.partials.pinjaman-styles')
    @include('anggota.partials.dokumen-styles')

    <div class="member-shell page-width">
        <x-anggota.sidebar active="dokumen" />

        <div class="member-main member-documents">
            <x-anggota.page-header
                eyebrow="DOKUMEN"
                title="Dokumen"
                accent="koperasi"
                subtitle="Lihat PDF atau unduh dokumen koperasi dalam format PDF, DOCX, atau XLSX."
            />

            @if (session('status'))
                <x-anggota.info-box class="member-documents__notice">{{ session('status') }}</x-anggota.info-box>
            @endif

            <x-anggota.data-table
                table-id="documents-table"
                caption="Daftar dokumen koperasi"
                :columns="$columns"
                :rows="$rows"
                :paginator="$paginator"
                empty-text="Belum ada dokumen."
                :container-min-width="780"
                stack-mobile
                table-class="member-documents-table"
            />
        </div>
    </div>
@endsection
