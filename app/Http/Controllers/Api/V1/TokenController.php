<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TokenController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $request->user()->tokens()
                ->orderByDesc('created_at')
                ->get(['id', 'name', 'abilities', 'last_used_at', 'expires_at', 'created_at']),
        ]);
    }

    public function store(Request $request, PermissionService $permissions, AuditLogger $auditLogger): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'abilities' => ['sometimes', 'array'],
            'abilities.*' => ['string', 'distinct', 'exists:permissions,code'],
        ]);

        $user = $request->user();
        $abilities = $data['abilities'] ?? $permissions->permissionCodesFor($user);
        $unauthorizedAbilities = array_diff($abilities, $permissions->permissionCodesFor($user));

        if ($unauthorizedAbilities !== []) {
            throw ValidationException::withMessages([
                'abilities' => 'Tokens may only include permissions currently assigned to your account.',
            ]);
        }

        $token = $user->createToken($data['name'], $abilities);
        $auditLogger->record($user, 'auth.token.created', $user, [], [
            'token_id' => $token->accessToken->getKey(),
            'name' => $token->accessToken->name,
            'abilities' => $token->accessToken->abilities,
        ]);

        return response()->json([
            'data' => [
                'id' => $token->accessToken->getKey(),
                'name' => $token->accessToken->name,
                'abilities' => $token->accessToken->abilities,
                'created_at' => $token->accessToken->created_at,
            ],
            'token' => $token->plainTextToken,
        ], 201);
    }

    public function destroy(Request $request, string $tokenId, AuditLogger $auditLogger): JsonResponse
    {
        $token = $request->user()->tokens()->whereKey($tokenId)->first();

        abort_if($token === null, 404);
        $auditLogger->record($request->user(), 'auth.token.revoked', $request->user(), [
            'token_id' => $token->getKey(),
            'name' => $token->name,
        ]);
        $token->delete();

        return response()->json([], 204);
    }
}
