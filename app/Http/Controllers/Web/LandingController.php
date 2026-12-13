<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\PublicPortalService;
use App\Support\SystemVersion;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    public function __construct(
        private readonly PublicPortalService $portalService
    ) {}

    public function index(Request $request): Response
    {
        $authUser = $request->user();
        $userData = null;

        if ($authUser) {
            $isSuperadmin = $authUser->hasRole('superadmin');
            $roles = $authUser->getRoleNames()->values()->all();

            $portalUrl = '/client/dashboard';
            if ($isSuperadmin) {
                $portalUrl = '/admin/dashboard';
            } elseif ($authUser->hasAnyRole(['admin_rs', 'dokter', 'perawat', 'pendaftaran', 'farmasi', 'kasir', 'akuntansi', 'manajemen', 'penunjang'])) {
                $portalUrl = '/simrs/dashboard';
            } elseif ($authUser->hasRole('bpjs')) {
                $portalUrl = '/admin/bpjs-tester';
            }

            $userData = [
                'id' => $authUser->id,
                'name' => $authUser->name,
                'is_superadmin' => $isSuperadmin,
                'roles' => $roles,
                'portal_url' => $portalUrl,
            ];
        }

        return Inertia::render('Landing', [
            'user' => $userData,
            'currentVersion' => SystemVersion::CURRENT_VERSION,
            'releaseName' => SystemVersion::RELEASE_NAME,
            'releases' => SystemVersion::releases(),
            'portal' => $this->portalService->getPortalData(),
        ]);
    }
}
