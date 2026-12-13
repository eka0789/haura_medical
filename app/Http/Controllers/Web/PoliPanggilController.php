<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Antrean;
use App\Models\Poliklinik;
use App\Services\Antrian\AntrianBridgingService;
use App\Services\Audit\AuditTrailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PoliPanggilController extends Controller
{
    public function __construct(
        protected AntrianBridgingService $antrolService
    ) {}

    public function index(Request $request): Response
    {
        $today = Carbon::today()->toDateString();
        $kodePoli = strtoupper((string) $request->input('kodepoli', 'INT'));

        $antreans = Antrean::where('tanggalperiksa', $today)
            ->where('kodepoli', $kodePoli)
            ->where('status', '!=', 'Batal')
            ->orderBy('angkaantrean', 'asc')
            ->get();

        $currentlyCalling = $antreans->firstWhere('status', 'Dipanggil Poli');

        $poliOptions = [];
        if (Schema::hasTable('polikliniks')) {
            $poliOptions = Poliklinik::where('is_active', true)
                ->orderBy('code')
                ->get(['code', 'bpjs_code', 'name'])
                ->map(fn ($p) => ['kode' => $p->bpjs_code ?: $p->code, 'nama' => $p->name])
                ->all();
        }

        return Inertia::render('Poli/Panggil', [
            'selectedPoli' => $kodePoli,
            'currentlyCalling' => $currentlyCalling,
            'antreans' => $antreans,
            'poliOptions' => $poliOptions,
            'today' => now()->locale('id')->isoFormat('dddd, D MMMM Y'),
        ]);
    }

    public function panggil(Request $request, Antrean $antrean): RedirectResponse
    {
        $nowMs = (int) (microtime(true) * 1000);

        $updated = DB::transaction(function () use ($antrean, $nowMs) {
            $locked = Antrean::query()->lockForUpdate()->findOrFail($antrean->id);
            $update = ['status' => 'Dipanggil Poli'];
            if (! $locked->task4_waktu) {
                $update['task4_waktu'] = $nowMs;
            }
            $locked->update($update);

            return $locked->fresh();
        }, 3);

        // Broadcast to Display TV without exposing patient full name (UU PDP privacy)
        Cache::put('antrol_last_call', [
            'id' => $updated->id,
            'nomorantrean' => $updated->nomorantrean,
            'namapoli' => $updated->namapoli,
            'kodepoli' => $updated->kodepoli,
            'namadokter' => $updated->namadokter,
            'timestamp' => $nowMs,
            'call_id' => uniqid('call_', true),
        ], 3600);

        AuditTrailService::record('antrean.called', 'poli', Antrean::class, $updated->id, null, [
            'nomorantrean' => $updated->nomorantrean,
            'status' => $updated->status,
        ], null, $request);

        try {
            $this->antrolService->updateWaktuAntrean($updated->kode_booking, 4, $nowMs, 'Pasien dipanggil dokter poli')->exec();
        } catch (Throwable $e) {
            Log::warning('PoliPanggil updateWaktuAntrean Task 4 failed', ['kode_booking' => $updated->kode_booking, 'error' => $e->getMessage()]);
        }

        return back()->with('success', "Memanggil antrean {$updated->nomorantrean}");
    }

    public function selesai(Request $request, Antrean $antrean): RedirectResponse
    {
        $nowMs = (int) (microtime(true) * 1000);

        $updated = DB::transaction(function () use ($antrean, $nowMs) {
            $locked = Antrean::query()->lockForUpdate()->findOrFail($antrean->id);
            $locked->update([
                'status' => 'Selesai Layanan Dokter',
                'task5_waktu' => $nowMs,
            ]);

            return $locked->fresh();
        }, 3);

        AuditTrailService::record('antrean.finished_poli', 'poli', Antrean::class, $updated->id, null, [
            'nomorantrean' => $updated->nomorantrean,
            'status' => $updated->status,
        ], null, $request);

        try {
            $this->antrolService->updateWaktuAntrean($updated->kode_booking, 5, $nowMs, 'Pelayanan dokter poli selesai')->exec();
        } catch (Throwable $e) {
            Log::warning('PoliPanggil updateWaktuAntrean Task 5 failed', ['kode_booking' => $updated->kode_booking, 'error' => $e->getMessage()]);
        }

        return back()->with('success', "Pelayanan dokter untuk {$updated->nomorantrean} selesai.");
    }
}
