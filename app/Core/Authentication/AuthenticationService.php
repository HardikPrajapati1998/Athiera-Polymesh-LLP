<?php

namespace App\Core\Authentication;

use App\Core\Audit\AuditLogger;
use App\Models\User;
use App\Models\UserLoginEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthenticationService
{
    public function __construct(private AuditLogger $auditLogger) {}

    public function authenticate(string $email, string $password, ?string $ipAddress, ?string $userAgent): User
    {
        $email = Str::lower(trim($email));
        $user = User::query()->where('email', $email)->first();
        $successful = $user !== null && $user->is_active && Hash::check($password, $user->password);

        UserLoginEvent::query()->create([
            'user_id' => $user?->getKey(),
            'email' => $email,
            'successful' => $successful,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'occurred_at' => now(),
        ]);

        if (! $successful) {
            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        DB::transaction(function () use ($user): void {
            $user->forceFill(['last_login_at' => now()])->save();
        });

        return $user;
    }

    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The current password is incorrect.',
            ]);
        }

        DB::transaction(function () use ($user, $newPassword): void {
            $user->update(['password' => $newPassword]);
            $user->tokens()->delete();
            $this->auditLogger->record($user, 'auth.password.changed', $user);
        });
    }
}
