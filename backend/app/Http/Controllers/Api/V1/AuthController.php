<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Services\OtpService;
use App\Domain\Identity\Services\TokenService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;

/** Sign-in endpoints (API-01). Thin: validation here, rules in OtpService/TokenService. */
class AuthController extends Controller
{
    public function requestOtp(Request $request, OtpService $otp): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'purpose' => ['sometimes', 'string', 'in:login'],
        ]);

        return response()->json($otp->request($data['phone'], App::getLocale(), $request->ip()), 202);
    }

    public function verifyOtp(Request $request, OtpService $otp): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'string', 'max:64'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'device' => ['required', 'array'],
            'device.platform' => ['required', 'string', 'in:android,ios,web'],
            'device.app_version' => ['required', 'string', 'max:30'],
            'device.locale' => ['sometimes', 'string', 'in:en,si,ta'],
            'device.push_token' => ['sometimes', 'nullable', 'string', 'max:4096'],
        ]);

        return response()->json($otp->verify($data['challenge_id'], $data['code'], $data['device'], $request->ip()));
    }

    public function refresh(Request $request, TokenService $tokens): JsonResponse
    {
        $data = $request->validate(['refresh_token' => ['required', 'string', 'max:200']]);

        return response()->json($tokens->refresh($data['refresh_token']));
    }

    public function logout(Request $request, TokenService $tokens): Response
    {
        $tokens->revokeSession($request->attributes->get(TokenService::REQUEST_SESSION), 'logout');

        return response()->noContent();
    }
}
