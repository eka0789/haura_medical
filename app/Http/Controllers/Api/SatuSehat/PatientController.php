<?php

namespace App\Http\Controllers\Api\SatuSehat;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\SatuSehat\SendPatientRequest;
use App\Services\SatuSehat\PatientSubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PatientController extends Controller
{
    public function send(SendPatientRequest $request, PatientSubmissionService $service): JsonResponse
    {
        $result = $service->send($request->validated());

        if (! $result['ok']) {
            return ApiResponse::error($result['message'], $result['code'], $result['response']);
        }

        return ApiResponse::success($result['response'], $result['message'], $result['code']);
    }

    public function lookup(Request $request, PatientSubmissionService $service): JsonResponse
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'min:8', 'max:20'],
        ]);

        $result = $service->lookupByNik($validated['nik']);

        if (! $result['ok']) {
            return ApiResponse::error($result['message'], $result['code'], $result['response']);
        }

        return ApiResponse::success($result['response'], $result['message'], $result['code']);
    }
}
