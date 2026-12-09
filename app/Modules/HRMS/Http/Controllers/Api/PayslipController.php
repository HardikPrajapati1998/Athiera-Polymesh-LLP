<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Resources\PayslipResource;
use App\Modules\HRMS\Models\Payslip;
use App\Modules\HRMS\Services\PayslipService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class PayslipController extends Controller
{
    public function __construct(private PayslipService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Payslip::class);

        return PayslipResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function download(Request $request, Payslip $payslip): Response
    {
        $this->authorize('download', $payslip);

        return response($this->service->pdf($payslip, $request->user()), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$payslip->number.'.pdf"']);
    }
}
