<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Models\ApiClient;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Works out which role a JSON API request is answered with, and stores it in the request as "api_role":
 * - no token: Guest (what any visitor sees on the website)
 * - a valid token: the role asked for in ?role=, capped at the client's max_role (ApiClient::grantedRole())
 * - a token that isn't valid (revoked, mistyped, expired): 401, so the calling site notices instead of silently getting less
 */
class ResolveApiRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $role = Role::GUEST;

        // "Authorization: Bearer <token>"
        if ($request->bearerToken() !== null) {
            // The sanctum guard hashes the token and looks it up in personal_access_tokens (it also updates last_used_at)
            $client = Auth::guard('sanctum')->user();

            if (! $client instanceof ApiClient) {
                abort(401, 'Invalid API token.');
            }

            $role = $client->grantedRole($request->query('role'));
        }

        $request->attributes->set('api_role', $role);

        return $next($request);
    }
}
