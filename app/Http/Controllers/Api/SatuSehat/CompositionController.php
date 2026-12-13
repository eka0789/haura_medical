<?php

namespace App\Http\Controllers\Api\SatuSehat;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\SatuSehat\SendCompositionRequest;
use App\Services\SatuSehat\CompositionSubmissionService;
use Illuminate\Http\JsonResponse;

class CompositionController extends Controller
{
    public function send(SendCompositionRequest $request, CompositionSubmissionService $service): JsonResponse
    {
        $result = $service->send($request->validated());

        if (! $result['ok']) {
            return ApiResponse::error($result['message'], $result['code'], $result['response']);
        }

        return ApiResponse::success($result['response'], $result['message'], $result['code']);
    }
}
