<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\Apm\ApmController;
use App\Http\Controllers\Controller;
use App\Models\Antrean;
use App\Models\Poliklinik;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DisplayAntreanController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Display/Antrean', [
            'rsName' => config('app.name', 'HAURA MEDICAL'),
            'today' => now()->locale('id')->isoFormat('dddd, D MMMM Y'),
        ]);
    }

    public function state(Request $request): JsonResponse
    {
        $today = Carbon::today()->toDateString();
        $lastCall = Cache::get('antrol_last_call');

        if (is_array($lastCall)) {
            unset($lastCall['nama_pasien'], $lastCall['nik'], $lastCall['nomorkartu']);
        }

        $masterPoli = $this->resolveMasterPoli();
        $todayAntreans = Antrean::where('tanggalperiksa', $today)->get();

        $activePoli = collect($masterPoli)->map(function ($poli) use ($todayAntreans) {
            $antreanPoli = $todayAntreans->where('kodepoli', $poli['kodepoli']);
            $current = $antreanPoli->firstWhere('status', 'Dipanggil Poli')
                ?? $antreanPoli->where('status', 'Selesai Layanan Dokter')->sortByDesc('updated_at')->first()
                ?? $antreanPoli->firstWhere('status', 'Check-In');

            return [
                'kodepoli' => $poli['kodepoli'],
                'namapoli' => $poli['namapoli'],
                'namadokter' => $current?->namadokter ?: $poli['namadokter'],
                'nomorantrean' => $current?->nomorantrean ?: '-',
                'status' => $current ? $current->status : 'Siap Melayani',
                'ruang' => $poli['ruang'],
                'sisa_antrean' => $antreanPoli->whereIn('status', ['Menunggu', 'Check-In'])->count(),
            ];
        })->values();

        $payload = [
            'last_call' => $lastCall,
            'active_poli' => $activePoli,
            'active_calls' => $activePoli,
            'running_text' => 'Selamat datang di '.config('app.name', 'HAURA MEDICAL').'. Pasien dimohon memperhatikan nomor antrean dan menuju ruang periksa saat dipanggil. Siapkan KTP/Identitas dan Kartu BPJS Kesehatan Anda.',
            'timestamp' => now()->toISOString(),
        ];

        return response()->json(array_merge([
            'success' => true,
            'data' => $payload,
        ], $payload));
    }

    private function resolveMasterPoli(): array
    {
        if (Schema::hasTable('polikliniks') && Schema::hasTable('doctors')) {
            $polis = Poliklinik::where('is_active', true)->with(['doctors' => fn ($q) => $q->where('is_active', true)])->get();
            if ($polis->isNotEmpty()) {
                return $polis->map(fn (Poliklinik $p) => [
                    'kodepoli' => $p->bpjs_code ?: $p->code,
                    'namapoli' => $p->name,
                    'namadokter' => $p->doctors->first()?->name ?? 'Dokter Poliklinik',
                    'ruang' => $p->room_label ?: 'Ruang Poli',
                ])->all();
            }
        }

        return array_map(fn ($p) => [
            'kodepoli' => $p['kdpoli'],
            'namapoli' => $p['nmpoli'],
            'namadokter' => $p['dokter'][0]['namadokter'] ?? 'Dokter Spesialis',
            'ruang' => $p['ruang'],
        ], ApmController::defaultPoliCatalog());
    }
}
