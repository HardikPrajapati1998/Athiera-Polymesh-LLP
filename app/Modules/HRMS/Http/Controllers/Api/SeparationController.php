<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\ExitInterviewRequest;
use App\Modules\HRMS\Http\Requests\RequiredNoteRequest;
use App\Modules\HRMS\Http\Requests\SeparationApproveRequest;
use App\Modules\HRMS\Http\Requests\SeparationAssetRequest;
use App\Modules\HRMS\Http\Requests\SeparationAssetUpdateRequest;
use App\Modules\HRMS\Http\Requests\SeparationClearRequest;
use App\Modules\HRMS\Http\Requests\SeparationRequest;
use App\Modules\HRMS\Http\Requests\SettlementItemRequest;
use App\Modules\HRMS\Http\Resources\SeparationResource;
use App\Modules\HRMS\Models\Separation;
use App\Modules\HRMS\Models\SeparationAsset;
use App\Modules\HRMS\Models\SeparationSettlementItem;
use App\Modules\HRMS\Services\SeparationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SeparationController extends Controller
{
    public function __construct(private SeparationService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Separation::class);

        return SeparationResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(SeparationRequest $request): JsonResponse
    {
        return SeparationResource::make($this->service->submit($request->user(), $request->validated()))->response()->setStatusCode(201);
    }

    public function show(Separation $separation): SeparationResource
    {
        $this->authorize('view', $separation);

        return SeparationResource::make($this->service->show($separation));
    }

    public function approve(SeparationApproveRequest $request, Separation $separation): SeparationResource
    {
        $this->authorize('approve', $separation);

        return SeparationResource::make($this->service->approve($request->user(), $separation, $request->validated('approved_last_day'), $request->validated('note')));
    }

    public function reject(RequiredNoteRequest $request, Separation $separation): SeparationResource
    {
        $this->authorize('reject', $separation);

        return SeparationResource::make($this->service->reject($request->user(), $separation, $request->validated('note')));
    }

    public function withdraw(Request $request, Separation $separation): SeparationResource
    {
        $this->authorize('withdraw', $separation);

        return SeparationResource::make($this->service->withdraw($request->user(), $separation));
    }

    public function exitInterview(ExitInterviewRequest $request, Separation $separation): SeparationResource
    {
        $this->authorize('manage', $separation);

        return SeparationResource::make($this->service->recordExitInterview($request->user(), $separation, $request->validated()));
    }

    public function addAsset(SeparationAssetRequest $request, Separation $separation): SeparationResource
    {
        $this->authorize('manage', $separation);

        return SeparationResource::make($this->service->addAsset($request->user(), $separation, $request->validated()));
    }

    public function updateAsset(SeparationAssetUpdateRequest $request, Separation $separation, SeparationAsset $asset): SeparationResource
    {
        $this->authorize('manage', $separation);

        return SeparationResource::make($this->service->updateAsset($request->user(), $separation, $asset, $request->validated()));
    }

    public function clear(SeparationClearRequest $request, Separation $separation): SeparationResource
    {
        $this->authorize('clear', $separation);

        return SeparationResource::make($this->service->clear($request->user(), $separation, $request->validated('department'), $request->validated('note')));
    }

    public function calculate(Request $request, Separation $separation): SeparationResource
    {
        $this->authorize('manage', $separation);

        return SeparationResource::make($this->service->calculateSettlement($request->user(), $separation));
    }

    public function addItem(SettlementItemRequest $request, Separation $separation): SeparationResource
    {
        $this->authorize('manage', $separation);

        return SeparationResource::make($this->service->addSettlementItem($request->user(), $separation, $request->validated()));
    }

    public function removeItem(Request $request, Separation $separation, SeparationSettlementItem $item): SeparationResource
    {
        $this->authorize('manage', $separation);

        return SeparationResource::make($this->service->removeSettlementItem($request->user(), $separation, $item));
    }

    public function approveSettlement(Request $request, Separation $separation): SeparationResource
    {
        $this->authorize('settle', $separation);

        return SeparationResource::make($this->service->approveSettlement($request->user(), $separation));
    }

    public function complete(Request $request, Separation $separation): SeparationResource
    {
        $this->authorize('manage', $separation);

        return SeparationResource::make($this->service->complete($request->user(), $separation));
    }

    public function letter(Request $request, Separation $separation, string $type): Response
    {
        abort_unless(in_array($type, ['relieving', 'experience'], true), 404);
        $this->authorize('letter', $separation);

        return response($this->service->letterPdf($request->user(), $separation, $type), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$type.'-letter-'.$separation->getKey().'.pdf"']);
    }
}
