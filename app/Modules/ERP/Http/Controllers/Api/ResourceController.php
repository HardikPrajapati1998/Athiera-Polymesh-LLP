<?php

namespace App\Modules\ERP\Http\Controllers\Api;

use App\Core\Access\PermissionService;
use App\Http\Controllers\Controller;
use App\Modules\ERP\Services\GrnService;
use App\Modules\ERP\Services\ProductionService;
use App\Modules\ERP\Services\ResourceService;
use App\Modules\ERP\Services\SalesService;
use App\Modules\ERP\Services\ShopFloorService;
use App\Modules\ERP\Support\ResourceCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Catalog-driven REST endpoints shared by every ERP resource: meta, lookups, list, show, create, update, delete, transition and cancel.
 * Permissions are `erp.{resource}.{action}`; lookups are open to any user holding at least one ERP permission.
 */
class ResourceController extends Controller
{
    public function __construct(
        private ResourceService $resources,
        private PermissionService $permissions,
        private GrnService $grns,
        private ProductionService $production,
        private SalesService $sales,
        private ShopFloorService $shopFloor,
    ) {}

    public function catalog(Request $request): JsonResponse
    {
        $codes = $this->permissions->permissionCodesFor($request->user());
        $items = collect(ResourceCatalog::all())->reject(fn (array $def): bool => $def['mode'] === 'lookup')
            ->filter(fn (array $def): bool => in_array("erp.{$def['key']}.view", $codes, true))
            ->map(fn (array $def): array => ['key' => $def['key'], 'module' => $def['module'], 'title' => $def['title'], 'mode' => $def['mode']])->values();

        return response()->json(['data' => $items]);
    }

    public function meta(Request $request, string $resource): JsonResponse
    {
        $this->authorizeAction($request, $resource, 'view');

        return response()->json(['data' => $this->resources->meta($resource)]);
    }

    public function lookup(Request $request, string $resource): JsonResponse
    {
        abort_unless(collect($this->permissions->permissionCodesFor($request->user()))->contains(fn (string $code): bool => str_starts_with($code, 'erp.')), 403, 'You do not have access to ERP data.');

        return response()->json(['data' => $this->resources->lookup($resource, $request->query())]);
    }

    public function index(Request $request, string $resource): JsonResponse
    {
        $this->authorizeAction($request, $resource, 'view');

        return response()->json($this->resources->paginate($resource, $request->query()));
    }

    public function show(Request $request, string $resource, int $id): JsonResponse
    {
        $this->authorizeAction($request, $resource, 'view');

        return response()->json(['data' => $this->resources->show($resource, $id, $request->user())]);
    }

    public function store(Request $request, string $resource): JsonResponse
    {
        $this->authorizeAction($request, $resource, 'create');
        $definition = $this->resources->definition($resource);
        $data = Validator::make($request->all(), $this->resources->validationRules($definition, true))->validate();

        return response()->json(['data' => $this->resources->create($resource, $data, $request->user())], 201);
    }

    public function update(Request $request, string $resource, int $id): JsonResponse
    {
        $this->authorizeAction($request, $resource, 'update');
        $definition = $this->resources->definition($resource);
        $data = Validator::make($request->all(), $this->resources->validationRules($definition, false, $id))->validate();

        return response()->json(['data' => $this->resources->update($resource, $id, $data, $request->user())]);
    }

    public function destroy(Request $request, string $resource, int $id): JsonResponse
    {
        $this->authorizeAction($request, $resource, 'delete');
        $this->resources->delete($resource, $id, $request->user());

        return response()->json(['message' => 'Deleted.']);
    }

    public function transition(Request $request, string $resource, int $id): JsonResponse
    {
        $this->authorizeAction($request, $resource, 'view');
        $to = $request->validate(['to' => ['required', 'string', 'max:30']])['to'];

        return response()->json(['data' => $this->resources->transition($resource, $id, $to, $request->user())]);
    }

    public function cancel(Request $request, string $resource, int $id): JsonResponse
    {
        $this->authorizeAction($request, $resource, 'cancel');
        $user = $request->user();

        match ($resource) {
            'grns' => $this->grns->cancel($id, $user),
            'production-entries' => $this->production->cancel($id, $user),
            'invoices' => $this->sales->cancelInvoice($id, $user),
            'dispatches' => $this->sales->cancelDispatch($id, $user),
            'reprocess-jobs' => $this->shopFloor->cancelReprocess($id, $user),
            default => $this->resources->cancel($resource, $id, $user),
        };

        return response()->json(['data' => $this->resources->show($resource, $id, $user)]);
    }

    private function authorizeAction(Request $request, string $resource, string $action): void
    {
        $definition = $this->resources->definition($resource);

        abort_if($definition['mode'] === 'lookup', 404);
        abort_unless($request->user()->hasPermissionTo("erp.{$resource}.{$action}"), 403, 'You do not have permission to perform this action.');
    }
}
