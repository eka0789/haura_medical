<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureKioskOrApiAuth;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ApmKioskPageController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Apm/Kiosk', [
            'rsName' => config('app.name', 'HAURA MEDICAL'),
            'today' => now()->locale('id')->isoFormat('dddd, D MMMM Y'),
            'kioskSessionToken' => EnsureKioskOrApiAuth::issueEphemeralKioskToken($request),
        ]);
    }
}
