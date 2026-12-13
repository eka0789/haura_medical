<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Antrean;
use App\Models\Poliklinik;
use App\Services\Audit\AuditTrailService;
use App\Services\Bpjs\BridgingV3;
use App\Support\Bpjs\BpjsMockRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AdminSepController extends Controller
{
    public function __construct(
        protected BridgingV3 $vclaimService
    ) {}

    private function authorizeOperator(Request $request): void
    {
        $user = $request->user();
        abort_unless(
            $user && $user->hasAnyRole(['superadmin', 'admin_rs', 'bpjs', 'pendaftaran']),
            403,
            'Akses khusus Petugas SEP / Admin RS.'
        );
    }

    public function index(Request $request): Response
    {
        $this->authorizeOperator($request);

        $today = Carbon::today()->toDateString();

        $antreans = Antrean::where('tanggalperiksa', $today)
            ->where('jenispasien', 'JKN')
            ->orderBy('id', 'desc')
            ->limit(200)
            ->get();

        $poliList = Schema::hasTable('polikliniks')
            ? Poliklinik::where('is_active', true)->with(['doctors' => fn ($q) => $q->where('is_active', true)])->get()
            : collect();

        return Inertia::render('Admin/Sep/Index', [
            'antreans' => $antreans,
            'poliList' => $poliList,
            'rsName' => config('app.name', 'HAURA MEDICAL'),
            'today' => now()->locale('id')->isoFormat('dddd, D MMMM Y'),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $this->authorizeOperator($request);

        $noSep = trim((string) $request->input('no_sep'));

        if ($noSep === '' || ! preg_match('/^[A-Za-z0-9\-_]{5,40}$/', $noSep)) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor SEP wajib diisi dengan format yang valid.',
            ], 422);
        }

        if (BpjsMockRegistry::isConfigured() && ! $request->boolean('mock')) {
            try {
                if ($this->vclaimService->querySearchSEP($noSep)->exec()) {
                    return response()->json([
                        'success' => true,
                        'data' => $this->vclaimService->getResponse(),
                        'simulated' => false,
                    ]);
                }

                return response()->json([
                    'success' => false,
                    'message' => $this->vclaimService->errorMessage ?? 'SEP tidak ditemukan pada server BPJS VClaim.',
                    'code' => $this->vclaimService->errorCode ?? '404',
                ], 404);
            } catch (Throwable $e) {
                Log::error('AdminSep search failed', ['no_sep' => $noSep, 'error' => $e->getMessage()]);

                return response()->json([
                    'success' => false,
                    'message' => 'Gagal menghubungi server BPJS VClaim: '.$e->getMessage(),
                ], 502);
            }
        }

        // Simulation mode only when BPJS VClaim credentials are not configured (dev/demo)
        $mockSep = [
            'noSep' => $noSep,
            'tglSep' => Carbon::today()->toDateString(),
            'noKartu' => '0001827364521',
            'nama' => 'Pasien Simulasi BPJS',
            'tglLahir' => '1989-08-12',
            'jnsKelamin' => 'Perempuan',
            'poli' => 'PENYAKIT DALAM',
            'dpjp' => [
                'kdDPJP' => '101',
                'nmDPJP' => 'dr. Budi Santoso, Sp.PD',
            ],
            'diagnosa' => 'E11.9 - Type 2 diabetes mellitus without complications',
            'faskesPerujuk' => 'PUSKESMAS PERUJUK SIMULASI',
            'noRujukan' => '0112B0011026P000123',
            'hakKelas' => 'Kelas 1',
            'jnsPeserta' => 'PEKERJA PENERIMA UPAH (PPU)',
            'catatan' => 'Data simulasi (kredensial BPJS VClaim belum dikonfigurasi).',
        ];

        return response()->json([
            'success' => true,
            'data' => $mockSep,
            'simulated' => true,
        ]);
    }

    public function generate(Request $request): JsonResponse
    {
        $this->authorizeOperator($request);

        $validated = $request->validate([
            'no_kartu' => ['required', 'string', 'max:30'],
            'kodepoli' => ['required', 'string', 'max:20'],
            'namapoli' => ['required', 'string', 'max:100'],
            'kodedokter' => ['required', 'string', 'max:30'],
            'namadokter' => ['required', 'string', 'max:100'],
            'nama_pasien' => ['required', 'string', 'max:120'],
            'diagnosa' => ['nullable', 'string', 'max:255'],
            'no_rujukan' => ['nullable', 'string', 'max:50'],
            'no_mr' => ['nullable', 'string', 'max:40'],
            'antrean_id' => ['nullable', 'integer', 'exists:antreans,id'],
        ]);

        $today = Carbon::today()->toDateString();

        if (BpjsMockRegistry::isConfigured() && ! $request->boolean('mock')) {
            $vclaimPayload = [
                'request' => [
                    't_sep' => [
                        'noKartu' => $validated['no_kartu'],
                        'tglSep' => $today,
                        'ppkPelayanan' => (string) config('services.bpjs_antrean.kd_ppk', '0112R001'),
                        'jnsPelayanan' => '2',
                        'klsRawat' => ['klsRawatHak' => '3'],
                        'noMR' => $validated['no_mr'] ?? '000001',
                        'rujukan' => [
                            'asalRujukan' => '1',
                            'tglRujukan' => $today,
                            'noRujukan' => $validated['no_rujukan'] ?? '0',
                            'ppkRujukan' => (string) config('services.bpjs_antrean.kd_ppk', '0112R001'),
                        ],
                        'catatan' => 'Penerbitan SEP Rawat Jalan',
                        'diagAwal' => explode(' ', trim((string) ($validated['diagnosa'] ?? 'Z00.0')))[0],
                        'poli' => ['tujuan' => $validated['kodepoli'], 'eksekutif' => '0'],
                        'dpjpLayan' => $validated['kodedokter'],
                        'user' => (string) ($request->user()?->name ?? 'SIMRS'),
                    ],
                ],
            ];

            if (! $this->vclaimService->queryInsertSEP($vclaimPayload)->exec()) {
                return response()->json([
                    'success' => false,
                    'message' => $this->vclaimService->errorMessage ?? 'Gagal menerbitkan SEP di server BPJS VClaim.',
                ], 422);
            }

            $res = $this->vclaimService->getResponse();
            $generatedSep = $res->sep->noSep ?? $res->noSep ?? null;
            abort_if(! $generatedSep, 502, 'Respons BPJS VClaim tidak mengembalikan nomor SEP.');
            $simulated = false;
        } else {
            $generatedSep = 'SIM-0112R001'.Carbon::today()->format('md').'V'.str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
            $simulated = true;
        }

        if (! empty($validated['antrean_id'])) {
            DB::transaction(function () use ($validated, $generatedSep) {
                $antrean = Antrean::query()->lockForUpdate()->find($validated['antrean_id']);
                if ($antrean) {
                    $antrean->update(['nomor_sep' => $generatedSep]);
                }
            });
        }

        AuditTrailService::record('sep.generated', 'bpjs_sep', Antrean::class, $validated['antrean_id'] ?? null, null, [
            'no_sep' => $generatedSep,
            'kodepoli' => $validated['kodepoli'],
            'simulated' => $simulated,
        ], null, $request);

        $sepData = [
            'noSep' => $generatedSep,
            'tglSep' => $today,
            'noKartu' => $validated['no_kartu'],
            'nama' => $validated['nama_pasien'],
            'poli' => $validated['namapoli'],
            'dpjp' => [
                'kdDPJP' => $validated['kodedokter'],
                'nmDPJP' => $validated['namadokter'],
            ],
            'diagnosa' => ($validated['diagnosa'] ?? null) ?: 'Z00.0 - General medical examination',
            'noRujukan' => ($validated['no_rujukan'] ?? null) ?: '-',
            'catatan' => $simulated ? 'SEP Simulasi (BPJS VClaim belum dikonfigurasi)' : 'SEP Rawat Jalan VClaim 2.0',
        ];

        return response()->json([
            'success' => true,
            'simulated' => $simulated,
            'message' => ($simulated ? '[SIMULASI] ' : '')."SEP berhasil diterbitkan: {$generatedSep}",
            'data' => $sepData,
        ]);
    }
}
