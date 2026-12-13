<?php

namespace App\Http\Controllers\Api\Antrol;

use App\Http\Controllers\Api\Apm\ApmController;
use App\Http\Controllers\Controller;
use App\Models\Antrean;
use App\Models\Doctor;
use App\Models\Poliklinik;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class AntreanRsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tanggal = $request->query('tanggal', Carbon::today()->toDateString());
        $kodePoli = $request->query('kodepoli');

        $query = Antrean::where('tanggalperiksa', $tanggal)
            ->orderBy('angkaantrean', 'asc');

        if ($kodePoli) {
            $query->where('kodepoli', strtoupper((string) $kodePoli));
        }

        return response()->json([
            'success' => true,
            'message' => 'List data Antrean RS',
            'tanggal' => $tanggal,
            'data' => $query->get(),
        ]);
    }

    public function poli(): JsonResponse
    {
        if (Schema::hasTable('polikliniks')) {
            $polis = Poliklinik::where('is_active', true)->orderBy('code')->get(['id', 'code', 'bpjs_code', 'name', 'floor', 'room_label']);
            if ($polis->isNotEmpty()) {
                return response()->json([
                    'success' => true,
                    'message' => 'List data Poli',
                    'data' => $polis,
                ]);
            }
        }

        $fallback = array_map(fn ($p) => [
            'code' => $p['kdpoli'],
            'bpjs_code' => $p['kdpoli'],
            'name' => $p['nmpoli'],
            'room_label' => $p['ruang'],
        ], ApmController::defaultPoliCatalog());

        return response()->json([
            'success' => true,
            'message' => 'List data Poli',
            'data' => $fallback,
        ]);
    }

    public function dokter(): JsonResponse
    {
        if (Schema::hasTable('doctors')) {
            $doctors = Doctor::where('is_active', true)->with('poliklinik:id,code,name')->orderBy('name')->get();
            if ($doctors->isNotEmpty()) {
                return response()->json([
                    'success' => true,
                    'message' => 'List data Dokter',
                    'data' => $doctors,
                ]);
            }
        }

        $doctors = [];
        foreach (ApmController::defaultPoliCatalog() as $p) {
            foreach ($p['dokter'] as $d) {
                $doctors[] = array_merge($d, ['kodepoli' => $p['kdpoli'], 'namapoli' => $p['nmpoli']]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'List data Dokter',
            'data' => $doctors,
        ]);
    }

    public function jadwalDokter(Request $request): JsonResponse
    {
        $tanggal = $request->query('tanggal', Carbon::today()->toDateString());
        $kodePoli = $request->query('kodepoli');

        $catalog = ApmController::defaultPoliCatalog();
        if (Schema::hasTable('polikliniks') && Schema::hasTable('doctors')) {
            $polis = Poliklinik::where('is_active', true)->with(['doctors' => fn ($q) => $q->where('is_active', true)])->get();
            if ($polis->isNotEmpty()) {
                $catalog = $polis->map(fn ($p) => [
                    'kdpoli' => $p->bpjs_code ?: $p->code,
                    'nmpoli' => $p->name,
                    'dokter' => $p->doctors->map(fn ($d) => [
                        'kodedokter' => $d->bpjs_dpjp_code ?: $d->code,
                        'namadokter' => $d->name,
                        'jampraktek' => $d->practice_schedule,
                        'kuota' => $d->daily_quota,
                    ])->values()->all(),
                ])->values()->all();
            }
        }

        if ($kodePoli) {
            $catalog = array_values(array_filter($catalog, fn ($p) => strtoupper($p['kdpoli']) === strtoupper((string) $kodePoli)));
        }

        return response()->json([
            'success' => true,
            'message' => 'List data Jadwal Dokter',
            'tanggal' => $tanggal,
            'data' => $catalog,
        ]);
    }
}
