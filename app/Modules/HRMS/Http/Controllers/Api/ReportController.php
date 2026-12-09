<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\HRMS\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private ReportService $service) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('hrms.reports.view'), 403);

        return response()->json(['data' => collect($this->service->catalog($request->user()))->map(fn (array $definition, string $key): array => ['key' => $key, ...$definition])->values()]);
    }

    public function show(Request $request, string $key): JsonResponse
    {
        $report = $this->service->run($request->user(), $key, $this->filters($request));
        $perPage = min(max((int) $request->query('per_page', 50), 1), 200);
        $page = max((int) $request->query('page', 1), 1);
        $total = count($report['rows']);

        return response()->json(['data' => [...$report, 'rows' => array_slice($report['rows'], ($page - 1) * $perPage, $perPage)], 'meta' => ['total' => $total, 'page' => $page, 'per_page' => $perPage, 'last_page' => max((int) ceil($total / $perPage), 1)]]);
    }

    public function export(Request $request, string $key): StreamedResponse
    {
        abort_unless($request->user()->hasPermissionTo('hrms.reports.export'), 403);
        $format = $request->validate(['format' => ['sometimes', 'in:csv,xlsx']])['format'] ?? 'xlsx';

        return $this->service->export($request->user(), $key, $this->filters($request), $format);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return $request->validate([
            'company_id' => ['nullable', 'integer'], 'branch_id' => ['nullable', 'integer'], 'department_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:30'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'month' => ['nullable', 'date_format:Y-m'], 'period' => ['nullable', 'date_format:Y-m'], 'year' => ['nullable', 'integer', 'between:2000,2100'],
            'days' => ['nullable', 'integer', 'between:1,730'], 'group_by' => ['nullable', 'in:department,branch,designation,company'],
        ]);
    }
}
