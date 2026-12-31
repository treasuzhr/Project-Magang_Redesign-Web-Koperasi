<?php

namespace App\Http\Controllers;

use App\Events\AdminOrderCancelled;
use App\Events\AdminQueueCreated;
use App\Events\MemberDataChanged;
use App\Http\Requests\StoreLoanApplicationRequest;
use App\LoanAkadTemplate;
use App\LoanApplication;
use App\LoanSimulator;
use App\MemberOverview;
use App\MemberRealtime;
use App\Models\Anggota;
use App\Models\Dokumen;
use App\Models\PengajuanTarikSimpanan;
use App\Models\Pesanan;
use App\Models\Pinjaman;
use App\Models\PinjamanJenis;
use App\Models\SimpananTransaksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnggotaController extends Controller
{
    private const NABUNG_TAB = 'sukarela-nabung';

    private const SAVINGS_TYPES = ['pokok', 'wajib', 'sukarela', self::NABUNG_TAB, 'khusus', 'setor', 'tarik'];

    public function avatarEdit(Request $request): View
    {
        $anggota = $request->user()->anggota;
        abort_unless($anggota !== null, 403);

        $avatarConfig = config('member-avatar');

        return view('anggota.ubah-avatar', compact('avatarConfig'));
    }

    public function uploadAvatar(Request $request): RedirectResponse
    {
        $limiterKey = 'member-avatar-upload:'.sha1((string) $request->ip());
        if (RateLimiter::tooManyAttempts($limiterKey, 10)) {
            return back()->withErrors([
                'avatar' => 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.',
            ]);
        }
        RateLimiter::hit($limiterKey, 60);

        $avatarConfig = config('member-avatar');
        $validator = Validator::make($request->only('avatar'), [
            'avatar' => ['required', 'file', 'mimes:'.implode(',', $avatarConfig['mimes']), 'image', 'max:'.$avatarConfig['max_kilobytes']],
        ], [
            'avatar.required' => 'Pilih foto dulu sebelum mengunggah.',
            'avatar.image' => 'File tidak bisa dibaca sebagai foto. Coba pilih file lain.',
            'avatar.mimes' => 'Format file tidak didukung. Pilih foto JPG, PNG, atau WEBP.',
            'avatar.max' => 'Ukuran foto terlalu besar. Pilih foto di bawah '.$avatarConfig['max_size_label'].'.',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $anggota = $request->user()->anggota;
        abort_unless($anggota !== null, 403);

        $avatar = $validator->validated()['avatar'];
        $oldPath = $anggota->avatar_path;
        $path = $avatar->store('avatars', 'public');
        if ($path === false) {
            return back()->withErrors(['avatar' => 'Foto gagal disimpan. Coba lagi.']);
        }

        $anggota->avatar_path = $path;
        $anggota->save();

        if (is_string($oldPath) && str_starts_with($oldPath, 'avatars/')) {
            Storage::disk('public')->delete($oldPath);
        }

        RateLimiter::clear($limiterKey);

        return redirect()->route('anggota.avatar.edit')->with('status', 'Foto profil berhasil diperbarui.');
    }

    public function deleteAvatar(Request $request): RedirectResponse
    {
        $anggota = $request->user()->anggota;
        abort_unless($anggota !== null, 403);

        $path = $anggota->avatar_path;
        $bundled = config('member-avatar.bundled')[$anggota->nomor_anggota] ?? null;
        if (blank($path) && ! ($path === null && $bundled !== null)) {
            return redirect()->route('anggota.avatar.edit')->with('status', 'Belum ada foto profil untuk dihapus.');
        }

        // An empty path records that the member removed the bundled demo avatar.
        $anggota->avatar_path = $bundled === null ? null : '';
        $anggota->save();

        if (is_string($path) && str_starts_with($path, 'avatars/')) {
            Storage::disk('public')->delete($path);
        }

        return redirect()->route('anggota.avatar.edit')->with('status', 'Foto profil berhasil dihapus.');
    }

    public function dashboard(Request $request, MemberOverview $overview): View|Response
    {
        $anggota = $request->user()->anggota;
        abort_unless($anggota !== null, 403);
        $anggota->setRelation('user', $request->user());

        return MemberRealtime::view(view('anggota.dashboard', $overview->dashboard($anggota)));
    }

    public function savingsRedirect(Request $request): RedirectResponse
    {
        $filters = $this->savingsFilters($request);

        return redirect()->route('anggota.simpanan.tab', array_merge($filters, ['jenis' => $filters['jenis'] ?? 'pokok']));
    }

    public function savingsIndex(Request $request, MemberOverview $overview, string $jenis): View|Response
    {
        abort_unless(in_array($jenis, self::SAVINGS_TYPES, true), 404);
        $filters = $this->savingsFilters($request);
        $jenis = $filters['jenis'] ?? $jenis;
        $tipe = $filters['tipe'] ?? null;
        if (in_array($jenis, ['setor', 'tarik'], true)) {
            if ($tipe !== null && $tipe !== $jenis) {
                throw ValidationException::withMessages(['tipe' => 'Filter tipe tidak sesuai tab yang dipilih.']);
            }
            $tipe = $jenis;
        }
        $savingType = match ($jenis) {
            'setor', 'tarik' => 'sukarela',
            self::NABUNG_TAB => SimpananTransaksi::SUKARELA_NABUNG,
            default => $jenis,
        };
        if ($jenis === self::NABUNG_TAB) {
            $tipe = null;
        }
        $anggota = $request->user()->anggota;
        $anggota->setRelation('user', $request->user());
        $tahun = isset($filters['tahun']) ? (int) $filters['tahun'] : null;
        $perPage = (int) ($filters['per_page'] ?? 10);
        $typeLabels = [
            'pokok' => 'Pokok',
            'wajib' => 'Wajib',
            'sukarela' => 'Sukarela',
            self::NABUNG_TAB => SimpananTransaksi::jenisLabel(SimpananTransaksi::SUKARELA_NABUNG),
            'khusus' => 'Khusus',
            'setor' => 'Setor',
            'tarik' => 'Tarik',
        ];
        $subtitles = [
            'pokok' => 'Riwayat simpanan pokok Anda.',
            'wajib' => 'Simpanan wajib per tahun.',
            'sukarela' => 'Simpanan sukarela per tahun.',
            self::NABUNG_TAB => 'Riwayat nabung per tahun.',
            'khusus' => 'Simpanan khusus per tahun.',
            'setor' => 'Riwayat setoran simpanan sukarela.',
            'tarik' => 'Ajukan penarikan Sukarela atau Nabung dan lihat statusnya.',
        ];
        $columns = [
            'pokok' => [
                ['key' => 'number', 'label' => 'No.', 'align' => 'center'],
                ['key' => 'year', 'label' => 'Tahun'],
                ['key' => 'month', 'label' => 'Bulan'],
                ['key' => 'amount', 'label' => 'Jumlah', 'align' => 'right', 'format' => 'currency'],
            ],
            'wajib' => [
                ['key' => 'number', 'label' => 'No.', 'align' => 'center'],
                ['key' => 'year', 'label' => 'Tahun'],
                ['key' => 'amount', 'label' => 'Jumlah', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'action', 'label' => 'Aksi', 'align' => 'center'],
            ],
            self::NABUNG_TAB => [
                ['key' => 'number', 'label' => 'No.', 'align' => 'center'],
                ['key' => 'year', 'label' => 'Tahun'],
                ['key' => 'amount', 'label' => 'Jumlah bersih', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'action', 'label' => 'Aksi', 'align' => 'center'],
            ],
            'sukarela' => [
                ['key' => 'number', 'label' => 'No.', 'align' => 'center'],
                ['key' => 'year', 'label' => 'Tahun'],
                ['key' => 'deposits', 'label' => 'Setoran', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'withdrawals', 'label' => 'Penarikan', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'action', 'label' => 'Aksi', 'align' => 'center'],
            ],
            'khusus' => [
                ['key' => 'number', 'label' => 'No.', 'align' => 'center'],
                ['key' => 'nip', 'label' => 'NIP/NRP'],
                ['key' => 'year', 'label' => 'Tahun'],
                ['key' => 'amount', 'label' => 'Jumlah', 'align' => 'right', 'format' => 'currency'],
            ],
            'setor' => [
                ['key' => 'number', 'label' => 'No.', 'align' => 'center'],
                ['key' => 'year', 'label' => 'Tahun'],
                ['key' => 'amount', 'label' => 'Jumlah', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'action', 'label' => 'Aksi', 'align' => 'center'],
            ],
            'tarik' => [
                ['key' => 'number', 'label' => 'No.', 'align' => 'center'],
                ['key' => 'year', 'label' => 'Tahun'],
                ['key' => 'month', 'label' => 'Bulan'],
                ['key' => 'amount', 'label' => 'Jumlah', 'align' => 'right', 'format' => 'currency'],
            ],
        ];
        $emptyText = match ($jenis) {
            'sukarela' => 'Belum ada transaksi simpanan sukarela.',
            self::NABUNG_TAB => 'Belum ada transaksi Nabung.',
            default => 'Belum ada data.',
        };

        $paginator = match ($jenis) {
            'tarik' => $this->savingsWithdrawalHistory($anggota, $perPage),
            'sukarela' => $this->savingsVoluntaryYears($anggota, $tipe, $tahun, $perPage),
            'wajib', self::NABUNG_TAB, 'khusus', 'setor' => $overview->savingsYears($anggota, $savingType, $tipe, $tahun, $perPage),
            default => $overview->savingsHistory($anggota, $savingType, $tipe, $tahun, $perPage),
        };
        if (in_array($jenis, ['wajib', 'sukarela', self::NABUNG_TAB, 'setor'], true)) {
            $detailType = $jenis === 'setor' ? 'sukarela' : $jenis;
            $paginator->through(function (array $row) use ($detailType, $tipe, $perPage): array {
                $row['action_url'] = route('anggota.simpanan.detail', array_filter([
                    'jenis' => $detailType, 'tahun' => $row['year'], 'tipe' => $tipe, 'per_page' => $perPage,
                ], fn ($value): bool => $value !== null));
                $row['action_aria_label'] = "Lihat detail tahun {$row['year']}";

                return $row;
            });
        }
        $tabFilters = array_intersect_key($filters, array_flip(['tahun', 'per_page']));
        $tabs = collect(self::SAVINGS_TYPES)->map(fn (string $type): array => [
            'label' => $typeLabels[$type],
            'url' => route('anggota.simpanan.index', array_merge($tabFilters, ['jenis' => $type])),
            'active' => $type === $jenis,
        ])->all();
        $balances = $overview->savings($anggota);
        $withdrawalBalances = [];
        if ($jenis === 'tarik') {
            foreach (array_keys(PengajuanTarikSimpanan::SOURCES) as $source) {
                $withdrawalBalances[$source] = $this->availableWithdrawalBalance($anggota, $source);
            }
        }
        $savingsSummary = null;
        if (in_array($jenis, ['pokok', 'wajib', 'sukarela', 'khusus'], true)) {
            $savingsSummary = [
                'label' => $jenis === 'sukarela' ? 'Saldo sukarela' : 'Total simpanan '.$jenis,
                'value' => $balances['summary'][$jenis],
                'note' => $jenis === 'sukarela'
                    && $anggota->pengajuanTarikSimpanans()->where('jenis', 'sukarela')->where('status', 'menunggu')->exists()
                        ? 'Belum termasuk pengajuan tarik yang menunggu.'
                        : null,
            ];
        }
        if ($jenis === self::NABUNG_TAB) {
            $savingsSummary = [
                'label' => 'Saldo Nabung',
                'value' => $anggota->saldoSimpanan(SimpananTransaksi::SUKARELA_NABUNG),
                'note' => null,
            ];
        }
        $withdrawalToken = null;
        if ($jenis === 'tarik' && ! MemberRealtime::isDataRequest($request)) {
            $withdrawalToken = session()->get('savings_withdrawal_form_token');
            if (! is_string($withdrawalToken)) {
                $withdrawalToken = Str::random(40);
                session()->put('savings_withdrawal_form_token', $withdrawalToken);
            }
        }

        return MemberRealtime::view(view('anggota.simpanan.index', [
            'member' => $overview->memberProfile($anggota), 'jenis' => $jenis, 'jenisLabel' => $typeLabels[$jenis],
            'headingPrefix' => in_array($jenis, ['setor', 'tarik'], true) ? ucfirst($jenis) : 'Simpanan',
            'headingAccent' => match ($jenis) {
                'setor' => 'sukarela', 'tarik' => 'simpanan', default => $typeLabels[$jenis],
            },
            'subtitle' => $subtitles[$jenis], 'columns' => $columns[$jenis],
            'rows' => $paginator->items(), 'paginator' => $paginator, 'tabs' => $tabs,
            'summary' => $balances['summary'], 'totalSimpanan' => $balances['total'],
            'withdrawalBalances' => $withdrawalBalances, 'withdrawalToken' => $withdrawalToken,
            'savingsSummary' => $savingsSummary, 'emptyText' => $emptyText,
        ]));
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    private function savingsVoluntaryYears(Anggota $anggota, ?string $tipe, ?int $tahun, int $perPage): LengthAwarePaginator
    {
        $yearExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%Y', tanggal) AS INTEGER)" : 'YEAR(tanggal)';
        $paginator = $anggota->simpananTransaksis()->where('jenis', 'sukarela')
            ->when($tipe !== null, fn ($query) => $query->where('tipe', $tipe))
            ->when($tahun !== null, fn ($query) => $query->whereYear('tanggal', $tahun))
            ->selectRaw($yearExpression.' AS year')
            ->selectRaw("SUM(CASE WHEN tipe = 'setor' THEN CAST(nominal AS SIGNED) ELSE 0 END) AS deposits")
            ->selectRaw("SUM(CASE WHEN tipe = 'tarik' THEN CAST(nominal AS SIGNED) ELSE 0 END) AS withdrawals")
            ->selectRaw('MAX(tanggal) AS latest_date')->groupByRaw($yearExpression)
            ->orderByDesc('latest_date')->orderByDesc('year')->paginate($perPage)->withQueryString();
        $first = $paginator->firstItem() ?? 0;

        return $paginator->through(fn ($row, int $index): array => [
            'number' => $first + $index,
            'year' => (int) $row->year,
            'deposits' => (int) $row->deposits > 0 ? (int) $row->deposits : '-',
            'withdrawals' => (int) $row->withdrawals > 0 ? (int) $row->withdrawals : '-',
        ]);
    }

    public function submitSavingsWithdrawal(Request $request): RedirectResponse
    {
        $anggota = $request->user()->anggota;
        abort_unless($anggota !== null, 403);

        $formToken = $request->input('form_token');
        $existing = is_string($formToken)
            ? PengajuanTarikSimpanan::query()->where('request_token', $formToken)->first()
            : null;
        if ($existing !== null) {
            abort_unless($existing->anggota_id === $anggota->id, 409);
            session()->forget('savings_withdrawal_form_token');

            return redirect()->route('anggota.simpanan.tab', ['jenis' => 'tarik'])
                ->with('withdrawal_source', $existing->jenis)
                ->with('status', 'Pengajuan tarik berhasil dikirim.');
        }

        $expectedToken = session()->get('savings_withdrawal_form_token');
        if (! is_string($formToken) || ! is_string($expectedToken) || ! hash_equals($expectedToken, $formToken)) {
            return redirect()->route('anggota.simpanan.tab', ['jenis' => 'tarik'])
                ->withErrors(['jumlah' => 'Form telah digunakan atau kedaluwarsa. Periksa jumlah, lalu kirim kembali.'])
                ->withInput($request->only('jumlah', 'sumber_saldo'));
        }

        $jumlah = $request->input('jumlah');
        $normalisasiValid = is_string($jumlah)
            && preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:\.[0-9]{3})+)$/D', $jumlah) === 1;
        $normalizedAmount = $normalisasiValid ? str_replace('.', '', $jumlah) : $jumlah;
        $request->merge(['jumlah' => $normalizedAmount]);

        // TODO: Konfirmasi aturan koperasi untuk batas minimum dan saldo minimum; tidak ada aturan ini di repo.
        try {
            $source = Validator::make(['sumber_saldo' => $request->input('sumber_saldo', 'sukarela')], [
                'sumber_saldo' => ['required', 'string', Rule::in(array_keys(PengajuanTarikSimpanan::SOURCES))],
            ], ['sumber_saldo' => 'Pilih sumber saldo Sukarela atau Nabung.'])->validate()['sumber_saldo'];

            DB::transaction(function () use ($anggota, $formToken, $normalisasiValid, $normalizedAmount, $request, $source): void {
                $lockedAnggota = Anggota::query()->lockForUpdate()->findOrFail($anggota->id);
                if ($lockedAnggota->pengajuanTarikSimpanans()->where('request_token', $formToken)->exists()) {
                    return;
                }

                $availableBalance = $this->availableWithdrawalBalance($lockedAnggota, $source);
                $validator = Validator::make($request->only('jumlah'), [
                    'jumlah' => ['bail', 'required', 'integer', 'min:1', 'max:'.$availableBalance],
                ], [
                    'jumlah.required' => 'Jumlah penarikan wajib diisi.',
                    'jumlah.integer' => 'Masukkan jumlah bulat tanpa huruf atau angka desimal.',
                    'jumlah.min' => 'Jumlah penarikan harus lebih dari Rp 0.',
                    'jumlah.max' => $availableBalance > 0
                        ? 'Jumlah melebihi saldo tersedia Rp '.number_format($availableBalance, 0, ',', '.').'. Masukkan jumlah yang lebih kecil.'
                        : 'Saldo '.PengajuanTarikSimpanan::SOURCES[$source].' yang tersedia Rp 0.',
                ]);
                if (! $normalisasiValid) {
                    $validator->errors()->add('jumlah', 'Masukkan jumlah bulat tanpa huruf atau angka desimal.');
                }
                if ($validator->fails()) {
                    throw ValidationException::withMessages($validator->errors()->toArray());
                }

                $withdrawal = $lockedAnggota->pengajuanTarikSimpanans()->create([
                    'jenis' => $source,
                    'nominal' => (int) $normalizedAmount,
                    'status' => 'menunggu',
                    'tanggal_pengajuan' => today()->toDateString(),
                    'request_token' => $formToken,
                ]);

                event(new AdminQueueCreated('withdrawals', $withdrawal->id));
            }, 3);
        } catch (ValidationException $exception) {
            return redirect()->route('anggota.simpanan.tab', ['jenis' => 'tarik'])
                ->withErrors($exception->errors())->withInput($request->only('jumlah', 'sumber_saldo'));
        }

        session()->forget('savings_withdrawal_form_token');

        return redirect()->route('anggota.simpanan.tab', ['jenis' => 'tarik'])
            ->with('withdrawal_source', $source)
            ->with('status', 'Pengajuan tarik berhasil dikirim.');
    }

    public function savingsDetail(Request $request, MemberOverview $overview, string $jenis, int $tahun): View|Response
    {
        abort_unless(in_array($jenis, ['wajib', 'sukarela', self::NABUNG_TAB], true) && $tahun >= 1900 && $tahun <= 9999, 404);
        $filters = $this->savingsFilters($request);
        $tahun = isset($filters['tahun']) ? (int) $filters['tahun'] : $tahun;
        $anggota = $request->user()->anggota;
        $anggota->setRelation('user', $request->user());
        $savingType = $jenis === self::NABUNG_TAB ? SimpananTransaksi::SUKARELA_NABUNG : $jenis;
        $tipe = $jenis === self::NABUNG_TAB ? null : ($filters['tipe'] ?? null);
        $paginator = $overview->savingsHistory($anggota, $savingType, $tipe, $tahun, (int) ($filters['per_page'] ?? 10));
        $balances = $overview->savings($anggota);
        $detailSummary = null;
        $emptyText = 'Belum ada data.';
        $columns = [
            ['key' => 'number', 'label' => 'No.', 'align' => 'center'],
            ['key' => 'year', 'label' => 'Tahun'],
            ['key' => 'month', 'label' => 'Bulan'],
            ['key' => 'amount', 'label' => 'Jumlah', 'align' => 'right', 'format' => 'currency'],
        ];
        if ($jenis === self::NABUNG_TAB) {
            $emptyText = 'Belum ada transaksi Nabung.';
            $paginator->through(fn (array $row): array => $row + ['type_label' => ucfirst($row['type'])]);
            $columns = [
                $columns[0],
                $columns[2],
                ['key' => 'date', 'label' => 'Tanggal', 'format' => 'date'],
                ['key' => 'type_label', 'label' => 'Transaksi', 'format' => 'badge'],
                $columns[3],
            ];
        }
        if ($jenis === 'sukarela') {
            $yearTotals = $anggota->simpananTransaksis()->where('jenis', 'sukarela')->whereYear('tanggal', $tahun)
                ->selectRaw("COALESCE(SUM(CASE WHEN tipe = 'setor' THEN CAST(nominal AS SIGNED) ELSE 0 END), 0) AS deposits")
                ->selectRaw("COALESCE(SUM(CASE WHEN tipe = 'tarik' THEN CAST(nominal AS SIGNED) ELSE 0 END), 0) AS withdrawals")
                ->first();
            $deposits = (int) $yearTotals->deposits;
            $withdrawals = (int) $yearTotals->withdrawals;
            $detailSummary = [
                'deposits' => $this->formatRupiah($deposits),
                'withdrawals' => $this->formatRupiah($withdrawals),
                'net' => $this->formatRupiah($deposits - $withdrawals),
            ];
            $emptyText = 'Belum ada transaksi simpanan sukarela.';
            $paginator->through(fn (array $row): array => $row + [
                'type_label' => $row['type'] === 'tarik' ? 'Tarik' : 'Setor',
                'formatted_amount' => $this->formatRupiah($row['amount']),
            ]);
            $columns = [
                ['key' => 'number', 'label' => 'No.', 'align' => 'center'],
                ['key' => 'month', 'label' => 'Bulan'],
                ['key' => 'type_label', 'label' => 'Jenis', 'format' => 'badge'],
                ['key' => 'date', 'label' => 'Tanggal', 'format' => 'date'],
                ['key' => 'amount', 'label' => 'Jumlah', 'align' => 'right', 'format' => 'currency'],
            ];
        }

        return MemberRealtime::view(view('anggota.simpanan.detail', [
            'member' => $overview->memberProfile($anggota), 'jenis' => $jenis, 'jenisLabel' => SimpananTransaksi::jenisLabel($savingType),
            'tahun' => $tahun, 'rows' => $paginator->items(), 'paginator' => $paginator,
            'emptyText' => $emptyText, 'summary' => $balances['summary'], 'totalSimpanan' => $balances['total'],
            'detailSummary' => $detailSummary,
            'backUrl' => route('anggota.simpanan.tab', array_merge(array_intersect_key($filters, array_flip(['tipe', 'per_page'])), ['jenis' => $jenis, 'tahun' => $tahun])),
            'columns' => $columns,
        ]));
    }

    private function formatRupiah(int $amount): string
    {
        return ($amount < 0 ? '-Rp ' : 'Rp ').number_format(abs($amount), 0, ',', '.');
    }

    /** @return array<string, mixed> */
    private function savingsFilters(Request $request): array
    {
        return $request->validate([
            'jenis' => ['nullable', 'string', Rule::in(self::SAVINGS_TYPES)],
            'tipe' => ['nullable', 'string', Rule::in(['setor', 'tarik'])],
            'tahun' => ['nullable', 'integer', 'between:1900,9999'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50])],
            'page' => ['nullable', 'integer', 'min:1'],
        ], [
            'jenis.in' => 'Jenis simpanan tidak valid.', 'jenis.string' => 'Jenis simpanan tidak valid.',
            'tipe.in' => 'Tipe transaksi tidak valid.', 'tipe.string' => 'Tipe transaksi tidak valid.',
            'tahun.integer' => 'Tahun harus berupa angka.', 'tahun.between' => 'Tahun tidak valid.',
            'per_page.integer' => 'Jumlah data per halaman tidak valid.', 'per_page.in' => 'Pilih 10, 25, atau 50 data per halaman.',
            'page.integer' => 'Nomor halaman tidak valid.', 'page.min' => 'Nomor halaman minimal 1.',
        ]);
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    private function savingsWithdrawalHistory(Anggota $anggota, int $perPage): LengthAwarePaginator
    {
        $paginator = $anggota->pengajuanTarikSimpanans()
            ->orderByDesc('tanggal_pengajuan')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();
        $first = $paginator->firstItem() ?? 0;

        return $paginator->through(fn (PengajuanTarikSimpanan $row, int $index): array => [
            'number' => $first + $index,
            'sumber_saldo' => PengajuanTarikSimpanan::SOURCES[$row->jenis],
            'nominal' => $row->nominal,
            'tanggal_pengajuan' => $row->tanggal_pengajuan->toDateString(),
            'status' => $row->status,
            'catatan_admin' => $row->catatan_admin,
        ]);
    }

    private function availableWithdrawalBalance(Anggota $anggota, string $source): int
    {
        $pending = $anggota->pengajuanTarikSimpanans()
            ->where('jenis', $source)->where('status', 'menunggu')->sum('nominal');

        return max(0, $anggota->saldoSimpanan($source) - (int) $pending);
    }

    public function shuIndex(Request $request, MemberOverview $overview): View
    {
        $anggota = $request->user()->anggota;
        $anggota->setRelation('user', $request->user());
        $member = $overview->memberProfile($anggota);
        $history = $overview->shuHistory($anggota);
        $rows = $history->map(fn (array $item, int $index): array => [
            'number' => $index + 1, 'nip' => $member['membership_number'], 'name' => $member['name'],
            'amount' => $item['amount'], 'year' => $item['year'],
            'action_url' => route('anggota.shu.detail', ['tahun' => $item['year']]),
            'action_aria_label' => 'Lihat detail SHU tahun '.$item['year'],
        ])->all();

        return view('anggota.shu.index', [
            'rows' => $rows, 'chartData' => $history->reverse()->values()->all(),
            'latestShu' => $history->first(),
            'columns' => [
                ['key' => 'number', 'label' => 'No.', 'align' => 'center'],
                ['key' => 'nip', 'label' => 'NRP'], ['key' => 'name', 'label' => 'Nama'],
                ['key' => 'amount', 'label' => 'Jumlah SHU', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'year', 'label' => 'Tahun', 'align' => 'center'],
                ['key' => 'action', 'label' => 'Aksi', 'align' => 'center'],
            ],
        ]);
    }

    public function shuDetail(Request $request, MemberOverview $overview, int $tahun): View
    {
        $anggota = $request->user()->anggota;
        $anggota->setRelation('user', $request->user());
        $detail = $overview->shuDetail($anggota, $tahun);

        return view('anggota.shu.detail', [
            'tahun' => $tahun, 'rows' => $detail['rows'],
            'totalRows' => [['label' => 'SHU Seluruhnya', 'shu' => $detail['total']]],
        ]);
    }

    public function loanIndex(Request $request, MemberOverview $overview): View|Response
    {
        $anggota = $request->user()->anggota;
        $anggota->setRelation('user', $request->user());
        $filters = $request->validate([
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $paginator = $overview->loanList($anggota, 'berjalan', null, (int) ($filters['per_page'] ?? 10));

        return MemberRealtime::view(view('anggota.pinjaman.index', [
            'activeLoans' => $paginator->items(), 'paginator' => $paginator,
            'columns' => $this->loanColumns(),
        ]));
    }

    public function loanApplication(Request $request, MemberOverview $overview, LoanSimulator $simulator, LoanAkadTemplate $template): View
    {
        $kinds = PinjamanJenis::whereIn('kode', PinjamanJenis::KODE)->orderBy('id')->get();
        $member = $request->user()->anggota;
        $member->setRelation('user', $request->user());
        $kind = $kinds->firstWhere('kode', old('loan_type'));
        $amount = LoanSimulator::normalizeAmount(old('loan_total'));
        $term = filter_var(old('loan_term'), FILTER_VALIDATE_INT);
        $estimate = $kind !== null && $amount !== null && filter_var($amount, FILTER_VALIDATE_INT) !== false && (int) $amount > 0 && (int) $amount <= $kind->plafon_maks && $term !== false && $term > 0 && $term <= $kind->tenor_maks
            ? $simulator->calculate((int) $amount, $term, $kind->bunga_persen_per_bulan) : null;
        $currency = fn (int $value): string => 'Rp '.number_format($value, 0, ',', '.');

        return view('anggota.pinjaman.ajukan', [
            'loanTypes' => $kinds->map(fn (PinjamanJenis $kind): array => ['value' => $kind->kode, 'label' => $kind->unitLabel()])->all(),
            'loanKindData' => $kinds->keyBy('kode')->map(fn (PinjamanJenis $kind): array => [
                'bunga_persen_per_bulan' => $kind->bunga_persen_per_bulan, 'plafon_maks' => $kind->plafon_maks,
                'tenor_maks' => $kind->tenor_maks, 'butuh_dokumen_akad' => $kind->requiresAkadDocument(),
            ])->all(),
            'paymentMethods' => [['value' => 'potong_gaji', 'label' => 'Potong Gaji'], ['value' => 'tunjangan_kinerja', 'label' => 'Tunjangan Kinerja']],
            'principalEstimate' => $estimate === null ? '-' : $currency($estimate['principal']),
            'interestEstimate' => $estimate === null ? '-' : $currency($estimate['interest']),
            'monthlyTotalEstimate' => $estimate === null ? '-' : $currency($estimate['total']),
            'formattedLoanTotal' => $amount !== null && filter_var($amount, FILTER_VALIDATE_INT) !== false ? $currency((int) $amount) : '',
            'showAkadField' => $kind?->requiresAkadDocument() ?? false,
            'showExtraLoanFiles' => $kind?->requiresExtraDocuments((int) $amount) ?? false,
            'extraLoanFileThreshold' => PinjamanJenis::EXTRA_DOCUMENT_THRESHOLD,
            'showBjbRequirements' => config('filament.loan_bjb_requirements', false),
            'akadTemplateAvailable' => $template->activePath() !== null,
        ]);
    }

    public function loanAkadTemplate(LoanAkadTemplate $template): BinaryFileResponse
    {
        $path = $template->activePath();
        abort_if($path === null, 404);

        return response()->download($path, 'template-'.basename($path));
    }

    public function simulateLoan(StoreLoanApplicationRequest $request, LoanSimulator $simulator): JsonResponse
    {
        $data = $request->validated();
        $kind = PinjamanJenis::where('kode', $data['loan_type'])->firstOrFail();

        return response()->json($simulator->calculate((int) $data['loan_total'], (int) $data['loan_term'], $kind->bunga_persen_per_bulan));
    }

    public function submitLoanApplication(StoreLoanApplicationRequest $request, LoanApplication $applications): RedirectResponse
    {
        $applications->submit($request->user()->anggota, $request->validated());

        return redirect()->route('anggota.pinjaman.riwayat')->with('status', 'Pengajuan pinjaman Anda berhasil dikirim.');
    }

    public function loanHistory(Request $request, MemberOverview $overview): View|Response
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', Rule::in(Pinjaman::STATUSES)],
            'jenis' => ['nullable', 'string', Rule::in(PinjamanJenis::KODE)],
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50])],
            'page' => ['nullable', 'integer', 'min:1'],
        ], ['status.in' => 'Status pinjaman tidak valid.', 'jenis.in' => 'Jenis pinjaman tidak valid.', 'per_page.in' => 'Pilih 10, 25, atau 50 data per halaman.']);
        $anggota = $request->user()->anggota;
        $anggota->setRelation('user', $request->user());
        $paginator = $overview->loanList($anggota, $filters['status'] ?? null, $filters['jenis'] ?? null, (int) ($filters['per_page'] ?? 10));

        return MemberRealtime::view(view('anggota.pinjaman.riwayat', [
            'rows' => $paginator->items(),
            'paginator' => $paginator, 'columns' => $this->loanColumns(),
        ]));
    }

    /** @return array<int, array<string, string>> */
    private function loanColumns(): array
    {
        return [
            ['key' => 'action', 'label' => 'Detail', 'align' => 'center', 'action_label' => 'Detail', 'compact_action' => true],
            ['key' => 'number', 'label' => 'No.', 'align' => 'center'],
            ['key' => 'application_number', 'label' => 'No. pengajuan', 'nowrap' => true],
            ['key' => 'loan_type', 'label' => 'Jenis pinjaman'],
            ['key' => 'total', 'label' => 'Total', 'align' => 'right', 'format' => 'currency', 'nowrap' => true],
            ['key' => 'term', 'label' => 'Tenor', 'align' => 'center', 'suffix' => ' bulan', 'nowrap' => true],
            ['key' => 'remaining', 'label' => 'Sisa', 'align' => 'right', 'format' => 'currency', 'nowrap' => true],
            ['key' => 'status', 'label' => 'Status pinjaman', 'format' => 'badge', 'badge_view' => 'anggota.pinjaman.status-badge'],
            ['key' => 'date', 'label' => 'Tanggal', 'format' => 'date', 'nowrap' => true],
        ];
    }

    public function loanDetail(Request $request, MemberOverview $overview, int $id): View|Response
    {
        $anggota = $request->user()->anggota;
        $anggota->setRelation('user', $request->user());

        return MemberRealtime::view(view('anggota.pinjaman.detail', [
            'loan' => $overview->loanDetail($anggota, $id),
        ]));
    }

    public function loanAkad(Request $request, int $id): StreamedResponse
    {
        $loan = $request->user()->anggota->pinjamans()->findOrFail($id);
        $path = $loan->dokumen_akad_path;
        abort_unless($path !== null && ! str_contains($path, '..') && ! str_contains($path, ':') && ! str_starts_with($path, '/') && ! str_starts_with($path, '\\'), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path);
    }

    public function orderIndex(Request $request, MemberOverview $overview): View|Response
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', Rule::in(Pesanan::STATUSES)],
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50])],
            'page' => ['nullable', 'integer', 'min:1'],
        ], ['status.in' => 'Status pesanan tidak valid.', 'per_page.in' => 'Pilih 10, 25, atau 50 data per halaman.']);
        $anggota = $request->user()->anggota;
        $anggota->setRelation('user', $request->user());
        $paginator = $overview->orderList($anggota, $filters['status'] ?? null, (int) ($filters['per_page'] ?? 10));

        return MemberRealtime::view(view('anggota.pesanan.index', [
            'rows' => $paginator->items(), 'paginator' => $paginator,
            'columns' => [
                ['key' => 'number', 'label' => 'No.', 'align' => 'center'],
                ['key' => 'date', 'label' => 'Tanggal order'],
                ['key' => 'item_count', 'label' => 'Jumlah barang', 'align' => 'center'],
                ['key' => 'total', 'label' => 'Total harga', 'align' => 'right', 'format' => 'currency'],
                ['key' => 'status', 'label' => 'Status', 'format' => 'badge', 'badge_view' => 'anggota.pesanan.status-badge'],
                ['key' => 'action', 'label' => 'Aksi', 'align' => 'center', 'action_label' => 'Lihat detail'],
            ],
        ]));
    }

    public function orderDetail(Request $request, MemberOverview $overview, int $id): View|Response
    {
        $anggota = $request->user()->anggota;
        $anggota->setRelation('user', $request->user());

        return MemberRealtime::view(view('anggota.pesanan.detail', [
            'order' => $overview->orderDetail($anggota, $id),
        ]));
    }

    public function cancelOrder(Request $request, int $id): RedirectResponse
    {
        $anggota = $request->user()->anggota;
        abort_unless($anggota !== null, 403);

        DB::transaction(function () use ($anggota, $id): void {
            $order = $anggota->pesanans()->lockForUpdate()->findOrFail($id);
            if ($order->status !== 'baru') {
                throw ValidationException::withMessages(['status' => 'Hanya pesanan berstatus Baru yang bisa dibatalkan.']);
            }

            $order->releaseStock();
            $order->update(['status' => 'batal']);
            event(new AdminOrderCancelled($order->id));
            event(new MemberDataChanged($anggota->id, 'order.batal', $order->id));
        }, 3);

        return redirect()->route('anggota.pesanan.detail', ['id' => $id])
            ->with('status', 'Pesanan berhasil dibatalkan.');
    }

    public function documentIndex(Request $request, MemberOverview $overview): View
    {
        $filters = $request->validate([
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50])],
            'page' => ['nullable', 'integer', 'min:1'],
        ], ['per_page.in' => 'Pilih 10, 25, atau 50 data per halaman.']);
        $anggota = $request->user()->anggota;
        $anggota->setRelation('user', $request->user());
        $paginator = $overview->publishedDocuments((int) ($filters['per_page'] ?? 10));

        return view('anggota.dokumen.index', [
            'rows' => $paginator->items(), 'paginator' => $paginator,
            'columns' => [
                ['key' => 'number', 'label' => 'No.', 'align' => 'center'],
                ['key' => 'title', 'label' => 'Judul'],
                ['key' => 'action', 'label' => 'Dokumen', 'align' => 'center', 'action_label' => 'Unduh dokumen', 'action_icon' => 'pdf', 'action_class' => 'member-table-action--document'],
                ['key' => 'year', 'label' => 'Tahun', 'align' => 'center'],
            ],
        ]);
    }

    public function downloadDocument(MemberOverview $overview, int $id): RedirectResponse|BinaryFileResponse
    {
        $document = Dokumen::where('published', true)->findOrFail($id);
        $path = $overview->privateDocumentPath($document->file_path);
        if ($path === null) {
            return redirect()->route('anggota.dokumen.index')->with('status', 'Dokumen belum tersedia');
        }

        return $this->documentFileResponse($path, 'attachment');
    }

    public function viewDocument(MemberOverview $overview, int $id): BinaryFileResponse
    {
        $document = Dokumen::where('published', true)->findOrFail($id);
        $path = $overview->privateDocumentPath($document->file_path);
        abort_unless($path !== null && $overview->isPdfDocument($path), 404);

        return $this->documentFileResponse($path, 'inline');
    }

    private function documentFileResponse(string $path, string $disposition): BinaryFileResponse
    {
        $fullPath = Storage::disk('local')->path($path);
        $filename = $this->safeDownloadFilename($path);
        $fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', Str::ascii($filename)) ?: 'dokumen';
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $contentType = match ($extension) {
            'pdf' => (new File($fullPath))->getMimeType() ?? 'application/octet-stream',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            default => (new File($fullPath))->getMimeType() ?? 'application/octet-stream',
        };
        $response = response()->file($fullPath, [
            'Content-Type' => $contentType,
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setContentDisposition($disposition, $filename, $fallback);

        return $response;
    }

    private function safeDownloadFilename(string $path): string
    {
        $filename = basename(str_replace('\\', '/', $path));
        $filename = preg_replace('/[\x00-\x1F\x7F]/', '', $filename) ?? '';
        $filename = trim($filename, ". \t\n\r\0\x0B");

        return $filename !== '' ? $filename : 'dokumen';
    }

    private function orders(): array
    {
        // TODO: sambungkan ke data asli
        return [
            1 => [
                'id' => 1,
                'date' => '01 Februari 2026',
                'item_count' => 1,
                'total' => 1000,
                'items' => [
                    ['name' => 'AMPLOP COKLAT A3', 'price' => 1000, 'quantity' => 1, 'total' => 1000],
                ],
            ],
            2 => [
                'id' => 2,
                'date' => '01 Februari 2026',
                'item_count' => 3,
                'total' => 21000,
                'items' => [],
            ],
            3 => [
                'id' => 3,
                'date' => '15 November 2023',
                'item_count' => 1,
                'total' => 15000,
                'items' => [],
            ],
            4 => [
                'id' => 4,
                'date' => '19 Maret 2023',
                'item_count' => 21,
                'total' => 447000,
                'items' => [],
            ],
        ];
    }

    private function documents(): array
    {
        // TODO: sambungkan ke data asli
        return [
            1 => ['id' => 1, 'title' => 'BUKU RAT 2025 PRIMKOP PULLAHTA HANKAM', 'year' => 2026, 'file_path' => null],
            2 => ['id' => 2, 'title' => 'BUKU RAT 2024 PRIMKOP PULLAHTA HANKAM', 'year' => 2025, 'file_path' => null],
            3 => ['id' => 3, 'title' => 'BUKU RAT 2023 PRIMKOP', 'year' => 2023, 'file_path' => null],
            4 => ['id' => 4, 'title' => 'BUKU RAT 2023 PRIMKOP Revisi 1', 'year' => 2023, 'file_path' => null],
            5 => ['id' => 5, 'title' => 'REVISI RENCANA KERJA, ANGGARAN PENDAPATAN DAN BELANJA TAHUN 2022', 'year' => 2022, 'file_path' => null],
            6 => ['id' => 6, 'title' => 'GRADE_PRIMKOP_PULLAHTA_HANKAM', 'year' => 2022, 'file_path' => null],
            7 => ['id' => 7, 'title' => 'LAPORAN PERTANGGUNGJAWABAN PENGURUS KOPERASI PRIMKOP PULLAHTA HANKAM TUTUP BUKU TAHUN 2022', 'year' => 2022, 'file_path' => null],
            8 => ['id' => 8, 'title' => 'LAPORAN PERTANGGUNGJAWABAN PENGURUS KOPERASI PRIMKOP PULLAHTA HANKAM TUTUP BUKU TAHUN 2021', 'year' => 2021, 'file_path' => null],
            9 => ['id' => 9, 'title' => 'BUKU RAT 2021 PRIMKOP REVISI 1', 'year' => 2021, 'file_path' => null],
            10 => ['id' => 10, 'title' => 'BUKU RAT 2020 PRIMKOP', 'year' => 2020, 'file_path' => null],
            // TODO: tambahkan dokumen ke-11 dan ke-12 dari data asli
        ];
    }

    private function documentFileExists(array $document): bool
    {
        return isset($document['file_path'])
            && is_string($document['file_path'])
            && $document['file_path'] !== ''
            && Storage::disk('public')->exists($document['file_path']);
    }
}
