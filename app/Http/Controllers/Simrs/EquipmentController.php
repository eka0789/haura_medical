<?php

namespace App\Http\Controllers\Simrs;

use App\Http\Controllers\Controller;
use App\Models\Simrs\EquipmentMaintenanceLog;
use App\Models\Simrs\MedicalEquipment;
use App\Services\Simrs\EquipmentCalibrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EquipmentController extends Controller
{
    public function index(): Response
    {
        $equipments = MedicalEquipment::query()
            ->withCount('maintenanceLogs')
            ->orderBy('next_calibration_due')
            ->get();

        $logs = EquipmentMaintenanceLog::query()
            ->with(['equipment:id,asset_code,name', 'recorder:id,name'])
            ->latest('id')
            ->limit(30)
            ->get();

        $today = now()->toDateString();
        $dueSoonLimit = now()->addDays(30)->toDateString();

        $total = $equipments->count();
        $overdue = $equipments->filter(fn ($e) => $e->next_calibration_due && $e->next_calibration_due->toDateString() < $today)->count();
        $dueSoon = $equipments->filter(fn ($e) => $e->next_calibration_due && $e->next_calibration_due->toDateString() >= $today && $e->next_calibration_due->toDateString() <= $dueSoonLimit)->count();
        $operational = $equipments->where('status', 'OPERATIONAL')->count();
        $compliancePct = $total > 0 ? (int) round((($total - $overdue) / $total) * 100) : 100;

        return Inertia::render('Simrs/EquipmentCalibration', [
            'equipments' => $equipments,
            'maintenanceLogs' => $logs,
            'summary' => [
                'total' => $total,
                'operational' => $operational,
                'overdue' => $overdue,
                'due_soon' => $dueSoon,
                'compliance_pct' => $compliancePct,
            ],
        ]);
    }

    public function store(Request $request, EquipmentCalibrationService $service): RedirectResponse
    {
        $validated = $request->validate([
            'asset_code' => ['required', 'string', 'max:40', 'unique:medical_equipments,asset_code'],
            'name' => ['required', 'string', 'max:180'],
            'category' => ['required', 'in:DIAGNOSTIC,LIFE_SUPPORT,RADIOLOGY,STERILIZATION,IT_CLINICAL'],
            'brand_model' => ['nullable', 'string', 'max:150'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'location_unit' => ['required', 'string', 'max:120'],
            'risk_level' => ['required', 'in:HIGH,MEDIUM,LOW'],
            'last_calibrated_at' => ['nullable', 'date'],
            'next_calibration_due' => ['nullable', 'date'],
            'calibration_certificate_no' => ['nullable', 'string', 'max:100'],
            'vendor_name' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $eq = $service->registerEquipment($validated, $request->user());

        return back()->with('success', "Alat medis {$eq->asset_code} ({$eq->name}) berhasil didaftarkan ke IPSRS.");
    }

    public function storeMaintenance(Request $request, MedicalEquipment $equipment, EquipmentCalibrationService $service): RedirectResponse
    {
        $validated = $request->validate([
            'maintenance_type' => ['required', 'in:CALIBRATION,PREVENTIVE,CORRECTIVE'],
            'performed_at' => ['required', 'date'],
            'performed_by' => ['required', 'string', 'max:150'],
            'result' => ['required', 'in:PASS,CONDITIONAL,FAIL'],
            'next_due_date' => ['nullable', 'date'],
            'certificate_no' => ['nullable', 'string', 'max:100'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $service->logMaintenance($equipment, $validated, $request->user());

        return back()->with('success', "Catatan pemeliharaan/kalibrasi {$equipment->asset_code} disimpan.");
    }
}
