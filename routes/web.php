<?php

use App\Http\Controllers\Simrs\AkuntansiController;
use App\Http\Controllers\Simrs\AuditTrailController;
use App\Http\Controllers\Simrs\BedahKebidananController;
use App\Http\Controllers\Simrs\CasemixController;
use App\Http\Controllers\Simrs\ClinicalBridgingController;
use App\Http\Controllers\Simrs\ClinicalPrintController;
use App\Http\Controllers\Simrs\ClinicalSafetyController;
use App\Http\Controllers\Simrs\EquipmentController;
use App\Http\Controllers\Simrs\FarmasiController;
use App\Http\Controllers\Simrs\IgdController;
use App\Http\Controllers\Simrs\KasirController;
use App\Http\Controllers\Simrs\LaporanSirsController;
use App\Http\Controllers\Simrs\MasterDataController;
use App\Http\Controllers\Simrs\PenunjangController;
use App\Http\Controllers\Simrs\PrivacySecurityController;
use App\Http\Controllers\Simrs\RawatInapController;
use App\Http\Controllers\Simrs\RegistrasiController;
use App\Http\Controllers\Simrs\RmeController;
use App\Http\Controllers\Simrs\SimrsAiController;
use App\Http\Controllers\Simrs\SimrsDashboardController;
use App\Http\Controllers\Simrs\StaffManagementController;
use App\Http\Controllers\Simrs\UnitKhususMutuController;
use App\Http\Controllers\Web\AccountPasswordController;
use App\Http\Controllers\Web\AdminAntrolMonitorController;
use App\Http\Controllers\Web\AdminAuthController;
use App\Http\Controllers\Web\AdminClientController;
use App\Http\Controllers\Web\AdminDashboardController;
use App\Http\Controllers\Web\AdminPaymentProofController;
use App\Http\Controllers\Web\AdminPricingSettingController;
use App\Http\Controllers\Web\AdminSepController;
use App\Http\Controllers\Web\AdminVersionController;
use App\Http\Controllers\Web\ApmKioskPageController;
use App\Http\Controllers\Web\BpjsMedicalRecordPageController;
use App\Http\Controllers\Web\BpjsTesterPageController;
use App\Http\Controllers\Web\ClientAuthController;
use App\Http\Controllers\Web\ClientDashboardController;
use App\Http\Controllers\Web\ClientPaymentProofController;
use App\Http\Controllers\Web\DisplayAntreanController;
use App\Http\Controllers\Web\HealthCheckController;
use App\Http\Controllers\Web\LandingController;
use App\Http\Controllers\Web\PatientPortalBookingController;
use App\Http\Controllers\Web\PaymentProofImageController;
use App\Http\Controllers\Web\PoliPanggilController;
use App\Http\Controllers\Web\PostmanCollectionController;
use App\Http\Controllers\Web\SatuSehatTesterPageController;
use App\Http\Controllers\Web\SecurityAccountController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [LandingController::class, 'index'])->name('landing');

Route::get('/health/live', [HealthCheckController::class, 'live'])->name('health.live');
Route::get('/health/ready', [HealthCheckController::class, 'ready'])->name('health.ready');

Route::get('/verify-document/{hash}', [ClinicalPrintController::class, 'verifyPublic'])
    ->middleware('throttle:60,1')
    ->name('document.verify');

Route::get('/booking', [PatientPortalBookingController::class, 'index'])->name('portal.booking');
Route::post('/booking', [PatientPortalBookingController::class, 'store'])
    ->middleware('throttle:register')
    ->name('portal.booking.store');
Route::post('/booking/check', [PatientPortalBookingController::class, 'check'])
    ->middleware('throttle:login')
    ->name('portal.booking.check');

Route::get('/apm', [ApmKioskPageController::class, 'index'])->name('apm.kiosk');

Route::get('/display/antrean', [DisplayAntreanController::class, 'index'])->name('display.antrean');

