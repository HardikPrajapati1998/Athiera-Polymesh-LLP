<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\DecisionNoteRequest;
use App\Modules\HRMS\Http\Requests\RosterApproveManyRequest;
use App\Modules\HRMS\Http\Requests\RosterBulkRequest;
use App\Modules\HRMS\Http\Resources\RosterResource;
use App\Modules\HRMS\Models\Roster;
use App\Modules\HRMS\Services\RosterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class RosterController extends Controller
{
    public function __construct(private RosterService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Roster::class);

        return RosterResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function bulk(RosterBulkRequest $request): JsonResponse
    {
        $this->authorize('create', Roster::class);
        $result = $this->service->bulk($request->user(), $request->validated());

        return response()->json(['message' => "Roster saved: {$result['created']} created, {$result['updated']} updated, {$result['skipped']} skipped.", 'data' => $result], 201);
    }

    public function approve(DecisionNoteRequest $request, Roster $roster): RosterResource
    {
        $this->authorize('approve', $roster);

        return RosterResource::make($this->service->decide($roster, 'approve', $request->user(), $request->validated('note')));
    }

    public function reject(DecisionNoteRequest $request, Roster $roster): RosterResource
    {
        $this->authorize('approve', $roster);

        return RosterResource::make($this->service->decide($roster, 'reject', $request->user(), $request->validated('note')));
    }

    public function approveMany(RosterApproveManyRequest $request): JsonResponse
    {
        $this->authorize('approveAny', Roster::class);
        $rosters = Roster::query()->whereIn('id', $request->validated('ids'))->get();

        DB::transaction(function () use ($rosters, $request): void {
            foreach ($rosters as $roster) {
                $this->authorize('approve', $roster);
                $this->service->decide($roster, 'approve', $request->user(), $request->validated('note'));
            }
        });

        return response()->json(['message' => "{$rosters->count()} roster entries approved.", 'approved' => $rosters->count()]);
    }

    public function destroy(Request $request, Roster $roster): JsonResponse
    {
        $this->authorize('delete', $roster);
        $this->service->delete($roster, $request->user());

        return response()->json(['message' => 'Roster entry deleted.']);
    }
}
