<?php

namespace App\Http\Controllers\Api\Apm;

use App\Http\Controllers\Controller;
use App\Models\Antrean;
use App\Models\Doctor;
use App\Models\IntegrationSyncLog;
use App\Models\Poliklinik;
use App\Services\Antrian\AntrianBridgingService;
use App\Services\Bpjs\BridgingV3;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class ApmController extends Controller
{
    public function __construct(
        protected AntrianBridgingService $antrolService,
        protected BridgingV3 $vclaimService
    ) {}

    public function searchPeserta(Request $request): JsonResponse
    {
        $nomor = trim((string) $request->input('nomor'));
        $tipe = (int) $request->input('tipe', strlen($nomor) === 16 ? 2 : 1);

        if ($nomor === '' || ! preg_match('/^[0-9]{8,20}$/', $nomor)) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor kartu atau NIK wajib diisi dengan format angka yang valid.',
            ], 422);
        }

        $peserta = null;
        $rujukan = [];
        $fingerprint = null;

        try {
            if ($this->vclaimService->queryGetPeserta($nomor, $tipe)->exec()) {
                $peserta = $this->vclaimService->getResponse()->peserta ?? null;
            }
        } catch (Throwable $e) {
            Log::warning('APM searchPeserta VClaim error', ['error' => $e->getMessage()]);
        }

        if (! $peserta) {
            return response()->json([
                'success' => false,
                'message' => $this->vclaimService->errorMessage ?? 'Data peserta BPJS tidak ditemukan atau server BPJS offline',
                'raw_error' => $this->vclaimService->getError(),
            ], 404);
        }

        $noKartu = $peserta->noKartu ?? $nomor;
        $nik = $peserta->nik ?? $nomor;

        // Fixed: use BridgingV3::queryMultiRujukan instead of non-existent queryListRujukanFaskes1
        try {
            if ($this->vclaimService->queryMultiRujukan($noKartu, 1)->exec()) {
                $resRujukan = $this->vclaimService->getResponse();
                $rujukan = $resRujukan->rujukan ?? [];
            }
        } catch (Throwable $e) {
            Log::warning('APM searchPeserta rujukan lookup failed', ['error' => $e->getMessage()]);
        }

        try {
            if ($this->antrolService->refPasienFp('nik', $nik)->exec()) {
                $fingerprint = $this->antrolService->getResponse();
            }
        } catch (Throwable $e) {
            Log::warning('APM searchPeserta fingerprint lookup failed', ['error' => $e->getMessage()]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Data peserta ditemukan',
            'data' => [
                'peserta' => $peserta,
                'rujukan' => $rujukan,
                'fingerprint' => $fingerprint,
            ],
        ]);
    }

    public function jadwalHariIni(Request $request): JsonResponse
    {
        $tanggal = $request->input('tanggal', Carbon::today()->format('Y-m-d'));
        $kodePoli = $request->input('kodepoli');

        $catalog = $this->resolvePoliCatalog();

        foreach ($catalog as &$poli) {
            foreach ($poli['dokter'] as &$dok) {
                $terdaftar = Antrean::where('tanggalperiksa', $tanggal)
                    ->where('kodepoli', $poli['kdpoli'])
                    ->where('kodedokter', (string) $dok['kodedokter'])
                    ->where('status', '!=', 'Batal')
                    ->count();

                $dok['terdaftar'] = $terdaftar;
                $dok['sisa_kuota'] = max(0, $dok['kuota'] - $terdaftar);
            }
        }

        if ($kodePoli) {
            $filtered = array_values(array_filter($catalog, fn ($p) => $p['kdpoli'] === strtoupper($kodePoli)));

            return response()->json([
                'success' => true,
                'data' => $filtered,
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => $catalog,
        ]);
    }

    public function checkIn(Request $request): JsonResponse
    {
        $request->validate([
            'kodebooking' => ['required', 'string', 'max:60'],
        ]);

        $kodeBooking = trim((string) $request->input('kodebooking'));
        $today = Carbon::today()->toDateString();
        $nowMs = (int) (microtime(true) * 1000);

        $antrean = Antrean::where('kode_booking', $kodeBooking)->first();

        if (! $antrean) {
            try {
                if ($this->antrolService->antreanPerKodeBooking($kodeBooking)->exec()) {
                    $resp = $this->antrolService->getResponse();
                    $list = is_array($resp) ? $resp : ($resp->list ?? [$resp]);
                    if (! empty($list[0])) {
                        $item = (object) $list[0];
                        $antrean = DB::transaction(function () use ($kodeBooking, $item, $today, $nowMs) {
                            return Antrean::firstOrCreate(
                                ['kode_booking' => $kodeBooking],
                                [
                                    'jenispasien' => ($item->ispeserta ?? 1) ? 'JKN' : 'NON JKN',
                                    'nomorkartu' => $item->nokapst ?? null,
                                    'nik' => $item->nik ?? null,
                                    'nama_pasien' => $item->nama ?? 'Pasien Mobile JKN',
                                    'nohp' => $item->nohp ?? null,
                                    'kodepoli' => $item->kodepoli ?? 'UMU',
                                    'namapoli' => $item->namapoli ?? 'POLIKLINIK',
                                    'kodedokter' => (string) ($item->kodedokter ?? '0'),
                                    'namadokter' => $item->namadokter ?? 'Dokter Spesialis',
                                    'tanggalperiksa' => $today,
                                    'jampraktek' => $item->jampraktek ?? '08:00-12:00',
                                    'jeniskunjungan' => $item->jeniskunjungan ?? 1,
                                    'nomorreferensi' => $item->nomorreferensi ?? null,
                                    'nomorantrean' => $item->noantrean ?? 'JKN-001',
                                    'angkaantrean' => (int) filter_var($item->noantrean ?? 1, FILTER_SANITIZE_NUMBER_INT) ?: 1,
                                    'estimasidilayani' => $item->estimasidilayani ?? ($nowMs + 900000),
                                    'status' => 'Menunggu',
                                    'sumber' => 'Mobile JKN',
                                ]
                            );
                        });
                    }
                }
            } catch (Throwable $e) {
                Log::warning('APM checkIn Mobile JKN fetch failed', ['error' => $e->getMessage()]);
            }
        }

        if (! $antrean) {
            return response()->json([
                'success' => false,
                'message' => "Kode booking [{$kodeBooking}] tidak ditemukan.",
            ], 404);
        }

        if ($antrean->tanggalperiksa !== $today) {
            return response()->json([
                'success' => false,
                'message' => "Check-in hanya berlaku di hari periksa. Tanggal periksa Anda: {$antrean->tanggalperiksa}",
            ], 422);
        }

        $result = DB::transaction(function () use ($antrean, $nowMs) {
            $locked = Antrean::query()->lockForUpdate()->findOrFail($antrean->id);

            if ($locked->status === 'Check-In' || $locked->task3_waktu) {
                return ['already' => true, 'antrean' => $locked];
            }

            $locked->update([
                'status' => 'Check-In',
                'task3_waktu' => $nowMs,
            ]);

            return ['already' => false, 'antrean' => $locked->fresh()];
        }, 3);

        if ($result['already']) {
            return response()->json([
                'success' => true,
                'message' => 'Anda sudah melakukan check-in sebelumnya.',
                'data' => $result['antrean'],
                'already_checked_in' => true,
            ]);
        }

        $bpjsSuccess = $this->dispatchTaskToBpjs($result['antrean'], 3, $nowMs, 'Pasien Check-In Mandiri di Kiosk APM');

        return response()->json([
            'success' => true,
            'message' => 'Check-in berhasil! Silakan ambil tiket antrean poli Anda.',
            'bpjs_antrol_synced' => $bpjsSuccess,
            'data' => $result['antrean']->fresh(),
        ]);
    }

    public function daftarMandiri(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'jenispasien' => ['required', 'in:JKN,NON JKN'],
            'kodepoli' => ['required', 'string', 'max:20'],
            'namapoli' => ['required', 'string', 'max:100'],
            'kodedokter' => ['required'],
            'namadokter' => ['required', 'string', 'max:100'],
            'jampraktek' => ['nullable', 'string', 'max:30'],
            'nomorkartu' => ['required_if:jenispasien,JKN', 'nullable', 'string', 'max:30'],
            'nik' => ['nullable', 'string', 'max:20'],
            'nama_pasien' => ['required', 'string', 'max:120'],
            'nohp' => ['nullable', 'string', 'max:30'],
            'jeniskunjungan' => ['nullable', 'integer', 'between:1,4'],
            'nomorreferensi' => ['nullable', 'string', 'max:100'],
            'norm' => ['nullable', 'string', 'max:50'],
        ]);

        $today = Carbon::today()->toDateString();
        $nowMs = (int) (microtime(true) * 1000);
        $doctorQuota = $this->resolveDoctorQuota($validated['kodepoli'], (string) $validated['kodedokter']);

        $antrean = DB::transaction(function () use ($request, $validated, $today, $nowMs, $doctorQuota) {
            // Serialize queue numbering safely across SQLite & MySQL/PostgreSQL
            $existingCount = Antrean::where('tanggalperiksa', $today)
                ->where('kodepoli', $validated['kodepoli'])
                ->where('status', '!=', 'Batal')
                ->lockForUpdate()
                ->count();

            if ($existingCount >= $doctorQuota) {
                abort(409, 'Kuota antrean poliklinik hari ini telah penuh.');
            }

            $maxUrutan = (int) Antrean::where('tanggalperiksa', $today)
                ->where('kodepoli', $validated['kodepoli'])
                ->max('angkaantrean');

            $urutan = $maxUrutan + 1;
            $nomorAntrean = strtoupper($validated['kodepoli']).'-'.str_pad((string) $urutan, 3, '0', STR_PAD_LEFT);
            $estimasiLayan = $nowMs + ($urutan * 10 * 60 * 1000);

            do {
                $kodeBooking = 'APM'.Carbon::today()->format('ymd').strtoupper(Str::random(6));
            } while (Antrean::where('kode_booking', $kodeBooking)->exists());

            return Antrean::create([
                'kode_booking' => $kodeBooking,
                'jenispasien' => $validated['jenispasien'],
                'nomorkartu' => $validated['nomorkartu'] ?? null,
                'nik' => $validated['nik'] ?? null,
                'nama_pasien' => $validated['nama_pasien'],
                'nohp' => $validated['nohp'] ?? null,
                'kodepoli' => $validated['kodepoli'],
                'namapoli' => $validated['namapoli'],
                'kodedokter' => (string) $validated['kodedokter'],
                'namadokter' => $validated['namadokter'],
                'pasienbaru' => (bool) $request->input('pasienbaru', false),
                'norm' => $validated['norm'] ?? null,
                'tanggalperiksa' => $today,
                'jampraktek' => $validated['jampraktek'] ?? '08:00-12:00',
                'jeniskunjungan' => (int) ($validated['jeniskunjungan'] ?? 1),
                'nomorreferensi' => $validated['nomorreferensi'] ?? null,
                'nomorantrean' => $nomorAntrean,
                'angkaantrean' => $urutan,
                'estimasidilayani' => $estimasiLayan,
                'sisakuotajkn' => max(0, $doctorQuota - $urutan),
                'kuotajkn' => $doctorQuota,
                'status' => 'Check-In',
                'sumber' => 'APM',
                'task1_waktu' => $nowMs,
                'task2_waktu' => $nowMs + 30000,
                'task3_waktu' => $nowMs + 60000,
            ]);
        }, 3);

        $bpjsSynced = false;
        if ($validated['jenispasien'] === 'JKN') {
            try {
                $bpjsPayload = [
                    'kodebooking' => $antrean->kode_booking,
                    'jenispasien' => 'JKN',
                    'nomorkartu' => $antrean->nomorkartu ?? '',
                    'nik' => $antrean->nik ?? '',
                    'nohp' => $antrean->nohp ?? '08123456789',
                    'kodepoli' => $antrean->kodepoli,
                    'namapoli' => $antrean->namapoli,
                    'pasienbaru' => $antrean->pasienbaru ? 1 : 0,
                    'norm' => $antrean->norm ?? '000001',
                    'tanggalperiksa' => $today,
                    'kodedokter' => (int) $antrean->kodedokter,
                    'namadokter' => $antrean->namadokter,
                    'jampraktek' => $antrean->jampraktek,
                    'jeniskunjungan' => $antrean->jeniskunjungan,
                    'nomorreferensi' => $antrean->nomorreferensi ?? '',
                    'nomorantrean' => $antrean->nomorantrean,
                    'angkaantrean' => $antrean->angkaantrean,
                    'estimasidilayani' => $antrean->estimasidilayani,
                    'sisakuotajkn' => $antrean->sisakuotajkn,
                    'kuotajkn' => $antrean->kuotajkn,
                    'sisakuotanonjkn' => 10,
                    'kuotanonjkn' => 10,
                    'keterangan' => 'Pendaftaran melalui APM Mandiri RS',
                ];

                if ($this->antrolService->tambahAntrean($bpjsPayload)->exec()) {
                    $bpjsSynced = true;
                    $this->dispatchTaskToBpjs($antrean, 1, $nowMs);
                    $this->dispatchTaskToBpjs($antrean, 2, $nowMs + 30000);
                    $this->dispatchTaskToBpjs($antrean, 3, $nowMs + 60000);
                }
            } catch (Throwable $e) {
                Log::warning('APM daftarMandiri BPJS sync failed', ['kode_booking' => $antrean->kode_booking, 'error' => $e->getMessage()]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Pendaftaran berhasil. Silakan simpan nomor antrean Anda.',
            'bpjs_antrol_synced' => $bpjsSynced,
            'data' => $antrean->fresh(),
        ]);
    }

    public function updateTask(Request $request): JsonResponse
    {
        $request->validate([
            'kodebooking' => ['required', 'string', 'max:60'],
            'taskid' => ['required', 'integer', 'between:1,7'],
        ]);

        $kodeBooking = $request->input('kodebooking');
        $taskId = (int) $request->input('taskid');
        $nowMs = (int) (microtime(true) * 1000);

        $antrean = Antrean::where('kode_booking', $kodeBooking)->first();

        if (! $antrean) {
            return response()->json([
                'success' => false,
                'message' => 'Kode booking tidak ditemukan',
            ], 404);
        }

        $antrean = DB::transaction(function () use ($antrean, $taskId, $nowMs) {
            $locked = Antrean::query()->lockForUpdate()->findOrFail($antrean->id);
            $field = "task{$taskId}_waktu";
            $updateData = [$field => $nowMs];

            if ($taskId === 4) {
                $updateData['status'] = 'Dipanggil Poli';
            } elseif ($taskId === 5) {
                $updateData['status'] = 'Selesai Layanan Dokter';
            } elseif ($taskId === 6) {
                $updateData['status'] = 'Mulai Farmasi';
            } elseif ($taskId === 7) {
                $updateData['status'] = 'Selesai';
            }

            $locked->update($updateData);

            return $locked->fresh();
        }, 3);

        $bpjsSynced = $this->dispatchTaskToBpjs($antrean, $taskId, $nowMs);

        return response()->json([
            'success' => true,
            'message' => "Task ID {$taskId} berhasil diupdate",
            'bpjs_antrol_synced' => $bpjsSynced,
            'data' => $antrean->fresh(),
        ]);
    }

    public function statusAntrean(Request $request): JsonResponse
    {
        $today = Carbon::today()->toDateString();

        $antreans = Antrean::where('tanggalperiksa', $today)
            ->where('status', '!=', 'Batal')
            ->orderBy('id', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'tanggal' => $today,
            'total_antrean' => $antreans->count(),
            'total_checkin' => $antreans->where('status', 'Check-In')->count(),
            'total_selesai' => $antreans->where('status', 'Selesai')->count(),
            'data' => $antreans,
        ]);
    }

    private function dispatchTaskToBpjs(Antrean $antrean, int $taskId, int $nowMs, ?string $note = null): bool
    {
        try {
            if ($this->antrolService->updateWaktuAntrean($antrean->kode_booking, $taskId, $nowMs, $note)->exec()) {
                $synced = is_array($antrean->synced_tasks) ? $antrean->synced_tasks : [];
                if (! in_array($taskId, $synced, true)) {
                    $synced[] = $taskId;
                    $antrean->update(['synced_tasks' => $synced]);
                }

                return true;
            }
        } catch (Throwable $e) {
            Log::warning('APM Antrol updateWaktuAntrean failed', [
                'kode_booking' => $antrean->kode_booking,
                'taskid' => $taskId,
                'error' => $e->getMessage(),
            ]);
            if (Schema::hasTable('integration_sync_logs')) {
                IntegrationSyncLog::create([
                    'target' => 'BPJS_ANTROL',
                    'resource_type' => "Task-{$taskId}",
                    'local_reference_type' => Antrean::class,
                    'local_reference_id' => (string) $antrean->id,
                    'external_id' => $antrean->kode_booking,
                    'status' => 'failed',
                    'attempts' => 1,
                    'error_message' => $e->getMessage(),
                    'last_attempted_at' => now(),
                ]);
            }
        }

        return false;
    }

    private function resolvePoliCatalog(): array
    {
        if (Schema::hasTable('polikliniks') && Schema::hasTable('doctors')) {
            $polis = Poliklinik::where('is_active', true)->with(['doctors' => fn ($q) => $q->where('is_active', true)])->get();
            if ($polis->isNotEmpty()) {
                return $polis->map(fn (Poliklinik $p) => [
                    'kdpoli' => $p->bpjs_code ?: $p->code,
                    'nmpoli' => strtoupper($p->name),
                    'ruang' => $p->room_label ?: 'Ruang Poli',
                    'dokter' => $p->doctors->map(fn (Doctor $d) => [
                        'kodedokter' => $d->bpjs_dpjp_code ?: $d->code,
                        'namadokter' => $d->name,
                        'jampraktek' => $d->practice_schedule ?: '08:00-12:00',
                        'kuota' => (int) ($d->daily_quota ?: 30),
                    ])->values()->all(),
                ])->values()->all();
            }
        }

        return self::defaultPoliCatalog();
    }

    private function resolveDoctorQuota(string $kodePoli, string $kodeDokter): int
    {
        if (Schema::hasTable('doctors')) {
            $doctor = Doctor::where('bpjs_dpjp_code', $kodeDokter)->orWhere('code', $kodeDokter)->first();
            if ($doctor && $doctor->daily_quota > 0) {
                return (int) $doctor->daily_quota;
            }
        }

        return 30;
    }

    public static function defaultPoliCatalog(): array
    {
        return [
            ['kdpoli' => 'INT', 'nmpoli' => 'PENYAKIT DALAM', 'ruang' => 'Ruang 101', 'dokter' => [
                ['kodedokter' => '101', 'namadokter' => 'dr. Budi Santoso, Sp.PD', 'jampraktek' => '08:00-12:00', 'kuota' => 30],
                ['kodedokter' => '102', 'namadokter' => 'dr. Siti Rahma, Sp.PD', 'jampraktek' => '13:00-16:00', 'kuota' => 25],
            ]],
            ['kdpoli' => 'ANA', 'nmpoli' => 'ANAK', 'ruang' => 'Ruang 102', 'dokter' => [
                ['kodedokter' => '201', 'namadokter' => 'dr. Hendra Wijaya, Sp.A', 'jampraktek' => '08:30-12:30', 'kuota' => 25],
            ]],
            ['kdpoli' => 'BED', 'nmpoli' => 'BEDAH UMUM', 'ruang' => 'Ruang 103', 'dokter' => [
                ['kodedokter' => '301', 'namadokter' => 'dr. Agus Supriatna, Sp.B', 'jampraktek' => '09:00-13:00', 'kuota' => 20],
            ]],
            ['kdpoli' => 'OBG', 'nmpoli' => 'KANDUNGAN & KEBIDANAN', 'ruang' => 'Ruang 104', 'dokter' => [
                ['kodedokter' => '401', 'namadokter' => 'dr. Maya Farida, Sp.OG', 'jampraktek' => '08:00-11:30', 'kuota' => 20],
            ]],
            ['kdpoli' => 'MAT', 'nmpoli' => 'MATA', 'ruang' => 'Ruang 105', 'dokter' => [
                ['kodedokter' => '501', 'namadokter' => 'dr. Dian Pratama, Sp.M', 'jampraktek' => '09:00-12:00', 'kuota' => 25],
            ]],
            ['kdpoli' => 'GIG', 'nmpoli' => 'GIGI & MULUT', 'ruang' => 'Ruang 106', 'dokter' => [
                ['kodedokter' => '601', 'namadokter' => 'drg. Tri Wahyuni, Sp.KG', 'jampraktek' => '08:00-12:00', 'kuota' => 15],
            ]],
        ];
    }
}
