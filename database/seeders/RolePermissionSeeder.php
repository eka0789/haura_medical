<?php

namespace Database\Seeders;

use App\Models\Antrean;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'dashboard.view',

            'vclaim.view',
            'vclaim.create',
            'vclaim.edit',
            'vclaim.delete',

            'antrean-rs.view',
            'antrean-rs.create',
            'antrean-rs.edit',
            'antrean-rs.delete',

            'apotek.view',
            'apotek.create',
            'apotek.edit',
            'apotek.delete',

            'user-management.view',
            'user-management.create',
            'user-management.edit',
            'user-management.delete',

            // SIMRS Core Hospital Permissions
            'simrs.dashboard.view',
            'simrs.master.view',
            'simrs.master.manage',
            'simrs.registrasi.view',
            'simrs.registrasi.manage',
            'simrs.rme.view',
            'simrs.rme.write',
            'simrs.rme.sign',
            'simrs.rme.addendum',
            'simrs.rme.prescribe',
            'simrs.rawat-inap.view',
            'simrs.rawat-inap.manage',
            'simrs.penunjang.view',
            'simrs.penunjang.order',
            'simrs.penunjang.result',
            'simrs.cppt.view',
            'simrs.cppt.write',
            'simrs.emar.write',
            'simrs.igd.view',
            'simrs.igd.manage',
            'simrs.farmasi.view',
            'simrs.farmasi.dispense',
            'simrs.farmasi.stock',
            'simrs.kasir.view',
            'simrs.kasir.pay',
            'simrs.kasir.void',
            'simrs.akuntansi.view',
            'simrs.akuntansi.journal',
            'simrs.akuntansi.close',
            'simrs.staff.view',
            'simrs.staff.manage',
            'simrs.master.import',
            'simrs.bridging.sync',
            'simrs.audit.view',
            'simrs.bedah.view',
            'simrs.bedah.manage',
            'simrs.casemix.view',
            'simrs.casemix.manage',
            'simrs.unit-khusus.view',
            'simrs.unit-khusus.manage',
            'simrs.mutu.view',
            'simrs.mutu.manage',
            'simrs.sirs.view',
            'simrs.ai.clinical',
            'simrs.ai.management',
            'simrs.safety.view',
            'simrs.safety.manage',
            'simrs.print.clinical',
            'simrs.privacy.manage',
            'simrs.equipment.view',
            'simrs.equipment.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $superadmin = Role::firstOrCreate(['name' => 'superadmin']);
        $adminRs = Role::firstOrCreate(['name' => 'admin_rs']);
        $dokter = Role::firstOrCreate(['name' => 'dokter']);
        $perawat = Role::firstOrCreate(['name' => 'perawat']);
        $bpjs = Role::firstOrCreate(['name' => 'bpjs']);
        $farmasi = Role::firstOrCreate(['name' => 'farmasi']);
        $pendaftaran = Role::firstOrCreate(['name' => 'pendaftaran']);
        $penunjang = Role::firstOrCreate(['name' => 'penunjang']);
        $kasir = Role::firstOrCreate(['name' => 'kasir']);
        $akuntansi = Role::firstOrCreate(['name' => 'akuntansi']);
        $manajemen = Role::firstOrCreate(['name' => 'manajemen']);
        $clientRole = Role::firstOrCreate(['name' => 'client']);
        $demoRole = Role::firstOrCreate(['name' => 'demo']);

        $superadmin->syncPermissions(Permission::all());
        $adminRs->syncPermissions(Permission::all());

        $dokter->syncPermissions([
            'dashboard.view',
            'simrs.dashboard.view',
            'simrs.registrasi.view',
            'simrs.rme.view',
            'simrs.rme.write',
            'simrs.rme.sign',
            'simrs.rme.addendum',
            'simrs.rme.prescribe',
            'simrs.rawat-inap.view',
            'simrs.penunjang.view',
            'simrs.penunjang.order',
            'simrs.cppt.view',
            'simrs.cppt.write',
            'simrs.emar.write',
            'simrs.igd.view',
            'simrs.igd.manage',
            'simrs.bridging.sync',
            'simrs.bedah.view',
            'simrs.bedah.manage',
            'simrs.casemix.view',
            'simrs.unit-khusus.view',
            'simrs.unit-khusus.manage',
            'simrs.mutu.view',
            'simrs.mutu.manage',
            'simrs.ai.clinical',
            'simrs.safety.view',
            'simrs.safety.manage',
            'simrs.print.clinical',
            'antrean-rs.view',
            'antrean-rs.edit',
        ]);

        $perawat->syncPermissions([
            'dashboard.view',
            'simrs.dashboard.view',
            'simrs.registrasi.view',
            'simrs.rme.view',
            'simrs.rme.write',
            'simrs.rawat-inap.view',
            'simrs.rawat-inap.manage',
            'simrs.penunjang.view',
            'simrs.cppt.view',
            'simrs.cppt.write',
            'simrs.emar.write',
            'simrs.igd.view',
            'simrs.igd.manage',
            'simrs.bedah.view',
            'simrs.bedah.manage',
            'simrs.unit-khusus.view',
            'simrs.unit-khusus.manage',
            'simrs.mutu.view',
            'simrs.mutu.manage',
            'simrs.ai.clinical',
            'simrs.safety.view',
            'simrs.safety.manage',
            'simrs.print.clinical',
            'simrs.equipment.view',
            'antrean-rs.view',
            'antrean-rs.edit',
        ]);

        $bpjs->syncPermissions([
            'dashboard.view',
            'vclaim.view',
            'vclaim.create',
            'vclaim.edit',
            'antrean-rs.view',
            'antrean-rs.create',
            'antrean-rs.edit',
            'simrs.registrasi.view',
            'simrs.bridging.sync',
            'simrs.casemix.view',
            'simrs.casemix.manage',
            'simrs.sirs.view',
            'simrs.ai.clinical',
        ]);

        $farmasi->syncPermissions([
            'dashboard.view',
            'simrs.dashboard.view',
            'apotek.view',
            'apotek.create',
            'apotek.edit',
            'simrs.farmasi.view',
            'simrs.farmasi.dispense',
            'simrs.farmasi.stock',
            'simrs.cppt.view',
            'simrs.cppt.write',
            'simrs.mutu.view',
            'simrs.mutu.manage',
            'simrs.ai.clinical',
            'simrs.print.clinical',
        ]);

        $pendaftaran->syncPermissions([
            'dashboard.view',
            'simrs.dashboard.view',
            'antrean-rs.view',
            'antrean-rs.create',
            'antrean-rs.edit',
            'simrs.registrasi.view',
            'simrs.registrasi.manage',
            'simrs.rawat-inap.view',
            'simrs.rawat-inap.manage',
            'simrs.igd.view',
            'simrs.igd.manage',
            'simrs.bridging.sync',
            'simrs.print.clinical',
        ]);

        $penunjang->syncPermissions([
            'dashboard.view',
            'simrs.dashboard.view',
            'simrs.penunjang.view',
            'simrs.penunjang.result',
            'simrs.unit-khusus.view',
            'simrs.unit-khusus.manage',
            'simrs.safety.view',
            'simrs.safety.manage',
            'simrs.print.clinical',
            'simrs.equipment.view',
            'simrs.equipment.manage',
        ]);

        $kasir->syncPermissions([
            'dashboard.view',
            'simrs.dashboard.view',
            'simrs.kasir.view',
            'simrs.kasir.pay',
            'simrs.kasir.void',
        ]);

        $akuntansi->syncPermissions([
            'dashboard.view',
            'simrs.dashboard.view',
            'simrs.akuntansi.view',
            'simrs.akuntansi.journal',
            'simrs.akuntansi.close',
            'simrs.kasir.view',
            'simrs.casemix.view',
            'simrs.sirs.view',
            'simrs.audit.view',
        ]);

        $manajemen->syncPermissions([
            'dashboard.view',
            'simrs.dashboard.view',
            'simrs.master.view',
            'simrs.akuntansi.view',
            'simrs.penunjang.view',
            'simrs.cppt.view',
            'simrs.staff.view',
            'simrs.audit.view',
            'simrs.bedah.view',
            'simrs.casemix.view',
            'simrs.unit-khusus.view',
            'simrs.mutu.view',
            'simrs.sirs.view',
            'simrs.ai.management',
            'simrs.safety.view',
            'simrs.privacy.manage',
            'simrs.equipment.view',
        ]);

        $demoRole->syncPermissions([
            'dashboard.view',
            'vclaim.view',
            'antrean-rs.view',
        ]);

        $clientRole->syncPermissions([
            'dashboard.view',
        ]);

        $initialAdminPassword = app()->isProduction()
            ? ((string) env('ADMIN_INITIAL_PASSWORD', '') ?: Str::password(20))
            : 'password';

        $user = User::firstOrCreate(
            ['email' => 'admin@simrs.local'],
            [
                'name' => 'Super Admin',
                'password' => bcrypt($initialAdminPassword),
            ]
        );
        $user->assignRole('superadmin');

        if (! app()->isProduction()) {
            $demoUser = User::firstOrCreate(
                ['email' => 'demo@simrs.local'],
                [
                    'name' => 'Pengguna Uji Coba (Demo 50 Req/Hari)',
                    'password' => bcrypt('password'),
                ]
            );
            $demoUser->assignRole('demo');

            $staffFixtures = [
                ['email' => 'dokter@simrs.local', 'name' => 'dr. Budi Santoso, Sp.PD', 'role' => 'dokter'],
                ['email' => 'perawat@simrs.local', 'name' => 'Ns. Sari Wulandari, S.Kep', 'role' => 'perawat'],
                ['email' => 'pendaftaran@simrs.local', 'name' => 'Petugas Admisi & Registrasi', 'role' => 'pendaftaran'],
                ['email' => 'farmasi@simrs.local', 'name' => 'apt. Hendra Pratama, S.Farm', 'role' => 'farmasi'],
                ['email' => 'kasir@simrs.local', 'name' => 'Petugas Kasir & Billing', 'role' => 'kasir'],
                ['email' => 'akuntansi@simrs.local', 'name' => 'Staf Akuntansi & Keuangan', 'role' => 'akuntansi'],
                ['email' => 'penunjang@simrs.local', 'name' => 'Analis Laboratorium & Radiologi', 'role' => 'penunjang'],
                ['email' => 'manajemen@simrs.local', 'name' => 'Direktur Pelayanan Medis', 'role' => 'manajemen'],
            ];

            foreach ($staffFixtures as $staff) {
                $staffUser = User::firstOrCreate(
                    ['email' => $staff['email']],
                    [
                        'name' => $staff['name'],
                        'password' => bcrypt('password'),
                    ]
                );
                if (! $staffUser->subscription_ends_at) {
                    $staffUser->forceFill(['subscription_ends_at' => now()->addYears(2)])->save();
                }
                $staffUser->assignRole($staff['role']);
            }
        }

        // Sample Antrean Hari Ini untuk Demo APM Kiosk & Testing (non-production only)
        if (! app()->isProduction()) {
            $today = date('Y-m-d');
            $nowMs = (int) (microtime(true) * 1000);
            Antrean::firstOrCreate(
                ['kode_booking' => 'JKN261001'],
                [
                    'jenispasien' => 'JKN',
                    'nomorkartu' => '0001827364521',
                    'nik' => '3201124508890002',
                    'nama_pasien' => 'Ny. Rahmawati',
                    'nohp' => '081234567890',
                    'kodepoli' => 'INT',
                    'namapoli' => 'PENYAKIT DALAM',
                    'kodedokter' => '101',
                    'namadokter' => 'dr. Budi Santoso, Sp.PD',
                    'norm' => 'RM-084920',
                    'tanggalperiksa' => $today,
                    'jampraktek' => '08:00-12:00',
                    'jeniskunjungan' => 1,
                    'nomorreferensi' => '0112B0011026P000123',
                    'nomorantrean' => 'INT-001',
                    'angkaantrean' => 1,
                    'estimasidilayani' => $nowMs + 900000,
                    'status' => 'Menunggu',
                    'sumber' => 'Mobile JKN',
                    'task1_waktu' => $nowMs - 3600000,
                    'task2_waktu' => $nowMs - 3500000,
                ]
            );
        }
    }
}