Route::middleware(['auth', 'role:superadmin|admin_rs|dokter|perawat|pendaftaran'])->group(function () {
    Route::get('/poli/panggil', [PoliPanggilController::class, 'index'])->name('poli.panggil');
    Route::post('/poli/panggil/{antrean}/panggil', [PoliPanggilController::class, 'panggil'])->name('poli.panggil.call');
    Route::post('/poli/panggil/{antrean}/selesai', [PoliPanggilController::class, 'selesai'])->name('poli.panggil.done');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'create'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');
    Route::post('/demo-login', [AdminAuthController::class, 'demoLogin'])
        ->middleware('throttle:demo')
        ->name('login.demo');

    Route::get('/login/2fa', [AdminAuthController::class, 'showTwoFactorChallenge'])->name('login.2fa');
    Route::post('/login/2fa', [AdminAuthController::class, 'verifyTwoFactorChallenge'])
        ->middleware('throttle:login')
        ->name('login.2fa.verify');

    Route::get('/register', [ClientAuthController::class, 'create'])->name('register');
    Route::post('/register', [ClientAuthController::class, 'store'])
        ->middleware('throttle:register')
        ->name('register.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/client/dashboard', [ClientDashboardController::class, 'index'])->name('client.dashboard');
    Route::post('/client/api-keys/regenerate', [ClientDashboardController::class, 'regenerateToken'])
        ->middleware('throttle:api-key-regenerate')
        ->name('client.api-keys.regenerate');
    Route::post('/client/payment-proofs', [ClientPaymentProofController::class, 'store'])
        ->middleware('throttle:uploads')
        ->name('client.payment-proofs.store');
    Route::get('/payment-proofs/{paymentProof}/image', PaymentProofImageController::class)
        ->name('payment-proofs.image');

    Route::get('/account/password', [AccountPasswordController::class, 'edit'])->name('account.password.edit');
    Route::post('/account/password', [AccountPasswordController::class, 'update'])->name('account.password.update');

    Route::get('/account/security', [SecurityAccountController::class, 'index'])->name('account.security');
    Route::post('/account/security/2fa/prepare', [SecurityAccountController::class, 'prepareTwoFactor'])->name('account.security.2fa.prepare');
    Route::post('/account/security/2fa/confirm', [SecurityAccountController::class, 'confirmTwoFactor'])->name('account.security.2fa.confirm');
    Route::post('/account/security/2fa/disable', [SecurityAccountController::class, 'disableTwoFactor'])->name('account.security.2fa.disable');
    Route::post('/account/security/sessions/revoke-others', [SecurityAccountController::class, 'revokeOtherSessions'])->name('account.security.sessions.revoke');
});

Route::get('/error/{status}', function (int $status) {
    return Inertia::render('Error', ['status' => $status]);
})->where('status', '403|404|429|500|503');

// robots.txt & sitemap.xml dibuat dari domain aktif (url()), karena protokolnya mewajibkan URL absolut
// dan tiap instalasi (VPS demo / server RS) punya domain berbeda. Jangan taruh versi statis di public/.
Route::get('/robots.txt', function () {
    $lines = [
        'User-agent: *',
        'Allow: /',
        'Disallow: /admin/',
        'Disallow: /client/',
        'Disallow: /api/',
        '',
        'Sitemap: '.url('/sitemap.xml'),
    ];

    return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
});

Route::get('/sitemap.xml', function () {
    $pages = [
        ['/', 'daily', '1.0'],
        ['/register', 'weekly', '0.9'],
        ['/downloads/postman-collection', 'weekly', '0.8'],
        ['/login', 'monthly', '0.7'],
    ];

    $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
        .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
    foreach ($pages as [$path, $changefreq, $priority]) {
        $xml .= "    <url>\n"
            .'        <loc>'.e(url($path))."</loc>\n"
            ."        <changefreq>{$changefreq}</changefreq>\n"
            ."        <priority>{$priority}</priority>\n"
            ."    </url>\n";
    }
    $xml .= '</urlset>'."\n";

    return response($xml, 200, ['Content-Type' => 'application/xml']);
});

Route::get('/downloads/postman-collection', [PostmanCollectionController::class, 'download'])->name('downloads.postman');

