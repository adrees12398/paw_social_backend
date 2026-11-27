<?php

namespace Modules\Admin\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Least-privilege guard restricting moderation & audit endpoints to staff roles.
 */
class EnsureStaffRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || !$user->isStaff()) {
            return response()->json([
                'code' => 'forbidden',
                'message' => 'Staff moderator or admin privileges are required.',
            ], 403);
        }

        return $next($request);
    }
}
