<?php

namespace App\Http\Middleware;

use Closure;
use App\Models\Club;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Optionally restricts the public club endpoints to trusted clients.
 *
 * When services.public_api.key (PUBLIC_API_KEY) is empty, the endpoints are open.
 * Otherwise a request must either
 *  - send the key in the X-Public-Api-Key header (our Next.js web application), or
 *  - be authenticated with a Sanctum token that belongs to the club of the requested
 *    slug (a club token, a user of that club or a super admin), so clubs can build
 *    their own application forms or tools with their own tokens.
 */
class RestrictPublicApi
{
    public const HEADER = 'X-Public-Api-Key';

    public function handle(Request $request, Closure $next): Response
    {
        $key = config('services.public_api.key');

        if (blank($key) || $this->hasValidKey($request, $key) || $this->isTokenOfClub($request)) {
            return $next($request);
        }

        // 403 for unknown slugs as well, so club slugs cannot be enumerated.
        abort(403);
    }

    private function hasValidKey(Request $request, string $key): bool
    {
        $provided = $request->header(self::HEADER);

        return is_string($provided) && hash_equals($key, $provided);
    }

    private function isTokenOfClub(Request $request): bool
    {
        $actor = Auth::guard('sanctum')->user();

        if (!$actor) {
            return false;
        }

        $club = Club::withoutGlobalScopes()->where('slug', $request->route('slug'))->first();

        if (!$club) {
            return false;
        }

        if ($actor instanceof Club) {
            return $actor->is($club);
        }

        if ($actor instanceof User) {
            return $actor->isSuperAdmin() || $actor->belongsToClub($club->id);
        }

        return false;
    }
}
