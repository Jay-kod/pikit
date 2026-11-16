<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Jobs\CancelJob;
use App\Actions\Jobs\CreateJob;
use App\Http\Controllers\Controller;
use App\Http\Requests\Job\CancelJobRequest;
use App\Http\Requests\Jobs\CreateJobRequest;
use App\Http\Resources\JobResource;
use App\Models\Job;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class JobController extends Controller
{
    /**
     * List jobs belonging to the authenticated customer.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Job::class);

        $query = $request->user()->customerJobs()
            ->with(['depot', 'speedTier', 'sizeTier', 'rider', 'photos'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $jobs = $query->paginate(15);

        return JobResource::collection($jobs);
    }

    /**
     * Create a new pickup and delivery job request.
     */
    public function store(CreateJobRequest $request, CreateJob $action): JsonResponse
    {
        $job = $action->execute(
            customer: $request->user(),
            data: $request->validated()
        );

        return response()->json([
            'job' => new JobResource($job),
            'message' => 'Delivery request created successfully.',
        ], Response::HTTP_CREATED);
    }

    /**
     * Show details of a specific job including status timeline, assigned rider, and photos.
     */
    public function show(Request $request, Job $job): JobResource
    {
        $this->authorize('view', $job);

        $job->load([
            'depot',
            'speedTier',
            'sizeTier',
            'priceLines',
            'statusHistory.actor',
            'photos',
            'rider',
        ]);

        return new JobResource($job);
    }

    /**
     * Cancel an active job request before pickup.
     */
    public function cancel(CancelJobRequest $request, Job $job, CancelJob $action): JsonResponse
    {
        $this->authorize('cancel', $job);

        $cancelledJob = $action->execute(
            job: $job,
            actor: $request->user(),
            reason: $request->validated('reason')
        );

        return response()->json([
            'job' => new JobResource($cancelledJob),
            'message' => 'Job cancelled successfully.',
        ], Response::HTTP_OK);
    }
}
