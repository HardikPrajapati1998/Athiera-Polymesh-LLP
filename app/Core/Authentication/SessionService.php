<?php

namespace App\Core\Authentication;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SessionService
{
    /**
     * @return Collection<int, array{key: string, current: bool, ip_address: ?string, user_agent: ?string, last_activity: ?string}>
     */
    public function sessionsFor(User $user, ?string $currentSessionId): Collection
    {
        if (config('session.driver') !== 'database') {
            return collect();
        }

        return DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $session): array => [
                'key' => hash('sha256', $session->id),
                'current' => $session->id === $currentSessionId,
                'ip_address' => $session->ip_address,
                'user_agent' => $session->user_agent,
                'last_activity' => Carbon::createFromTimestamp((int) $session->last_activity)->toIso8601String(),
            ]);
    }

    public function terminate(User $user, string $sessionKey, ?string $currentSessionId): void
    {
        if (config('session.driver') !== 'database') {
            abort(501, 'Session management requires the database session driver.');
        }

        $session = DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->get(['id']);
        $sessionId = $session->first(fn (object $record): bool => hash_equals(hash('sha256', $record->id), $sessionKey))?->id;

        if ($sessionId === null) {
            abort(404);
        }

        if ($sessionId === $currentSessionId) {
            throw ValidationException::withMessages([
                'session' => 'Use sign out to terminate the current session.',
            ]);
        }

        DB::table('sessions')->where('id', $sessionId)->where('user_id', $user->getKey())->delete();
    }
}
