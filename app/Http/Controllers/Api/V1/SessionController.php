<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Authentication\SessionService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionController extends Controller
{
    public function index(Request $request, SessionService $sessions): JsonResponse
    {
        return response()->json([
            'data' => $sessions->sessionsFor(
                $request->user(),
                $request->hasSession() ? $request->session()->getId() : null,
            ),
        ]);
    }

    public function destroy(Request $request, string $sessionKey, SessionService $sessions): JsonResponse
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $sessionKey) === 1, 404);

        $sessions->terminate(
            $request->user(),
            $sessionKey,
            $request->hasSession() ? $request->session()->getId() : null,
        );

        return response()->json([], 204);
    }
}
