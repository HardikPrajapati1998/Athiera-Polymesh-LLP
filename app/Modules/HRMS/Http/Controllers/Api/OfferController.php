<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\DecisionNoteRequest;
use App\Modules\HRMS\Http\Requests\OfferRequest;
use App\Modules\HRMS\Http\Resources\OfferResource;
use App\Modules\HRMS\Models\Candidate;
use App\Modules\HRMS\Models\CandidateOffer;
use App\Modules\HRMS\Services\OfferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OfferController extends Controller
{
    private const ABILITIES = ['submit' => 'update', 'approve' => 'approve', 'reject' => 'reject', 'send' => 'update', 'accept' => 'update', 'decline' => 'update', 'withdraw' => 'update'];

    public function __construct(private OfferService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', CandidateOffer::class);

        return OfferResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(OfferRequest $request, Candidate $candidate): JsonResponse
    {
        $this->authorize('create', CandidateOffer::class);
        $this->authorize('view', $candidate);

        return OfferResource::make($this->service->create($candidate, $request->validated(), $request->user()))->response()->setStatusCode(201);
    }

    public function update(OfferRequest $request, CandidateOffer $offer): OfferResource
    {
        $this->authorize('update', $offer);

        return OfferResource::make($this->service->update($offer, $request->validated(), $request->user()));
    }

    public function transition(DecisionNoteRequest $request, CandidateOffer $offer, string $action): OfferResource
    {
        abort_unless(array_key_exists($action, self::ABILITIES), 404);
        $this->authorize(self::ABILITIES[$action], $offer);

        return OfferResource::make($this->service->transition($offer, $action, $request->user(), $request->validated('note')));
    }
}
