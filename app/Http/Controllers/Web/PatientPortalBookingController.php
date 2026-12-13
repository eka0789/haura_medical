<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\PatientPortalBookingService;
use App\Services\PublicPortalService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PatientPortalBookingController extends Controller
{
    public function index(PublicPortalService $portalService): Response
    {
        $portal = $portalService->getPortalData();

        return Inertia::render('Portal/OnlineBooking', [
            'polikliniks' => $portal['polikliniks'],
            'doctors' => $portal['doctors'],
            'insurers' => $portal['insurers'],
            'todayDate' => now()->toDateString(),
        ]);
    }

    public function store(Request $request, PatientPortalBookingService $service): JsonResponse
    {
        $validated = $request->validate([
            'patient_name' => ['required', 'string', 'min:3', 'max:120'],
            'nik' => ['required', 'digits:16'],
            'phone' => ['required', 'string', 'min:8', 'max:20'],
            'birth_date' => ['required', 'date', 'before:today'],
            'poliklinik_id' => ['required', 'exists:polikliniks,id'],
            'doctor_id' => ['required', 'exists:doctors,id'],
            'insurer_type' => ['required', 'in:BPJS,UMUM,ASURANSI'],
            'bpjs_no' => ['nullable', 'required_if:insurer_type,BPJS', 'string', 'min:10', 'max:20'],
            'booking_date' => ['required', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $booking = $service->createBooking($validated);

            return response()->json([
                'success' => true,
                'booking' => [
                    'booking_code' => $booking->booking_code,
                    'queue_no' => $booking->queue_estimate,
                    'booking_date' => $booking->booking_date?->format('d M Y'),
                    'poliklinik' => $booking->poliklinik?->name,
                    'doctor' => $booking->doctor?->name,
                    'practice_schedule' => $booking->doctor?->practice_schedule,
                    'status' => $booking->status,
                ],
            ], 201);
        } catch (DomainException $e) {
            $status = in_array((int) $e->getCode(), [400, 403, 404, 409, 422], true) ? (int) $e->getCode() : 422;

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $status);
        }
    }

    public function check(Request $request, PatientPortalBookingService $service): JsonResponse
    {
        $validated = $request->validate([
            'booking_code' => ['required', 'string', 'max:32'],
            'birth_date' => ['required', 'date'],
        ]);

        $result = $service->lookupBooking($validated['booking_code'], $validated['birth_date']);
        if (! $result) {
            return response()->json([
                'success' => false,
                'message' => 'Kode booking atau tanggal lahir tidak cocok.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'booking' => $result,
        ]);
    }
}
