<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Access\PermissionService;
use App\Core\Audit\AuditLogger;
use App\Core\Authentication\AuthenticationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function login(LoginRequest $request, AuthenticationService $authentication): Response
    {
        $user = $authentication->authenticate(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->ip(),
            $request->userAgent(),
        );

        if ($request->hasSession()) {
            Auth::guard('web')->login($user, $request->boolean('remember'));
            $request->session()->regenerate();

            return response()->json(['data' => UserResource::make($user)]);
        }

        $token = $user->createToken('erp-api', ['*']);

        return response()->json([
            'data' => UserResource::make($user),
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $currentToken = $request->user()?->currentAccessToken();

        if ($currentToken !== null && method_exists($currentToken, 'delete')) {
            $currentToken->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        Auth::forgetGuards();

        return response()->json(['message' => 'Signed out successfully.']);
    }

    public function me(Request $request, PermissionService $permissions): JsonResponse
    {
        $user = $request->user()->load(['roles.permissions', 'permissions']);

        return response()->json([
            'data' => UserResource::make($user),
            'permissions' => $permissions->permissionCodesFor($user),
        ]);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        Password::sendResetLink($request->validated());

        return response()->json([
            'message' => 'If the account exists, a password reset link has been sent.',
        ], 202);
    }

    public function resetPassword(ResetPasswordRequest $request, AuditLogger $auditLogger): JsonResponse
    {
        $status = Password::reset($request->validated(), function (User $user, string $password) use ($auditLogger): void {
            DB::transaction(function () use ($user, $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();
                $user->tokens()->delete();
            });
            $auditLogger->record($user, 'auth.password.reset', $user);
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return response()->json(['message' => 'Password reset successfully.']);
    }

    public function changePassword(ChangePasswordRequest $request, AuthenticationService $authentication): JsonResponse
    {
        $authentication->changePassword(
            $request->user(),
            $request->string('current_password')->toString(),
            $request->string('password')->toString(),
        );
        Auth::forgetGuards();

        return response()->json(['message' => 'Password changed. Sign in again with your new password.']);
    }
}
