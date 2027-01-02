<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemIncident;
use App\Services\Admin\IncidentTrackerService;
use App\Services\Admin\SystemHealthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSystemHealthController extends Controller
{
    public function __construct(
        private readonly SystemHealthService $healthService,
        private readonly IncidentTrackerService $incidents,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $filters = $request->only(['status', 'category', 'source', 'search']);

        return response()->json($this->healthService->overview(false, $filters));
    }

    public function runAllChecks(Request $request): JsonResponse
    {
        $filters = $request->only(['status', 'category', 'source', 'search']);

        return response()->json($this->healthService->overview(true, $filters));
    }

    public function checkComponent(Request $request, string $component): JsonResponse
    {
        $filters = $request->only(['status', 'category', 'source', 'search']);
        $tested = $this->healthService->checkComponent($component);
        $overview = $this->healthService->overview(false, $filters);

        return response()->json([
            'tested_component' => $tested,
            'overview' => $overview,
        ]);
    }

    public function resolveIncident(Request $request, SystemIncident $incident): JsonResponse
    {
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $resolved = $this->incidents->resolve(
            $incident,
            $request->user(),
            $validated['note'] ?? null,
        );

        $filters = $request->only(['status', 'category', 'source', 'search']);

        return response()->json([
            'incident' => $resolved,
            'overview' => $this->healthService->overview(false, $filters),
        ]);
    }

    public function clearResolved(Request $request): JsonResponse
    {
        $deleted = $this->incidents->clearResolved($request->user());
        $filters = $request->only(['status', 'category', 'source', 'search']);

        return response()->json([
            'deleted_count' => $deleted,
            'overview' => $this->healthService->overview(false, $filters),
        ]);
    }
}
