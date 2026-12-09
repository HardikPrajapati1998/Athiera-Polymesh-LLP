<?php

namespace App\Modules\HRMS\Http\Controllers\Api;

use App\Core\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\HRMS\Http\Requests\UserScopeRequest;
use App\Modules\HRMS\Models\UserScope;
use App\Modules\HRMS\Support\HrmsAccessScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserScopeController extends Controller
{
    public function show(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo('hrms.settings.view'), 403);

        return response()->json(['data' => $this->scopesOf($user)]);
    }

    public function update(UserScopeRequest $request, User $user, AuditLogger $auditLogger, HrmsAccessScope $scope): JsonResponse
    {
        DB::transaction(function () use ($request, $user, $auditLogger): void {
            $old = $this->scopesOf($user);
            UserScope::query()->where('user_id', $user->getKey())->delete();

            foreach (collect($request->validated('scopes'))->unique(fn (array $row): string => ($row['company_id'] ?? 'all').'-'.($row['branch_id'] ?? 'all')) as $row) {
                UserScope::query()->create([
                    'user_id' => $user->getKey(),
                    'company_id' => $row['company_id'] ?? null,
                    'branch_id' => $row['branch_id'] ?? null,
                    'created_by' => $request->user()->getKey(),
                ]);
            }

            $auditLogger->record($request->user(), 'hrms.user-scope.updated', $user, ['scopes' => $old], ['scopes' => $this->scopesOf($user)]);
        });
        $scope->flush($user);

        return response()->json(['data' => $this->scopesOf($user)]);
    }

    /**
     * @return list<array{company_id: int|null, branch_id: int|null}>
     */
    private function scopesOf(User $user): array
    {
        return UserScope::query()->where('user_id', $user->getKey())->orderBy('id')->get(['company_id', 'branch_id'])
            ->map(fn (UserScope $row): array => ['company_id' => $row->company_id, 'branch_id' => $row->branch_id])
            ->all();
    }
}
