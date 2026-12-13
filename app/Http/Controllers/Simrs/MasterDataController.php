<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\Bed;
use App\Models\Simrs\IcdCode;
use App\Models\Simrs\Insurer;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\Room;
use App\Models\Simrs\Supplier;
use App\Models\Simrs\Tariff;
use App\Services\Audit\AuditTrailService;
use App\Services\Simrs\MasterImportService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class MasterDataController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Simrs/MasterData', [
            'polikliniks' => Poliklinik::withCount('doctors')->orderBy('code')->get(),
            'doctors' => Doctor::with('poliklinik:id,name')->orderBy('name')->get(),
            'rooms' => Room::with('beds')->orderBy('code')->get(),
            'tariffs' => Tariff::orderBy('category')->orderBy('code')->get(),
            'insurers' => Insurer::orderBy('code')->get(),
            'suppliers' => Supplier::orderBy('code')->get(),
            'icdCodes' => IcdCode::orderBy('system')->orderBy('code')->limit(200)->get(),
            'stats' => [
                'icd10_count' => IcdCode::where('system', 'ICD-10')->count(),
                'icd9cm_count' => IcdCode::where('system', 'ICD-9-CM')->count(),
                'kfa_count' => Medicine::whereNotNull('kfa_code')->count(),
            ],
        ]);
    }

    public function storePoliklinik(Request $request, AuditTrailService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:polikliniks,code'],
            'bpjs_code' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:120'],
            'floor' => ['nullable', 'string', 'max:40'],
            'room_label' => ['nullable', 'string', 'max:80'],
        ]);

        $poli = Poliklinik::create($validated + ['is_active' => true]);
        AuditTrailService::record('simrs.master.poliklinik_created', 'master_data', Poliklinik::class, $poli->id, null, $validated, null, $request);

        return back()->with('success', "Poliklinik {$poli->name} berhasil ditambahkan.");
    }

    public function storeDoctor(Request $request, AuditTrailService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'poliklinik_id' => ['required', 'exists:polikliniks,id'],
            'code' => ['required', 'string', 'max:40', 'unique:doctors,code'],
            'bpjs_dpjp_code' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:150'],
            'specialization' => ['nullable', 'string', 'max:120'],
            'practice_schedule' => ['nullable', 'string', 'max:80'],
            'daily_quota' => ['nullable', 'integer', 'min:1', 'max:500'],
            'consultation_fee' => ['required', 'numeric', 'min:0'],
        ]);

        $doc = Doctor::create($validated + ['is_active' => true]);
        AuditTrailService::record('simrs.master.doctor_created', 'master_data', Doctor::class, $doc->id, null, ['code' => $doc->code], null, $request);

        return back()->with('success', "Dokter {$doc->name} berhasil ditambahkan.");
    }

    public function storeTariff(Request $request, AuditTrailService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:tariffs,code'],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'in:ADMIN,DOCTOR,ACTION,LAB,RADIOLOGY,ROOM'],
            'icd9cm_code' => ['nullable', 'string', 'max:30'],
            'price' => ['required', 'numeric', 'min:0'],
        ]);

        $tariff = Tariff::create($validated + ['is_active' => true]);
        AuditTrailService::record('simrs.master.tariff_created', 'master_data', Tariff::class, $tariff->id, null, $validated, null, $request);

        return back()->with('success', "Tarif {$tariff->name} berhasil disimpan.");
    }

    public function storeRoom(Request $request, AuditTrailService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:rooms,code'],
            'name' => ['required', 'string', 'max:120'],
            'ward' => ['required', 'string', 'max:80'],
            'care_class' => ['required', 'in:VVIP,VIP,KELAS_1,KELAS_2,KELAS_3,ICU,HCU,IGD'],
            'daily_rate' => ['required', 'numeric', 'min:0'],
            'bed_count' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        $room = DB::transaction(function () use ($validated) {
            $room = Room::create([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'ward' => $validated['ward'],
                'care_class' => $validated['care_class'],
                'daily_rate' => $validated['daily_rate'],
                'is_active' => true,
            ]);

            for ($i = 1; $i <= (int) $validated['bed_count']; $i++) {
                Bed::create([
                    'room_id' => $room->id,
                    'code' => "{$room->code}-B{$i}",
                    'bed_number' => "Bed {$i}",
                    'status' => 'AVAILABLE',
                    'is_active' => true,
                ]);
            }

            return $room;
        });

        AuditTrailService::record('simrs.master.room_created', 'master_data', Room::class, $room->id, null, ['code' => $room->code], null, $request);

        return back()->with('success', "Ruangan {$room->name} beserta {$validated['bed_count']} bed ditambahkan.");
    }

    public function importMaster(Request $request, MasterImportService $importer): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:icd10,icd9cm,kfa'],
            'file' => ['required', 'file', 'max:5120', 'mimes:csv,txt,json'],
        ]);

        try {
            $uploaded = $request->file('file');
            $ext = strtolower((string) $uploaded->getClientOriginalExtension());
            $format = $ext === 'json' ? 'json' : 'csv';
            $content = (string) file_get_contents($uploaded->getRealPath());

            $result = $importer->import($validated['type'], $content, $format, $request->user());

            return back()->with('success', sprintf(
                'Impor %s selesai: %d data baru, %d diperbarui, %d dilewati.',
                strtoupper($result['type']),
                $result['imported'],
                $result['updated'],
                $result['skipped']
            ));
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
