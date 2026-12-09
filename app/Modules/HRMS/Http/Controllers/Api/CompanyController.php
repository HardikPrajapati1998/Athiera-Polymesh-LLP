<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Http\Requests\CompanyLogoRequest;
use App\Modules\HRMS\Http\Requests\CompanyRequest;
use App\Modules\HRMS\Http\Resources\CompanyResource;
use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Services\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyController extends Controller
{
    public function __construct(private CompanyService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Company::class);

        return CompanyResource::collection($this->service->paginate($request->user(), $request->query()));
    }

    public function store(CompanyRequest $request): JsonResponse
    {
        return CompanyResource::make($this->service->create($request->validated(), $request->user()))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Company $company): CompanyResource
    {
        $this->authorize('view', $company);

        return CompanyResource::make($this->service->show($company));
    }

    public function update(CompanyRequest $request, Company $company): CompanyResource
    {
        return CompanyResource::make($this->service->update($company, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, Company $company): JsonResponse
    {
        $this->authorize('delete', $company);
        $this->service->delete($company, $request->user());

        return response()->json(['message' => 'Company deleted.']);
    }

    public function storeLogo(CompanyLogoRequest $request, Company $company): CompanyResource
    {
        return CompanyResource::make($this->service->storeLogo($company, $request->file('logo'), $request->user()));
    }

    public function logo(Company $company): StreamedResponse
    {
        $this->authorize('view', $company);
        abort_if($company->logo_path === null || ! Storage::disk('local')->exists($company->logo_path), 404);

        return Storage::disk('local')->response($company->logo_path, null, ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }
}
