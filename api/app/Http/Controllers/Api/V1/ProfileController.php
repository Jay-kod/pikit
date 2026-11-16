<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProfileController extends Controller
{
    /**
     * Get the authenticated user's profile.
     */
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * Update profile details (phone number) and mark profile as completed.
     */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validated();
        if ($user->profile_completed_at === null) {
            $data['profile_completed_at'] = now();
        }

        $user->update($data);

        return response()->json([
            'user' => new UserResource($user->fresh()),
            'message' => 'Profile updated successfully.',
        ], Response::HTTP_OK);
    }
}
