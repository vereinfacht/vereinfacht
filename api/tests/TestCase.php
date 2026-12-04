<?php

namespace Tests;

use App\Models\Club;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LaravelJsonApi\Testing\MakesJsonApiRequests;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;
    use DatabaseMigrations;
    use MakesJsonApiRequests;

    /**
     * Turn the given user into a (global) super admin. When a club is given, the user
     * additionally becomes club admin of that club (it becomes their default club).
     */
    protected function makeSuperAdmin(User $user, ?Club $club = null): User
    {
        $user->forceFill(['is_super_admin' => true])->save();

        if ($club) {
            setPermissionsTeamId($club);
            $user->assignRole('club admin');
        }

        return $user;
    }
}
