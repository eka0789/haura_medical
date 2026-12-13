<?php

namespace App\Http\Controllers\Api\SatuSehat;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\SatuSehat\SendOrganizationRequest;
use App\Services\SatuSehat\OrganizationSubmissionService;
use Illuminate\Http\JsonResponse;

class OrganizationController extends Controller
{
    public function send(SendOrganizationRequest $request, OrganizationSubmissionService $service): JsonResponse
    {
        $result = $service->send($request->validated());

        if (! $result['ok']) {
            return ApiResponse::error($result['message'], $result['code'], $result['response']);
        }

        return ApiResponse::success($result['response'], $result['message'], $result['code']);
    }
}
