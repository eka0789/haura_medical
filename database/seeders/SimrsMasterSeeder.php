<?php

namespace Database\Seeders;

use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\Bed;
use App\Models\Simrs\ChartOfAccount;
use App\Models\Simrs\FiscalPeriod;
use App\Models\Simrs\IcdCode;
use App\Models\Simrs\Insurer;
use App\Models\Simrs\Medicine;
use App\Models\Simrs\MedicineBatch;
use App\Models\Simrs\Room;
use App\Models\Simrs\Supplier;
use App\Models\Simrs\Tariff;
use Illuminate\Database\Seeder;

class SimrsMasterSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Polikliniks (selaras kode BPJS Antrol)
        $polis = [
            ['code' => 'INT', 'bpjs_code' => 'INT', 'name' => 'Poliklinik Penyakit Dalam', 'floor' => 'Lantai 1', 'room_label' => 'Ruang 101'],
            ['code' => 'ANA', 'bpjs_code' => 'ANA', 'name' => 'Poliklinik Anak', 'floor' => 'Lantai 1', 'room_label' => 'Ruang 102'],
            ['code' => 'BED', 'bpjs_code' => 'BED', 'name' => 'Poliklinik Bedah Umum', 'floor' => 'Lantai 1', 'room_label' => 'Ruang 103'],
            ['code' => 'OBG', 'bpjs_code' => 'OBG', 'name' => 'Poliklinik Kandungan & Kebidanan', 'floor' => 'Lantai 2', 'room_label' => 'Ruang 201'],
            ['code' => 'MAT', 'bpjs_code' => 'MAT', 'name' => 'Poliklinik Mata', 'floor' => 'Lantai 2', 'room_label' => 'Ruang 202'],
            ['code' => 'GIG', 'bpjs_code' => 'GIG', 'name' => 'Poliklinik Gigi & Mulut', 'floor' => 'Lantai 2', 'room_label' => 'Ruang 203'],
            ['code' => 'IGD', 'bpjs_code' => 'IGD', 'name' => 'Instalasi Gawat Darurat (IGD)', 'floor' => 'Lantai 1', 'room_label' => 'Zone Merah/Kuning'],
        ];

        $poliModels = [];
        foreach ($polis as $p) {
            $poliModels[$p['code']] = Poliklinik::updateOrCreate(['code' => $p['code']], $p + ['is_active' => true]);
        }

        // 2. Doctors
        $doctors = [
            ['code' => 'DR-INT-01', 'bpjs_dpjp_code' => '101', 'poli' => 'INT', 'name' => 'dr. Budi Santoso, Sp.PD', 'specialization' => 'Penyakit Dalam', 'practice_schedule' => '08:00-12:00', 'daily_quota' => 30, 'consultation_fee' => 150000],
            ['code' => 'DR-INT-02', 'bpjs_dpjp_code' => '102', 'poli' => 'INT', 'name' => 'dr. Siti Rahma, Sp.PD', 'specialization' => 'Penyakit Dalam', 'practice_schedule' => '13:00-16:00', 'daily_quota' => 25, 'consultation_fee' => 150000],
            ['code' => 'DR-ANA-01', 'bpjs_dpjp_code' => '201', 'poli' => 'ANA', 'name' => 'dr. Hendra Wijaya, Sp.A', 'specialization' => 'Anak', 'practice_schedule' => '08:30-12:30', 'daily_quota' => 25, 'consultation_fee' => 150000],
            ['code' => 'DR-BED-01', 'bpjs_dpjp_code' => '301', 'poli' => 'BED', 'name' => 'dr. Agus Supriatna, Sp.B', 'specialization' => 'Bedah Umum', 'practice_schedule' => '09:00-13:00', 'daily_quota' => 20, 'consultation_fee' => 175000],
            ['code' => 'DR-OBG-01', 'bpjs_dpjp_code' => '401', 'poli' => 'OBG', 'name' => 'dr. Maya Farida, Sp.OG', 'specialization' => 'Obstetri & Ginekologi', 'practice_schedule' => '08:00-11:30', 'daily_quota' => 20, 'consultation_fee' => 175000],
            ['code' => 'DR-IGD-01', 'bpjs_dpjp_code' => '901', 'poli' => 'IGD', 'name' => 'dr. Reza Kurniawan', 'specialization' => 'Dokter Jaga IGD', 'practice_schedule' => '00:00-23:59', 'daily_quota' => 200, 'consultation_fee' => 125000],
        ];

        foreach ($doctors as $d) {
            $poliId = $poliModels[$d['poli']]->id;
            unset($d['poli']);
            Doctor::updateOrCreate(['code' => $d['code']], $d + ['poliklinik_id' => $poliId, 'is_active' => true]);
        }

        // 3. Rooms & Beds
        $rooms = [
            ['code' => 'RM-VIP-1', 'name' => 'Kamar Anggrek VIP 1', 'ward' => 'Anggrek', 'care_class' => 'VIP', 'floor' => 'Lantai 3', 'daily_rate' => 850000, 'beds' => ['VIP-1A']],
            ['code' => 'RM-K1-1', 'name' => 'Kamar Melati Kelas 1', 'ward' => 'Melati', 'care_class' => 'KELAS_1', 'floor' => 'Lantai 3', 'daily_rate' => 500000, 'beds' => ['K1-1A', 'K1-1B']],
            ['code' => 'RM-K2-1', 'name' => 'Kamar Mawar Kelas 2', 'ward' => 'Mawar', 'care_class' => 'KELAS_2', 'floor' => 'Lantai 2', 'daily_rate' => 300000, 'beds' => ['K2-1A', 'K2-1B', 'K2-1C']],
            ['code' => 'RM-ICU-1', 'name' => 'Ruang ICU Sentral', 'ward' => 'ICU', 'care_class' => 'ICU', 'floor' => 'Lantai 2', 'daily_rate' => 1500000, 'beds' => ['ICU-01', 'ICU-02']],
        ];

        foreach ($rooms as $roomData) {
            $beds = $roomData['beds'];
            unset($roomData['beds']);
            $room = Room::updateOrCreate(['code' => $roomData['code']], $roomData + ['is_active' => true]);
            foreach ($beds as $idx => $bedCode) {
                Bed::firstOrCreate(
                    ['code' => $bedCode],
                    [
                        'room_id' => $room->id,
                        'bed_number' => 'Bed '.($idx + 1),
                        'status' => 'AVAILABLE',
                        'is_active' => true,
                    ]
                );
            }
        }

        // 4. Tariffs
        $tariffs = [
            ['code' => 'ADM-RAJAL', 'name' => 'Administrasi Pendaftaran Rawat Jalan', 'category' => 'ADMIN', 'price' => 25000],
            ['code' => 'ADM-IGD', 'name' => 'Administrasi Pendaftaran IGD', 'category' => 'ADMIN', 'price' => 50000],
            ['code' => 'ACT-EKG', 'name' => 'Pemeriksaan EKG 12 Lead', 'category' => 'ACTION', 'icd9cm_code' => '89.52', 'price' => 120000],
            ['code' => 'ACT-NEBU', 'name' => 'Tindakan Nebulisasi', 'category' => 'ACTION', 'icd9cm_code' => '93.94', 'price' => 85000],
            ['code' => 'ACT-HECTING', 'name' => 'Jahit Luka (Hecting < 5cm)', 'category' => 'ACTION', 'icd9cm_code' => '86.59', 'price' => 180000],
            ['code' => 'LAB-DARAH', 'name' => 'Pemeriksaan Darah Lengkap', 'category' => 'LAB', 'price' => 95000],
            ['code' => 'RAD-THORAX', 'name' => 'Foto Rontgen Thorax PA', 'category' => 'RADIOLOGY', 'price' => 175000],
        ];
        foreach ($tariffs as $t) {
            Tariff::updateOrCreate(['code' => $t['code']], $t + ['is_active' => true]);
        }

        // 5. Insurers & Suppliers
        $insurers = [
            ['code' => 'UMUM', 'name' => 'Pasien Umum / Tunai', 'type' => 'SELF_PAY', 'bpjs_payer_code' => null],
            ['code' => 'BPJS', 'name' => 'BPJS Kesehatan JKN', 'type' => 'BPJS', 'bpjs_payer_code' => '00003'],
            ['code' => 'ASURANSI', 'name' => 'Asuransi Kesehatan Swasta / Perusahaan', 'type' => 'PRIVATE_INSURANCE', 'bpjs_payer_code' => null],
        ];
        foreach ($insurers as $ins) {
            Insurer::updateOrCreate(['code' => $ins['code']], $ins + ['is_active' => true]);
        }

        $supplier = Supplier::updateOrCreate(
            ['code' => 'SUP-KF-01'],
            ['name' => 'PT Kimia Farma Trading & Distribution', 'phone' => '021-5550101', 'email' => 'order@kftd.local', 'is_active' => true]
        );
        Supplier::updateOrCreate(
            ['code' => 'SUP-ENSEVAL'],
            ['name' => 'PT Enseval Putera Megatrading', 'phone' => '021-5550202', 'email' => 'dist@enseval.local', 'is_active' => true]
        );

        // 6. Common ICD-10 & ICD-9-CM
        $icds = [
            ['system' => 'ICD-10', 'code' => 'J06.9', 'description' => 'Acute upper respiratory infection, unspecified', 'description_id' => 'ISPA Akut'],
            ['system' => 'ICD-10', 'code' => 'I10', 'description' => 'Essential (primary) hypertension', 'description_id' => 'Hipertensi Esensial'],
            ['system' => 'ICD-10', 'code' => 'E11.9', 'description' => 'Type 2 diabetes mellitus without complications', 'description_id' => 'Diabetes Melitus Tipe 2'],
            ['system' => 'ICD-10', 'code' => 'A09', 'description' => 'Infectious gastroenteritis and colitis, unspecified', 'description_id' => 'Gastroenteritis Akut'],
            ['system' => 'ICD-10', 'code' => 'K29.7', 'description' => 'Gastritis, unspecified', 'description_id' => 'Gastritis'],
            ['system' => 'ICD-9-CM', 'code' => '89.52', 'description' => 'Electrocardiogram', 'description_id' => 'Elektrokardiogram (EKG)'],
            ['system' => 'ICD-9-CM', 'code' => '93.94', 'description' => 'Respiratory medication administered by nebulizer', 'description_id' => 'Terapi Nebulisasi'],
            ['system' => 'ICD-9-CM', 'code' => '86.59', 'description' => 'Closure of skin and subcutaneous tissue of other sites', 'description_id' => 'Penjahitan Luka (Hecting)'],
        ];
        foreach ($icds as $icd) {
            IcdCode::updateOrCreate(['system' => $icd['system'], 'code' => $icd['code']], $icd + ['is_active' => true]);
        }

        // 7. Medicines + FEFO Batches
        $medicines = [
            ['code' => 'OBT-PCT500', 'kfa_code' => '93001001', 'name' => 'Paracetamol 500 mg Tablet', 'unit' => 'TABLET', 'allergen_tags' => [], 'min_stock' => 100, 'cost_price' => 350, 'sell_price' => 1000, 'batches' => [
                ['batch_no' => 'PCT-26A', 'expired_date' => now()->addMonths(4)->toDateString(), 'stock_qty' => 250],
                ['batch_no' => 'PCT-27B', 'expired_date' => now()->addMonths(16)->toDateString(), 'stock_qty' => 500],
            ]],
            ['code' => 'OBT-AMX500', 'kfa_code' => '93001002', 'name' => 'Amoxicillin 500 mg Kaplet', 'unit' => 'KAPLET', 'allergen_tags' => ['penicillin', 'betalaktam', 'amoxicillin'], 'min_stock' => 50, 'cost_price' => 800, 'sell_price' => 2000, 'batches' => [
                ['batch_no' => 'AMX-26A', 'expired_date' => now()->addMonths(6)->toDateString(), 'stock_qty' => 150],
            ]],
            ['code' => 'OBT-AML05', 'kfa_code' => '93001003', 'name' => 'Amlodipine 5 mg Tablet', 'unit' => 'TABLET', 'allergen_tags' => ['ccb'], 'min_stock' => 50, 'cost_price' => 450, 'sell_price' => 1200, 'batches' => [
                ['batch_no' => 'AML-26A', 'expired_date' => now()->addDays(45)->toDateString(), 'stock_qty' => 80],
            ]],
            ['code' => 'OBT-OMZ20', 'kfa_code' => '93001004', 'name' => 'Omeprazole 20 mg Kapsul', 'unit' => 'KAPSUL', 'allergen_tags' => ['ppi'], 'min_stock' => 40, 'cost_price' => 900, 'sell_price' => 2500, 'batches' => [
                ['batch_no' => 'OMZ-26A', 'expired_date' => now()->addMonths(10)->toDateString(), 'stock_qty' => 30], // below min_stock for low-stock alert visibility
            ]],
        ];

        foreach ($medicines as $medData) {
            $batches = $medData['batches'];
            unset($medData['batches']);
            $med = Medicine::updateOrCreate(['code' => $medData['code']], $medData + ['category' => 'OBAT', 'is_formularium' => true, 'is_active' => true]);
            foreach ($batches as $b) {
                MedicineBatch::firstOrCreate(
                    ['medicine_id' => $med->id, 'batch_no' => $b['batch_no'], 'warehouse' => 'DEPO_FARMASI'],
                    [
                        'supplier_id' => $supplier->id,
                        'expired_date' => $b['expired_date'],
                        'stock_qty' => $b['stock_qty'],
                        'cost_price' => $med->cost_price,
                    ]
                );
            }
        }

        // 8. Chart of Accounts (COA)
        $accounts = [
            ['code' => '1101', 'name' => 'Kas Tunai Rumah Sakit', 'type' => 'ASSET', 'normal_balance' => 'DEBIT'],
            ['code' => '1102', 'name' => 'Bank Operasional RS', 'type' => 'ASSET', 'normal_balance' => 'DEBIT'],
            ['code' => '1103', 'name' => 'Piutang Pasien & BPJS Kesehatan', 'type' => 'ASSET', 'normal_balance' => 'DEBIT'],
            ['code' => '1104', 'name' => 'Persediaan Obat & Alkes Farmasi', 'type' => 'ASSET', 'normal_balance' => 'DEBIT'],
            ['code' => '2101', 'name' => 'Deposit / Uang Muka Pasien', 'type' => 'LIABILITY', 'normal_balance' => 'CREDIT'],
            ['code' => '2102', 'name' => 'Hutang Dagang Supplier Farmasi', 'type' => 'LIABILITY', 'normal_balance' => 'CREDIT'],
            ['code' => '3101', 'name' => 'Modal / Ekuitas Rumah Sakit', 'type' => 'EQUITY', 'normal_balance' => 'CREDIT'],
            ['code' => '4101', 'name' => 'Pendapatan Jasa Pelayanan Medis & Rawat', 'type' => 'REVENUE', 'normal_balance' => 'CREDIT'],
            ['code' => '4102', 'name' => 'Pendapatan Penjualan Obat Farmasi', 'type' => 'REVENUE', 'normal_balance' => 'CREDIT'],
            ['code' => '5101', 'name' => 'Harga Pokok Penjualan (HPP) Obat', 'type' => 'EXPENSE', 'normal_balance' => 'DEBIT'],
            ['code' => '5201', 'name' => 'Beban Operasional & Administrasi RS', 'type' => 'EXPENSE', 'normal_balance' => 'DEBIT'],
        ];
        foreach ($accounts as $coa) {
            ChartOfAccount::updateOrCreate(['code' => $coa['code']], $coa + ['is_active' => true]);
        }

        // 9. Current Month Fiscal Period (OPEN)
        $now = now();
        FiscalPeriod::firstOrCreate(
            ['period_code' => $now->format('Y-m')],
            [
                'start_date' => $now->copy()->startOfMonth()->toDateString(),
                'end_date' => $now->copy()->endOfMonth()->toDateString(),
                'status' => 'OPEN',
            ]
        );
    }
}
