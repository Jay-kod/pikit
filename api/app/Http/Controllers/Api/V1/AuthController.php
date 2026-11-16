<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\AuthenticateWithGoogle;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\GoogleLoginRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    /**
     * Exchange a Google ID token for a Sanctum access token.
     */
    public function google(GoogleLoginRequest $request, AuthenticateWithGoogle $action): JsonResponse
    {
        $result = $action->execute(
            idToken: $request->validated('id_token'),
            deviceName: $request->validated('device_name', 'mobile')
        );

        return response()->json([
            'token' => $result['token'],
            'user' => new UserResource($result['user']),
            'is_profile_complete' => $result['is_profile_complete'],
        ], Response::HTTP_OK);
    }

    /**
     * Log out and revoke current Sanctum token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ], Response::HTTP_OK);
    }
}
