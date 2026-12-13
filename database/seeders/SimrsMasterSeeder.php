<?php

namespace Database\Seeders;

use App\Models\Doctor;
use App\Models\Poliklinik;
use App\Models\Simrs\Bed;
use App\Models\Simrs\ChartOfAccount;
use App\Models\Simrs\FiscalPeriod;
use App\Models\Simrs\IcdCode;
use App\Models\Simrs\Insurer;
use App\Models\Simrs\MedicalEquipment;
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

        foreach ($doctors as $idx => $d) {
            $poliId = $poliModels[$d['poli']]->id;
            unset($d['poli']);
            Doctor::updateOrCreate(
                ['code' => $d['code']],
                $d + [
                    'poliklinik_id' => $poliId,
                    'str_number' => 'STR-3201000'.($idx + 1),
                    'sip_number' => 'SIP-446/00'.($idx + 1).'/2026',
                    'str_expires_at' => now()->addYears(3)->toDateString(),
                    'sip_expires_at' => $idx === 1 ? now()->addDays(45)->toDateString() : now()->addYears(2)->toDateString(),
                    'service_fee_pct' => 60.00,
                    'is_active' => true,
                ]
            );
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
            ['code' => 'LAB-GDS', 'name' => 'Gula Darah Sewaktu / Puasa', 'category' => 'LAB', 'price' => 45000],
            ['code' => 'LAB-URINALISA', 'name' => 'Urinalisa Lengkap', 'category' => 'LAB', 'price' => 65000],
            ['code' => 'LAB-FUNGSI-HATI', 'name' => 'Panel Fungsi Hati (SGOT/SGPT)', 'category' => 'LAB', 'price' => 145000],
            ['code' => 'LAB-FUNGSI-GINJAL', 'name' => 'Panel Fungsi Ginjal (Ureum/Kreatinin)', 'category' => 'LAB', 'price' => 135000],
            ['code' => 'LAB-ELEKTROLIT', 'name' => 'Elektrolit Darah (Na, K, Cl)', 'category' => 'LAB', 'price' => 165000],
            ['code' => 'RAD-THORAX', 'name' => 'Foto Rontgen Thorax PA', 'category' => 'RADIOLOGY', 'price' => 175000],
            ['code' => 'RAD-USG-ABD', 'name' => 'USG Abdomen Lengkap', 'category' => 'RADIOLOGY', 'price' => 350000],
            ['code' => 'RAD-CT-KEPALA', 'name' => 'CT Scan Kepala Non-Kontras', 'category' => 'RADIOLOGY', 'price' => 950000],
            ['code' => 'RAD-BNO-IVP', 'name' => 'Foto Polos Abdomen (BNO)', 'category' => 'RADIOLOGY', 'price' => 190000],
            ['code' => 'IBS-APPENDEKTOMI', 'name' => 'Operasi Apendektomi (IBS)', 'category' => 'ACTION', 'icd9cm_code' => '47.09', 'price' => 4500000],
            ['code' => 'IBS-SC', 'name' => 'Operasi Sectio Caesarea (IBS)', 'category' => 'ACTION', 'icd9cm_code' => '74.1', 'price' => 7500000],
            ['code' => 'VK-NORMAL', 'name' => 'Pertolongan Persalinan Normal (VK/PONEK)', 'category' => 'ACTION', 'price' => 2200000],
            ['code' => 'HD-SESI', 'name' => 'Sesi Hemodialisa Reguler (HD)', 'category' => 'ACTION', 'price' => 1150000],
            ['code' => 'REHAB-FISIO', 'name' => 'Fisioterapi & Rehabilitasi Medik', 'category' => 'ACTION', 'price' => 175000],
            ['code' => 'BDRS-PRC', 'name' => 'Crossmatch & Kantong Darah PRC (BDRS)', 'category' => 'ACTION', 'price' => 420000],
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

        // 6. Common ICD-10 & ICD-9-CM (Katalog Standar RS Umum)
        $icds = [
            ['system' => 'ICD-10', 'code' => 'J06.9', 'description' => 'Acute upper respiratory infection, unspecified', 'description_id' => 'ISPA Akut'],
            ['system' => 'ICD-10', 'code' => 'I10', 'description' => 'Essential (primary) hypertension', 'description_id' => 'Hipertensi Esensial'],
            ['system' => 'ICD-10', 'code' => 'E11.9', 'description' => 'Type 2 diabetes mellitus without complications', 'description_id' => 'Diabetes Melitus Tipe 2'],
            ['system' => 'ICD-10', 'code' => 'A09', 'description' => 'Infectious gastroenteritis and colitis, unspecified', 'description_id' => 'Gastroenteritis Akut'],
            ['system' => 'ICD-10', 'code' => 'K29.7', 'description' => 'Gastritis, unspecified', 'description_id' => 'Gastritis'],
            ['system' => 'ICD-10', 'code' => 'A01.0', 'description' => 'Typhoid fever', 'description_id' => 'Demam Tifoid'],
            ['system' => 'ICD-10', 'code' => 'A91', 'description' => 'Dengue hemorrhagic fever', 'description_id' => 'Demam Berdarah Dengue (DBD)'],
            ['system' => 'ICD-10', 'code' => 'J18.9', 'description' => 'Pneumonia, unspecified organism', 'description_id' => 'Pneumonia'],
            ['system' => 'ICD-10', 'code' => 'J45.9', 'description' => 'Asthma, unspecified', 'description_id' => 'Asma Bronkial'],
            ['system' => 'ICD-10', 'code' => 'N39.0', 'description' => 'Urinary tract infection, site not specified', 'description_id' => 'Infeksi Saluran Kemih (ISK)'],
            ['system' => 'ICD-10', 'code' => 'K30', 'description' => 'Functional dyspepsia', 'description_id' => 'Dispepsia Fungsional'],
            ['system' => 'ICD-10', 'code' => 'K35.8', 'description' => 'Other and unspecified acute appendicitis', 'description_id' => 'Apendisitis Akut'],
            ['system' => 'ICD-10', 'code' => 'I21.9', 'description' => 'Acute myocardial infarction, unspecified', 'description_id' => 'Infark Miokard Akut (IMA)'],
            ['system' => 'ICD-10', 'code' => 'I50.9', 'description' => 'Heart failure, unspecified', 'description_id' => 'Gagal Jantung'],
            ['system' => 'ICD-10', 'code' => 'I63.9', 'description' => 'Cerebral infarction, unspecified', 'description_id' => 'Stroke Iskemik'],
            ['system' => 'ICD-10', 'code' => 'N18.9', 'description' => 'Chronic kidney disease, unspecified', 'description_id' => 'Penyakit Ginjal Kronik (PGK)'],
            ['system' => 'ICD-10', 'code' => 'R50.9', 'description' => 'Fever, unspecified', 'description_id' => 'Demam Tidak Spesifik'],
            ['system' => 'ICD-10', 'code' => 'R51', 'description' => 'Headache', 'description_id' => 'Sefalgia / Sakit Kepala'],
            ['system' => 'ICD-10', 'code' => 'H10.9', 'description' => 'Unspecified conjunctivitis', 'description_id' => 'Konjungtivitis'],
            ['system' => 'ICD-10', 'code' => 'H66.9', 'description' => 'Otitis media, unspecified', 'description_id' => 'Otitis Media'],
            ['system' => 'ICD-10', 'code' => 'L20.9', 'description' => 'Atopic dermatitis, unspecified', 'description_id' => 'Dermatitis Atopik'],
            ['system' => 'ICD-10', 'code' => 'M54.5', 'description' => 'Low back pain', 'description_id' => 'Nyeri Punggung Bawah (LBP)'],
            ['system' => 'ICD-10', 'code' => 'O80', 'description' => 'Encounter for full-term uncomplicated delivery', 'description_id' => 'Persalinan Normal Tunggal'],
            ['system' => 'ICD-10', 'code' => 'O82', 'description' => 'Encounter for cesarean delivery without indication', 'description_id' => 'Persalinan Sectio Caesarea'],
            ['system' => 'ICD-10', 'code' => 'S06.0', 'description' => 'Concussion', 'description_id' => 'Cedera Kepala Ringan'],
            ['system' => 'ICD-10', 'code' => 'T14.9', 'description' => 'Injury, unspecified', 'description_id' => 'Trauma / Cedera Umum'],
            ['system' => 'ICD-10', 'code' => 'Z00.0', 'description' => 'Encounter for general adult medical examination', 'description_id' => 'Pemeriksaan Kesehatan Umum'],
            ['system' => 'ICD-10', 'code' => 'B18.2', 'description' => 'Chronic viral hepatitis C', 'description_id' => 'Hepatitis C Kronis'],
            ['system' => 'ICD-10', 'code' => 'A15.0', 'description' => 'Tuberculosis of lung', 'description_id' => 'Tuberkulosis Paru (TB)'],
            ['system' => 'ICD-10', 'code' => 'D64.9', 'description' => 'Anemia, unspecified', 'description_id' => 'Anemia'],
            ['system' => 'ICD-9-CM', 'code' => '89.52', 'description' => 'Electrocardiogram', 'description_id' => 'Elektrokardiogram (EKG)'],
            ['system' => 'ICD-9-CM', 'code' => '93.94', 'description' => 'Respiratory medication administered by nebulizer', 'description_id' => 'Terapi Nebulisasi'],
            ['system' => 'ICD-9-CM', 'code' => '86.59', 'description' => 'Closure of skin and subcutaneous tissue of other sites', 'description_id' => 'Penjahitan Luka (Hecting)'],
            ['system' => 'ICD-9-CM', 'code' => '87.44', 'description' => 'Routine chest x-ray, so described', 'description_id' => 'Foto Rontgen Thorax'],
            ['system' => 'ICD-9-CM', 'code' => '88.76', 'description' => 'Diagnostic ultrasound of abdomen and retroperitoneum', 'description_id' => 'USG Abdomen'],
            ['system' => 'ICD-9-CM', 'code' => '87.03', 'description' => 'Computerized axial tomography of head', 'description_id' => 'CT Scan Kepala'],
            ['system' => 'ICD-9-CM', 'code' => '90.59', 'description' => 'Microscopic examination of blood, other', 'description_id' => 'Pemeriksaan Darah Laboratorium'],
            ['system' => 'ICD-9-CM', 'code' => '91.39', 'description' => 'Microscopic examination of urine, other', 'description_id' => 'Pemeriksaan Urinalisa'],
            ['system' => 'ICD-9-CM', 'code' => '99.18', 'description' => 'Injection or infusion of electrolytes', 'description_id' => 'Pemasangan Infus / Cairan IV'],
            ['system' => 'ICD-9-CM', 'code' => '93.96', 'description' => 'Other oxygen enrichment', 'description_id' => 'Terapi Oksigen'],
            ['system' => 'ICD-9-CM', 'code' => '57.94', 'description' => 'Insertion of indwelling urinary catheter', 'description_id' => 'Pemasangan Kateter Urine'],
            ['system' => 'ICD-9-CM', 'code' => '47.09', 'description' => 'Other appendectomy', 'description_id' => 'Apendektomi'],
            ['system' => 'ICD-9-CM', 'code' => '74.1', 'description' => 'Low cervical cesarean section', 'description_id' => 'Operasi Sectio Caesarea'],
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
            ['code' => 'OBT-MET500', 'kfa_code' => '93001005', 'name' => 'Metformin 500 mg Tablet', 'unit' => 'TABLET', 'allergen_tags' => ['biguanide'], 'min_stock' => 80, 'cost_price' => 300, 'sell_price' => 900, 'batches' => [
                ['batch_no' => 'MET-26A', 'expired_date' => now()->addMonths(12)->toDateString(), 'stock_qty' => 300],
            ]],
            ['code' => 'OBT-CEF1000', 'kfa_code' => '93001006', 'name' => 'Ceftriaxone 1 g Serbuk Injeksi', 'unit' => 'VIAL', 'allergen_tags' => ['cephalosporin', 'betalaktam'], 'min_stock' => 20, 'cost_price' => 11000, 'sell_price' => 25000, 'batches' => [
                ['batch_no' => 'CEF-26A', 'expired_date' => now()->addMonths(14)->toDateString(), 'stock_qty' => 60],
            ]],
            ['code' => 'OBT-CET10', 'kfa_code' => '93001007', 'name' => 'Cetirizine 10 mg Tablet', 'unit' => 'TABLET', 'allergen_tags' => [], 'min_stock' => 60, 'cost_price' => 250, 'sell_price' => 800, 'batches' => [
                ['batch_no' => 'CET-26A', 'expired_date' => now()->addMonths(12)->toDateString(), 'stock_qty' => 200],
            ]],
            ['code' => 'OBT-OND4', 'kfa_code' => '93001008', 'name' => 'Ondansetron 4 mg/2 mL Injeksi', 'unit' => 'AMPUL', 'allergen_tags' => [], 'min_stock' => 25, 'cost_price' => 4500, 'sell_price' => 12000, 'batches' => [
                ['batch_no' => 'OND-26A', 'expired_date' => now()->addMonths(9)->toDateString(), 'stock_qty' => 50],
            ]],
            ['code' => 'OBT-RL500', 'kfa_code' => '93001009', 'name' => 'Ringer Laktat 500 mL Infus', 'unit' => 'BOTOL', 'allergen_tags' => [], 'min_stock' => 40, 'cost_price' => 8500, 'sell_price' => 18000, 'batches' => [
                ['batch_no' => 'RL-26A', 'expired_date' => now()->addMonths(18)->toDateString(), 'stock_qty' => 120],
            ]],
            ['code' => 'OBT-NACL09', 'kfa_code' => '93001010', 'name' => 'NaCl 0.9% 500 mL Infus', 'unit' => 'BOTOL', 'allergen_tags' => [], 'min_stock' => 40, 'cost_price' => 7500, 'sell_price' => 16000, 'batches' => [
                ['batch_no' => 'NACL-26A', 'expired_date' => now()->addMonths(18)->toDateString(), 'stock_qty' => 120],
            ]],
            ['code' => 'OBT-IBUP400', 'kfa_code' => '93001011', 'name' => 'Ibuprofen 400 mg Tablet', 'unit' => 'TABLET', 'therapeutic_class' => 'NSAID', 'allergen_tags' => ['nsaid', 'ibuprofen'], 'min_stock' => 50, 'cost_price' => 450, 'sell_price' => 1200, 'batches' => [
                ['batch_no' => 'IBU-26A', 'expired_date' => now()->addMonths(12)->toDateString(), 'stock_qty' => 200],
            ]],
            ['code' => 'OBT-CAPTO25', 'kfa_code' => '93001012', 'name' => 'Captopril 25 mg Tablet', 'unit' => 'TABLET', 'therapeutic_class' => 'ACE_INHIBITOR', 'is_lasa' => true, 'allergen_tags' => ['acei'], 'min_stock' => 40, 'cost_price' => 350, 'sell_price' => 1000, 'batches' => [
                ['batch_no' => 'CAP-26A', 'expired_date' => now()->addMonths(12)->toDateString(), 'stock_qty' => 160],
            ]],
            ['code' => 'OBT-WARF2', 'kfa_code' => '93001013', 'name' => 'Warfarin 2 mg Tablet', 'unit' => 'TABLET', 'therapeutic_class' => 'ANTICOAGULANT', 'is_high_alert' => true, 'allergen_tags' => ['warfarin'], 'min_stock' => 20, 'cost_price' => 1800, 'sell_price' => 4500, 'batches' => [
                ['batch_no' => 'WAR-26A', 'expired_date' => now()->addMonths(10)->toDateString(), 'stock_qty' => 80],
            ]],
            ['code' => 'OBT-MORF10', 'kfa_code' => '93001014', 'name' => 'Morphine 10 mg/mL Injeksi', 'unit' => 'AMPUL', 'category' => 'NARKOTIKA', 'therapeutic_class' => 'OPIOID', 'is_high_alert' => true, 'is_narcotic' => true, 'allergen_tags' => ['opioid'], 'min_stock' => 10, 'cost_price' => 28000, 'sell_price' => 60000, 'batches' => [
                ['batch_no' => 'MOR-26A', 'expired_date' => now()->addMonths(12)->toDateString(), 'stock_qty' => 30],
            ]],
        ];

        foreach ($medicines as $medData) {
            $batches = $medData['batches'];
            unset($medData['batches']);
            $med = Medicine::updateOrCreate(['code' => $medData['code']], $medData + [
                'category' => $medData['category'] ?? 'OBAT',
                'is_formularium' => true,
                'is_active' => true,
            ]);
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

        // 10. Medical Equipment Registry (IPSRS / Kalibrasi MFK)
        $equipments = [
            [
                'asset_code' => 'ALK-RAD-001',
                'name' => 'CT Scan Multi-Slice 64',
                'category' => 'RADIOLOGY',
                'brand_model' => 'Siemens Somatom Go',
                'serial_number' => 'SN-CT-202501',
                'location_unit' => 'Instalasi Radiologi',
                'risk_level' => 'HIGH',
                'status' => 'OPERATIONAL',
                'last_calibrated_at' => $now->copy()->subMonths(6)->toDateString(),
                'next_calibration_due' => $now->copy()->addMonths(6)->toDateString(),
                'calibration_certificate_no' => 'BPF-CAL-2026-011',
                'vendor_name' => 'PT Kalibrasi Medika Nusantara',
            ],
            [
                'asset_code' => 'ALK-LAB-001',
                'name' => 'Hematology Analyzer 5-Part',
                'category' => 'DIAGNOSTIC',
                'brand_model' => 'Sysmex XN-1000',
                'serial_number' => 'SN-HEM-88412',
                'location_unit' => 'Laboratorium Patologi Klinik',
                'risk_level' => 'HIGH',
                'status' => 'OPERATIONAL',
                'last_calibrated_at' => $now->copy()->subMonths(11)->toDateString(),
                'next_calibration_due' => $now->copy()->addDays(15)->toDateString(),
                'calibration_certificate_no' => 'BPF-CAL-2026-024',
                'vendor_name' => 'PT Labindo Presisi',
            ],
            [
                'asset_code' => 'ALK-IGD-001',
                'name' => 'Defibrillator Biphasic Monitor',
                'category' => 'LIFE_SUPPORT',
                'brand_model' => 'Mindray BeneHeart D6',
                'serial_number' => 'SN-DEF-44109',
                'location_unit' => 'IGD Zona Merah',
                'risk_level' => 'HIGH',
                'status' => 'OPERATIONAL',
                'last_calibrated_at' => $now->copy()->subMonths(4)->toDateString(),
                'next_calibration_due' => $now->copy()->addMonths(8)->toDateString(),
                'calibration_certificate_no' => 'BPF-CAL-2026-039',
                'vendor_name' => 'PT Kalibrasi Medika Nusantara',
            ],
            [
                'asset_code' => 'ALK-ICU-001',
                'name' => 'ICU Mechanical Ventilator',
                'category' => 'LIFE_SUPPORT',
                'brand_model' => 'Drager Evita V600',
                'serial_number' => 'SN-VEN-90123',
                'location_unit' => 'Ruang ICU Sentral',
                'risk_level' => 'HIGH',
                'status' => 'OPERATIONAL',
                'last_calibrated_at' => $now->copy()->subMonths(5)->toDateString(),
                'next_calibration_due' => $now->copy()->addMonths(7)->toDateString(),
                'calibration_certificate_no' => 'BPF-CAL-2026-042',
                'vendor_name' => 'PT Drager Medika',
            ],
            [
                'asset_code' => 'ALK-USG-001',
                'name' => 'USG 4D Doppler Abdomen & OBG',
                'category' => 'DIAGNOSTIC',
                'brand_model' => 'GE Voluson S10',
                'serial_number' => 'SN-USG-33120',
                'location_unit' => 'Poliklinik Kandungan & Radiologi',
                'risk_level' => 'MEDIUM',
                'status' => 'OPERATIONAL',
                'last_calibrated_at' => $now->copy()->subMonths(3)->toDateString(),
                'next_calibration_due' => $now->copy()->addMonths(9)->toDateString(),
                'calibration_certificate_no' => 'BPF-CAL-2026-055',
                'vendor_name' => 'PT Medtech Calibration',
            ],
            [
                'asset_code' => 'ALK-CSSD-001',
                'name' => 'Autoclave Steam Sterilizer 250L',
                'category' => 'STERILIZATION',
                'brand_model' => 'Getinge HS66',
                'serial_number' => 'SN-AUT-77310',
                'location_unit' => 'Unit CSSD Sentral',
                'risk_level' => 'MEDIUM',
                'status' => 'CALIBRATION_DUE',
                'last_calibrated_at' => $now->copy()->subMonths(13)->toDateString(),
                'next_calibration_due' => $now->copy()->subDays(5)->toDateString(),
                'calibration_certificate_no' => 'BPF-CAL-2025-199',
                'vendor_name' => 'PT Medtech Calibration',
            ],
        ];
        foreach ($equipments as $eq) {
            MedicalEquipment::updateOrCreate(['asset_code' => $eq['asset_code']], $eq);
        }
    }
}