Route::middleware(['auth', 'subscribed'])->group(function () {
    Route::get('/admin', function () {
        $user = auth()->user();
        if ($user?->hasRole('superadmin')) {
            return redirect()->route('admin.dashboard');
        }
        if ($user?->hasAnyRole(['admin_rs', 'dokter', 'perawat', 'pendaftaran', 'farmasi', 'kasir', 'akuntansi', 'manajemen', 'penunjang'])) {
            return redirect()->route('simrs.dashboard');
        }

        return redirect()->route('admin.bpjs-tester');
    })->name('admin.home');

    // Superadmin-only management group (Defense-in-Depth)
    Route::middleware('role:superadmin')->group(function () {
        Route::get('/admin/dashboard', [AdminDashboardController::class, 'index'])->name('admin.dashboard');

        Route::get('/admin/clients', [AdminClientController::class, 'index'])->name('admin.clients');
        Route::post('/admin/clients/{user}/extend', [AdminClientController::class, 'extendSubscription'])->name('admin.clients.extend');
        Route::post('/admin/clients/{user}/set-trial', [AdminClientController::class, 'setTrial'])->name('admin.clients.set-trial');
        Route::post('/admin/clients/{user}/revoke-tokens', [AdminClientController::class, 'revokeTokens'])->name('admin.clients.revoke-tokens');
        Route::delete('/admin/clients/{user}', [AdminClientController::class, 'destroy'])->name('admin.clients.destroy');

        Route::post('/admin/payment-proofs', [AdminPaymentProofController::class, 'store'])
            ->middleware('throttle:uploads')
            ->name('admin.payment-proofs.store');
        Route::post('/admin/payment-proofs/{paymentProof}/approve', [AdminPaymentProofController::class, 'approve'])->name('admin.payment-proofs.approve');
        Route::post('/admin/payment-proofs/{paymentProof}/reject', [AdminPaymentProofController::class, 'reject'])->name('admin.payment-proofs.reject');
        Route::delete('/admin/payment-proofs/{paymentProof}', [AdminPaymentProofController::class, 'destroy'])->name('admin.payment-proofs.destroy');

        Route::get('/admin/pricing', [AdminPricingSettingController::class, 'index'])->name('admin.pricing');
        Route::post('/admin/pricing', [AdminPricingSettingController::class, 'update'])->name('admin.pricing.update');
    });

    Route::middleware('role:superadmin|admin_rs|bpjs|pendaftaran')->group(function () {
        Route::get('/admin/antrol-monitor', [AdminAntrolMonitorController::class, 'index'])->name('admin.antrol-monitor');
        Route::post('/admin/antrol-monitor/{antrean}/advance-task', [AdminAntrolMonitorController::class, 'advanceTask'])->name('admin.antrol-monitor.advance');

        Route::get('/admin/sep', [AdminSepController::class, 'index'])->name('admin.sep');
        Route::post('/admin/sep/search', [AdminSepController::class, 'search'])->name('admin.sep.search');
        Route::post('/admin/sep/generate', [AdminSepController::class, 'generate'])->name('admin.sep.generate');
    });

    // Developer & testing endpoints
    Route::get('/admin/bpjs-tester', BpjsTesterPageController::class)->name('admin.bpjs-tester');
    Route::post('/admin/bpjs-tester/encrypt-preview', [BpjsTesterPageController::class, 'encryptPreview'])
        ->middleware('throttle:simulation')
        ->name('admin.bpjs-tester.encrypt-preview');
    Route::post('/admin/bpjs-tester/decrypt-preview', [BpjsTesterPageController::class, 'decryptPreview'])
        ->middleware('throttle:simulation')
        ->name('admin.bpjs-tester.decrypt-preview');
    Route::post('/admin/bpjs-tester/log-simulation', [BpjsTesterPageController::class, 'logSimulation'])
        ->middleware('throttle:simulation')
        ->name('admin.bpjs-tester.log-simulation');
    Route::get('/admin/bpjs-medical-record', BpjsMedicalRecordPageController::class)->name('admin.bpjs-medical-record');
    Route::get('/admin/satusehat-tester', SatuSehatTesterPageController::class)->name('admin.satusehat-tester');
    Route::get('/admin/version', [AdminVersionController::class, 'index'])->name('admin.version');
    Route::get('/admin/version/check', [AdminVersionController::class, 'checkUpdate'])->name('admin.version.check');

    // Core SIMRS Modules with Strict Permission & Separation-of-Duties Isolation
    Route::prefix('simrs')->name('simrs.')->group(function () {
        Route::get('/dashboard', [SimrsDashboardController::class, 'index'])
            ->middleware('permission:simrs.dashboard.view')
            ->name('dashboard');

        Route::get('/master-data', [MasterDataController::class, 'index'])
            ->middleware('permission:simrs.master.view')
            ->name('master-data');
        Route::middleware('permission:simrs.master.manage')->group(function () {
            Route::post('/master-data/poliklinik', [MasterDataController::class, 'storePoliklinik'])->name('master-data.poliklinik.store');
            Route::post('/master-data/doctor', [MasterDataController::class, 'storeDoctor'])->name('master-data.doctor.store');
            Route::post('/master-data/tariff', [MasterDataController::class, 'storeTariff'])->name('master-data.tariff.store');
            Route::post('/master-data/room', [MasterDataController::class, 'storeRoom'])->name('master-data.room.store');
        });
        Route::post('/master-data/import', [MasterDataController::class, 'importMaster'])
            ->middleware('permission:simrs.master.import')
            ->name('master-data.import');

        Route::get('/registrasi', [RegistrasiController::class, 'index'])
            ->middleware('permission:simrs.registrasi.view')
            ->name('registrasi');
        Route::middleware('permission:simrs.registrasi.manage')->group(function () {
            Route::post('/registrasi/patient', [RegistrasiController::class, 'storePatient'])->name('registrasi.patient.store');
            Route::post('/registrasi/visit', [RegistrasiController::class, 'registerVisit'])->name('registrasi.visit.store');
            Route::post('/registrasi/visit/{visit}/transfer-poli', [RegistrasiController::class, 'transferPoli'])->name('registrasi.visit.transfer');
            Route::post('/registrasi/visit/{visit}/cancel', [RegistrasiController::class, 'cancelVisit'])->name('registrasi.visit.cancel');
        });

        Route::get('/rawat-inap', [RawatInapController::class, 'index'])
            ->middleware('permission:simrs.rawat-inap.view')
            ->name('rawat-inap');
        Route::middleware('permission:simrs.rawat-inap.manage')->group(function () {
            Route::post('/rawat-inap/admit', [RawatInapController::class, 'admit'])->name('rawat-inap.admit');
            Route::post('/rawat-inap/{admission}/transfer-bed', [RawatInapController::class, 'transferBed'])->name('rawat-inap.transfer');
            Route::post('/rawat-inap/{admission}/discharge', [RawatInapController::class, 'discharge'])->name('rawat-inap.discharge');
            Route::post('/rawat-inap/beds/{bed}/mark-clean', [RawatInapController::class, 'markBedClean'])->name('rawat-inap.beds.clean');
            Route::post('/rawat-inap/bill-daily', [RawatInapController::class, 'billDaily'])->name('rawat-inap.bill-daily');
        });
        Route::post('/rawat-inap/{admission}/cppt', [RawatInapController::class, 'storeCppt'])
            ->middleware('permission:simrs.cppt.write')
            ->name('rawat-inap.cppt.store');
        Route::post('/rawat-inap/cppt/{note}/verify', [RawatInapController::class, 'verifyCppt'])
            ->middleware('permission:simrs.rme.sign')
            ->name('rawat-inap.cppt.verify');
        Route::post('/rawat-inap/{admission}/emar', [RawatInapController::class, 'storeEmar'])
            ->middleware('permission:simrs.emar.write')
            ->name('rawat-inap.emar.store');

        Route::get('/penunjang', [PenunjangController::class, 'index'])
            ->middleware('permission:simrs.penunjang.view')
            ->name('penunjang');
        Route::post('/penunjang/orders', [PenunjangController::class, 'storeOrder'])
            ->middleware('permission:simrs.penunjang.order')
            ->name('penunjang.orders.store');
        Route::post('/penunjang/orders/{order}/result', [PenunjangController::class, 'submitResult'])
            ->middleware('permission:simrs.penunjang.result')
            ->name('penunjang.orders.result');
        Route::post('/penunjang/orders/{order}/verify', [PenunjangController::class, 'verifyResult'])
            ->middleware('permission:simrs.penunjang.result')
            ->name('penunjang.orders.verify');
        Route::post('/penunjang/orders/{order}/cancel', [PenunjangController::class, 'cancelOrder'])
            ->middleware('permission:simrs.penunjang.order')
            ->name('penunjang.orders.cancel');
        Route::get('/penunjang/orders/{order}/hl7-orm', [PenunjangController::class, 'previewHl7Orm'])
            ->middleware('permission:simrs.penunjang.view')
            ->name('penunjang.orders.hl7-orm');

        Route::post('/bridging/bpjs/verify-peserta', [ClinicalBridgingController::class, 'verifyBpjs'])
            ->middleware('permission:simrs.bridging.sync')
            ->name('bridging.bpjs.verify');
        Route::post('/bridging/visits/{visit}/issue-sep', [ClinicalBridgingController::class, 'issueSep'])
            ->middleware('permission:simrs.bridging.sync')
            ->name('bridging.bpjs.sep');
        Route::post('/bridging/visits/{visit}/sync-satusehat', [ClinicalBridgingController::class, 'syncSatuSehat'])
            ->middleware('permission:simrs.bridging.sync')
            ->name('bridging.satusehat.sync');
        Route::post('/bridging/bpjs/sync-aplicares', [ClinicalBridgingController::class, 'syncAplicares'])
            ->middleware('permission:simrs.bridging.sync')
            ->name('bridging.aplicares.sync');

        Route::get('/lookup/icd', [RmeController::class, 'lookupIcd'])
            ->middleware('permission:simrs.rme.view|simrs.casemix.view|simrs.registrasi.view')
            ->name('lookup.icd');
        Route::get('/lookup/medicines', [RmeController::class, 'lookupMedicines'])
            ->middleware('permission:simrs.rme.view|simrs.farmasi.view')
            ->name('lookup.medicines');

        Route::get('/igd', [IgdController::class, 'index'])
            ->middleware('permission:simrs.igd.view')
            ->name('igd');
        Route::middleware('permission:simrs.igd.manage')->group(function () {
            Route::post('/igd/register', [IgdController::class, 'registerEmergency'])->name('igd.register');
            Route::post('/igd/{visit}/triage', [IgdController::class, 'updateTriage'])->name('igd.triage');
        });

        Route::get('/rme', [RmeController::class, 'index'])
            ->middleware('permission:simrs.rme.view')
            ->name('rme');
        Route::post('/rme/visit/{visit}/soap', [RmeController::class, 'saveSoap'])
            ->middleware('permission:simrs.rme.write')
            ->name('rme.soap.save');
        Route::post('/rme/record/{record}/sign', [RmeController::class, 'signAndLock'])
            ->middleware('permission:simrs.rme.sign')
            ->name('rme.sign');
        Route::post('/rme/record/{record}/addendum', [RmeController::class, 'addAddendum'])
            ->middleware('permission:simrs.rme.addendum')
            ->name('rme.addendum');
        Route::post('/rme/visit/{visit}/prescription', [RmeController::class, 'storePrescription'])
            ->middleware('permission:simrs.rme.prescribe')
            ->name('rme.prescription.store');

        Route::get('/farmasi', [FarmasiController::class, 'index'])
            ->middleware('permission:simrs.farmasi.view')
            ->name('farmasi');
        Route::post('/farmasi/receive-stock', [FarmasiController::class, 'receiveStock'])
            ->middleware('permission:simrs.farmasi.stock')
            ->name('farmasi.receive');
        Route::post('/farmasi/prescription/{prescription}/dispense', [FarmasiController::class, 'dispense'])
            ->middleware('permission:simrs.farmasi.dispense')
            ->name('farmasi.dispense');
        Route::post('/farmasi/prescription/{prescription}/return', [FarmasiController::class, 'returnPrescription'])
            ->middleware('permission:simrs.farmasi.dispense')
            ->name('farmasi.return');
        Route::post('/farmasi/batch/{batch}/opname', [FarmasiController::class, 'opname'])
            ->middleware('permission:simrs.farmasi.stock')
            ->name('farmasi.opname');
        Route::middleware('permission:simrs.farmasi.stock')->group(function () {
            Route::post('/farmasi/transfer', [FarmasiController::class, 'transferStock'])->name('farmasi.transfer');
            Route::post('/farmasi/purchase-orders', [FarmasiController::class, 'storePurchaseOrder'])->name('farmasi.po.store');
            Route::post('/farmasi/purchase-orders/{po}/receive', [FarmasiController::class, 'receivePurchaseOrder'])->name('farmasi.po.receive');
        });

        Route::get('/kasir', [KasirController::class, 'index'])
            ->middleware('permission:simrs.kasir.view')
            ->name('kasir');
        Route::middleware('permission:simrs.kasir.pay')->group(function () {
            Route::post('/kasir/invoice/{invoice}/item', [KasirController::class, 'addItem'])->name('kasir.item');
            Route::post('/kasir/invoice/{invoice}/discount', [KasirController::class, 'applyDiscount'])->name('kasir.discount');
            Route::post('/kasir/invoice/{invoice}/pay', [KasirController::class, 'pay'])->name('kasir.pay');
        });
        Route::middleware('permission:simrs.kasir.void')->group(function () {
            Route::post('/kasir/invoice/{invoice}/void', [KasirController::class, 'voidInvoice'])->name('kasir.void');
            Route::post('/kasir/invoice/{invoice}/refund', [KasirController::class, 'refund'])->name('kasir.refund');
        });

        Route::get('/akuntansi', [AkuntansiController::class, 'index'])
            ->middleware('permission:simrs.akuntansi.view')
            ->name('akuntansi');
        Route::middleware('permission:simrs.akuntansi.journal')->group(function () {
            Route::post('/akuntansi/journal', [AkuntansiController::class, 'postJournal'])->name('akuntansi.journal.store');
            Route::post('/akuntansi/journal/{journal}/reverse', [AkuntansiController::class, 'reverseJournal'])->name('akuntansi.journal.reverse');
        });
        Route::post('/akuntansi/period/{period}/close', [AkuntansiController::class, 'closePeriod'])
            ->middleware('permission:simrs.akuntansi.close')
            ->name('akuntansi.period.close');

        Route::get('/audit-trail', [AuditTrailController::class, 'index'])
            ->middleware('permission:simrs.audit.view')
            ->name('audit-trail');

        Route::get('/staff', [StaffManagementController::class, 'index'])
            ->middleware('permission:simrs.staff.view')
            ->name('staff');
        Route::middleware('permission:simrs.staff.manage')->group(function () {
            Route::post('/staff', [StaffManagementController::class, 'store'])->name('staff.store');
            Route::post('/staff/{user}/role', [StaffManagementController::class, 'updateRole'])->name('staff.role');
            Route::post('/staff/{user}/toggle-active', [StaffManagementController::class, 'toggleActive'])->name('staff.toggle-active');
            Route::post('/staff/{user}/reset-password', [StaffManagementController::class, 'resetPassword'])->name('staff.reset-password');
        });

        // Bedah Sentral (IBS) & Kebidanan (VK/PONEK)
        Route::get('/bedah-kebidanan', [BedahKebidananController::class, 'index'])
            ->middleware('permission:simrs.bedah.view')
            ->name('bedah-kebidanan');
        Route::middleware('permission:simrs.bedah.manage')->group(function () {
            Route::post('/bedah-kebidanan/surgeries', [BedahKebidananController::class, 'scheduleSurgery'])->name('bedah.schedule');
            Route::post('/bedah-kebidanan/surgeries/{surgery}/who-checklist', [BedahKebidananController::class, 'updateWhoChecklist'])->name('bedah.who');
            Route::post('/bedah-kebidanan/surgeries/{surgery}/complete', [BedahKebidananController::class, 'completeSurgery'])->name('bedah.complete');
            Route::post('/bedah-kebidanan/deliveries', [BedahKebidananController::class, 'recordDelivery'])->name('vk.delivery');
        });

        // Casemix & Grouper INA-CBGs / iDRG
        Route::get('/casemix', [CasemixController::class, 'index'])
            ->middleware('permission:simrs.casemix.view')
            ->name('casemix');
        Route::middleware('permission:simrs.casemix.manage')->group(function () {
            Route::post('/casemix/visits/{visit}/group', [CasemixController::class, 'group'])->name('casemix.group');
            Route::post('/casemix/claims/{claim}/transition', [CasemixController::class, 'transition'])->name('casemix.transition');
        });

        // Asesmen EWS/ICU, Dokumen Medis, Unit Khusus (HD/Rehab/BDRS/PA/Gizi/CSSD), Mutu STARKES & Kredensial
        Route::get('/unit-khusus', [UnitKhususMutuController::class, 'index'])
            ->middleware('permission:simrs.unit-khusus.view|simrs.mutu.view')
            ->name('unit-khusus');
        Route::post('/unit-khusus/assessments', [UnitKhususMutuController::class, 'storeAssessment'])
            ->middleware('permission:simrs.unit-khusus.manage|simrs.rme.write')
            ->name('unit-khusus.assessments.store');
        Route::post('/unit-khusus/documents', [UnitKhususMutuController::class, 'issueDocument'])
            ->middleware('permission:simrs.unit-khusus.manage|simrs.registrasi.manage|simrs.rme.write')
            ->name('unit-khusus.documents.store');
        Route::middleware('permission:simrs.unit-khusus.manage')->group(function () {
            Route::post('/unit-khusus/records', [UnitKhususMutuController::class, 'storeSpecialtyRecord'])->name('unit-khusus.records.store');
            Route::post('/unit-khusus/records/{record}/complete', [UnitKhususMutuController::class, 'completeSpecialtyRecord'])->name('unit-khusus.records.complete');
        });
        Route::middleware('permission:simrs.mutu.manage')->group(function () {
            Route::post('/unit-khusus/quality-events', [UnitKhususMutuController::class, 'reportQualityEvent'])->name('unit-khusus.quality.store');
            Route::post('/unit-khusus/quality-events/{event}/resolve', [UnitKhususMutuController::class, 'resolveQualityEvent'])->name('unit-khusus.quality.resolve');
        });

        // Pelaporan SIRS Online (RL 1-5) & Indikator RS
        Route::get('/laporan-sirs', [LaporanSirsController::class, 'index'])
            ->middleware('permission:simrs.sirs.view')
            ->name('laporan-sirs');

        // AI Clinical & Management Copilot (UU PDP De-identified Gateway)
        Route::prefix('ai')->name('ai.')->middleware('throttle:ai')->group(function () {
            Route::middleware('permission:simrs.ai.clinical')->group(function () {
                Route::post('/visits/{visit}/soap-draft', [SimrsAiController::class, 'soapDraft'])->name('soap-draft');
                Route::post('/visits/{visit}/discharge-resume', [SimrsAiController::class, 'dischargeResume'])->name('discharge-resume');
                Route::post('/visits/{visit}/casemix-audit', [SimrsAiController::class, 'casemixAudit'])->name('casemix-audit');
                Route::post('/visits/{visit}/cdss-safety', [SimrsAiController::class, 'cdssSafety'])->name('cdss-safety');
                Route::post('/triage-ews', [SimrsAiController::class, 'triageEws'])->name('triage-ews');
                Route::post('/logs/{log}/decision', [SimrsAiController::class, 'recordDecision'])->name('decision');
            });
            Route::post('/forecast-operations', [SimrsAiController::class, 'forecastOperations'])
                ->middleware('permission:simrs.ai.clinical|simrs.ai.management|simrs.farmasi.view')
                ->name('forecast');
            Route::post('/executive-copilot', [SimrsAiController::class, 'executiveCopilot'])
                ->middleware('permission:simrs.ai.management')
                ->name('executive-copilot');
        });

        // Phase 1: Clinical Print (QR TTE), SBAR/TBaK, Critical Value SLA & SIPNAP CSV
        Route::prefix('print')->name('print.')->middleware('permission:simrs.print.clinical')->group(function () {
            Route::get('/resume-medis/{visit}', [ClinicalPrintController::class, 'resumeMedis'])->name('resume-medis');
            Route::get('/wristband/{patient}', [ClinicalPrintController::class, 'wristband'])->name('wristband');
            Route::get('/pharmacy-labels/{prescription}', [ClinicalPrintController::class, 'pharmacyLabels'])->name('pharmacy-labels');
            Route::get('/diagnostic/{order}', [ClinicalPrintController::class, 'diagnosticResult'])->name('diagnostic');
            Route::get('/sep/{visit}', [ClinicalPrintController::class, 'sep'])->name('sep');
        });

        Route::get('/farmasi/sipnap-export', [ClinicalSafetyController::class, 'exportSipnapCsv'])
            ->middleware('permission:simrs.farmasi.view')
            ->name('farmasi.sipnap');

        Route::get('/keselamatan-pasien', [ClinicalSafetyController::class, 'index'])
            ->middleware('permission:simrs.safety.view')
            ->name('safety');
        Route::middleware('permission:simrs.safety.manage')->group(function () {
            Route::post('/keselamatan-pasien/sbar', [ClinicalSafetyController::class, 'storeSbar'])->name('safety.sbar.store');
            Route::post('/keselamatan-pasien/sbar/{handover}/confirm-tbak', [ClinicalSafetyController::class, 'confirmTbak'])->name('safety.sbar.confirm');
            Route::post('/keselamatan-pasien/critical/{order}/acknowledge', [ClinicalSafetyController::class, 'acknowledgeCritical'])->name('safety.critical.ack');
        });

        // Phase 2: ISO 27001/27799 Privacy Governance, Break-the-Glass & UU PDP Portability
        Route::get('/privasi-keamanan', [PrivacySecurityController::class, 'index'])
            ->middleware('permission:simrs.audit.view|simrs.privacy.manage')
            ->name('privacy');
        Route::post('/privasi-keamanan/break-glass', [PrivacySecurityController::class, 'storeBreakGlass'])
            ->middleware('permission:simrs.rme.view|simrs.igd.view')
            ->name('privacy.break-glass.store');
        Route::post('/privasi-keamanan/break-glass/{access}/review', [PrivacySecurityController::class, 'reviewBreakGlass'])
            ->middleware('permission:simrs.privacy.manage')
            ->name('privacy.break-glass.review');
        Route::post('/privasi-keamanan/consents', [PrivacySecurityController::class, 'storeConsent'])
            ->middleware('permission:simrs.registrasi.manage|simrs.privacy.manage')
            ->name('privacy.consents.store');
        Route::get('/privasi-keamanan/patients/{patient}/portability-export', [PrivacySecurityController::class, 'exportPatientPortability'])
            ->middleware('permission:simrs.privacy.manage')
            ->name('privacy.portability');

        // Phase 3: ISO 22301 Operational System Telemetry
        Route::get('/system-health', [HealthCheckController::class, 'systemTelemetry'])
            ->middleware('role:superadmin|admin_rs|manajemen')
            ->name('system-health');

        // Phase 4: IPSRS Medical Equipment & Calibration Registry (MFK)
        Route::get('/ipsrs-alkes', [EquipmentController::class, 'index'])
            ->middleware('permission:simrs.equipment.view')
            ->name('equipment');
        Route::middleware('permission:simrs.equipment.manage')->group(function () {
            Route::post('/ipsrs-alkes/equipment', [EquipmentController::class, 'store'])->name('equipment.store');
            Route::post('/ipsrs-alkes/equipment/{equipment}/maintenance', [EquipmentController::class, 'storeMaintenance'])->name('equipment.maintenance.store');
        });
    });

    Route::post('/logout', [AdminAuthController::class, 'destroy'])->name('logout');
});
