<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Riders\ApplyAsRider;
use App\Enums\RiderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rider\ApplyAsRiderRequest;
use App\Http\Resources\RiderResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RiderApplicationController extends Controller
{
    /**
     * Submit application to become a rider.
     */
    public function apply(ApplyAsRiderRequest $request, ApplyAsRider $action): JsonResponse
    {
        $rider = $action->execute(
            user: $request->user(),
            data: $request->validated(),
            idDocument: $request->file('id_document')
        );

        return response()->json([
            'rider' => new RiderResource($rider),
            'message' => 'Rider application submitted successfully.',
        ], Response::HTTP_CREATED);
    }

    /**
     * View the authenticated user's rider profile status.
     */
    public function profile(Request $request): JsonResponse
    {
        $rider = $request->user()->riderProfile()->first();

        if (! $rider) {
            return response()->json([
                'applied' => false,
                'rider' => null,
            ], Response::HTTP_OK);
        }

        return response()->json([
            'applied' => true,
            'rider' => new RiderResource($rider->load('user')),
        ], Response::HTTP_OK);
    }

    /**
     * Toggle rider online/offline availability.
     */
    public function toggleAvailability(Request $request): JsonResponse
    {
        $rider = $request->user()->riderProfile()->first();

        if (! $rider || $rider->status !== RiderStatus::APPROVED) {
            return response()->json([
                'message' => 'Only approved riders can toggle availability.',
            ], Response::HTTP_FORBIDDEN);
        }

        $isAvailable = $request->boolean('is_available', ! $rider->is_available);
        $rider->update(['is_available' => $isAvailable]);

        return response()->json([
            'is_available' => $isAvailable,
            'message' => $isAvailable ? 'You are now online.' : 'You are now offline.',
        ], Response::HTTP_OK);
    }
}

