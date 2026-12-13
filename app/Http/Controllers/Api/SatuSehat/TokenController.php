<?php

namespace App\Http\Controllers\Api\SatuSehat;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\SatuSehat\Auth\OAuth2Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class TokenController extends Controller
{
    public function index(Request $request, OAuth2Client $oauth): JsonResponse
    {
        try {
            $env = $request->query('env');
            $data = $oauth->getValidToken(is_string($env) && $env !== '' ? $env : null);

            return ApiResponse::success($data, 'Sukses', 200);
        } catch (Throwable $e) {
            return ApiResponse::error($e->getMessage(), 500, []);
        }
    }
}
