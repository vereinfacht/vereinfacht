<?php

namespace App\Http\Middleware;

use Closure;
use App\Models\Club;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Contracts\Auth\Authenticatable;

class ClubPermission
{
    public function handle($request, Closure $next)
    {
        $authenticable = Auth::guard('sanctum')->user();

        if (!empty($authenticable)) {
            $clubId = $this->getCurrentPermissionsClubId($authenticable);

            // Super admins are global and may use the API without belonging to a club
            // (e.g. the e2e suite's API token). ClubScope does not restrict them.
            if (!$clubId && !$this->isSuperAdmin($authenticable)) {
                return abort(403);
            }

            setPermissionsTeamId($clubId);
        }

        return $next($request);
    }

    protected function isSuperAdmin(Authenticatable $authenticatable): bool
    {
        return $authenticatable instanceof User && $authenticatable->isSuperAdmin();
    }

    protected function getCurrentPermissionsClubId(Authenticatable $authenticatable)
    {
        // @TODO: let the user choose the club they want to manage
        // Currently: it will be the first club the user is part of.
        // Remember to check the ClubScope for adjustments needed when
        // allowing users to influence the club_id within the session.
        if ($authenticatable instanceof Club) {
            return $authenticatable->id;
        }

        if ($authenticatable instanceof User) {
            return $authenticatable->getDefaultClub()?->id;
        }
    }
}
