<?php

namespace App\Services;

use App\Models\Antrean;
use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\PatientPortalBooking;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PatientPortalBookingService
{
    public function createBooking(array $data): PatientPortalBooking
    {
        return DB::transaction(function () use ($data) {
            $poliklinik = Poliklinik::query()->where('is_active', true)->findOrFail($data['poliklinik_id']);
            $doctor = Doctor::query()->where('is_active', true)->findOrFail($data['doctor_id']);

            if ((int) $doctor->poliklinik_id !== (int) $poliklinik->id) {
                throw new DomainException('Dokter yang dipilih tidak bertugas di poliklinik tersebut.', 422);
            }

            $bookingDate = Carbon::parse($data['booking_date'])->toDateString();
            $nikHash = hash_hmac('sha256', trim((string) $data['nik']), (string) config('app.key'));

            $duplicate = PatientPortalBooking::query()
                ->where('nik_hash', $nikHash)
                ->where('poliklinik_id', $poliklinik->id)
                ->whereDate('booking_date', $bookingDate)
                ->where('status', 'CONFIRMED')
                ->exists();

            if ($duplicate) {
                throw new DomainException('NIK ini sudah memiliki booking aktif pada poliklinik dan tanggal yang sama.', 422);
            }

            $existingCount = Antrean::query()
                ->where('tanggalperiksa', $bookingDate)
                ->where('kodepoli', $poliklinik->bpjs_code ?: $poliklinik->code)
                ->count();

            if ($doctor->daily_quota > 0 && $existingCount >= $doctor->daily_quota) {
                throw new DomainException('Kuota praktik dokter untuk tanggal tersebut sudah penuh.', 422);
            }

            $nextNumber = $existingCount + 1;
            $poliPrefix = strtoupper($poliklinik->bpjs_code ?: $poliklinik->code);
            $nomorAntrean = sprintf('%s-%03d', $poliPrefix, $nextNumber);
            $bookingCode = 'BK'.now()->format('ymd').strtoupper(Str::random(4));

            $antrean = Antrean::create([
                'kode_booking' => $bookingCode,
                'jenispasien' => $data['insurer_type'] === 'BPJS' ? 'JKN' : 'NON JKN',
                'nomorkartu' => $data['insurer_type'] === 'BPJS' ? ($data['bpjs_no'] ?? null) : null,
                'nik' => $data['nik'],
                'nama_pasien' => $data['patient_name'],
                'nohp' => $data['phone'],
                'kodepoli' => $poliPrefix,
                'namapoli' => $poliklinik->name,
                'kodedokter' => $doctor->bpjs_dpjp_code ?: $doctor->code,
                'namadokter' => $doctor->name,
                'tanggalperiksa' => $bookingDate,
                'jampraktek' => $doctor->practice_schedule ?: '08:00-12:00',
                'jeniskunjungan' => 1,
                'nomorantrean' => $nomorAntrean,
                'angkaantrean' => $nextNumber,
                'estimasidilayani' => (int) (now()->addMinutes(15 * $nextNumber)->getTimestampMs()),
                'status' => 'Menunggu',
                'sumber' => 'Portal Pasien Web',
            ]);

            return PatientPortalBooking::create([
                'booking_code' => $bookingCode,
                'patient_name' => trim((string) $data['patient_name']),
                'nik_hash' => $nikHash,
                'phone' => trim((string) $data['phone']),
                'birth_date' => $data['birth_date'],
                'poliklinik_id' => $poliklinik->id,
                'doctor_id' => $doctor->id,
                'insurer_type' => $data['insurer_type'],
                'bpjs_no' => $data['bpjs_no'] ?? null,
                'booking_date' => $bookingDate,
                'queue_estimate' => $nomorAntrean,
                'status' => 'CONFIRMED',
                'antrean_id' => $antrean->id,
                'notes' => $data['notes'] ?? null,
            ])->fresh(['poliklinik:id,code,name,floor,room_label', 'doctor:id,name,practice_schedule']);
        });
    }

    /**
     * Anti-enumeration lookup: requires BOTH booking_code AND birth_date.
     *
     * @return array<string, mixed>|null
     */
    public function lookupBooking(string $bookingCode, string $birthDate): ?array
    {
        $booking = PatientPortalBooking::query()
            ->with(['poliklinik:id,name,floor,room_label', 'doctor:id,name,practice_schedule', 'antrean:id,status,nomorantrean'])
            ->where('booking_code', strtoupper(trim($bookingCode)))
            ->whereDate('birth_date', Carbon::parse($birthDate)->toDateString())
            ->first();

        if (! $booking) {
            return null;
        }

        return [
            'booking_code' => $booking->booking_code,
            'masked_name' => $this->maskName((string) $booking->patient_name),
            'booking_date' => $booking->booking_date?->format('d M Y'),
            'poliklinik' => $booking->poliklinik?->name,
            'location' => trim(($booking->poliklinik?->floor ?? '').' '.($booking->poliklinik?->room_label ?? '')),
            'doctor' => $booking->doctor?->name,
            'practice_schedule' => $booking->doctor?->practice_schedule,
            'queue_no' => $booking->antrean?->nomorantrean ?? $booking->queue_estimate,
            'queue_status' => $booking->antrean?->status ?? $booking->status,
            'insurer_type' => $booking->insurer_type,
        ];
    }

    private function maskName(string $name): string
    {
        $trimmed = trim($name);
        $len = mb_strlen($trimmed);
        if ($len <= 2) {
            return str_repeat('*', $len);
        }

        return mb_substr($trimmed, 0, 1).str_repeat('*', max(2, $len - 2)).mb_substr($trimmed, -1);
    }
}
