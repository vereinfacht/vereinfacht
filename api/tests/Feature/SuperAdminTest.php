<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Club;
use App\Models\User;
use App\Models\Member;
use Filament\Facades\Filament;
use Spatie\Permission\Models\Role;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class SuperAdminTest extends TestCase
{
    use DatabaseTransactions;

    public function test_club_scoped_role_row_named_super_admin_does_not_grant_access_to_other_clubs(): void
    {
        $clubA = Club::factory()->create();
        $clubB = Club::factory()->create();
        $foreignMember = Member::factory()->create(['club_id' => $clubB->id]);
        $ownMember = Member::factory()->create(['club_id' => $clubA->id]);

        // e.g. a leftover or wrongly attached role row, scoped to the user's own club
        $role = Role::findOrCreate('super admin', 'web');
        setPermissionsTeamId($clubA);
        $user = User::factory()->create();
        $user->assignRole('club admin');
        $user->assignRole($role);

        $this->assertFalse(User::find($user->id)->isSuperAdmin());
        $this->assertFalse(User::find($user->id)->canAccessPanel(Filament::getPanel('admin')));

        $response = $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('members')
            ->get('/api/v1/members');

        $response->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains((string) $ownMember->id, $ids);
        $this->assertNotContains((string) $foreignMember->id, $ids);
    }

    public function test_super_admin_flag_cannot_be_set_via_api(): void
    {
        $club = Club::factory()->create();
        $admin = User::factory()->create();
        setPermissionsTeamId($club);
        $admin->assignRole('club admin');

        $this
            ->actingAs($admin)
            ->jsonApi()
            ->expects('users')
            ->withData([
                'type' => 'users',
                'attributes' => [
                    'name' => 'Mallory',
                    'email' => 'mallory@example.com',
                    'password' => 'securePassword123',
                    'preferredLocale' => 'de',
                    'isSuperAdmin' => true,
                    'is_super_admin' => true,
                ],
                'relationships' => [
                    'club' => ['data' => ['type' => 'clubs', 'id' => (string) $club->id]],
                    'roles' => ['data' => [['type' => 'roles', 'id' => (string) Role::findByName('club admin', 'web')->id]]],
                ],
            ])
            ->post('/api/v1/users');

        $created = User::withoutGlobalScopes()->where('email', 'mallory@example.com')->first();

        $this->assertTrue($created === null || $created->isSuperAdmin() === false);
    }

    public function test_super_admin_can_access_panel_and_every_tenant(): void
    {
        $clubs = Club::factory()->count(3)->create();
        $user = $this->makeSuperAdmin(User::factory()->create());

        $panel = Filament::getPanel('admin');

        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue($user->canAccessPanel($panel));
        $this->assertEqualsCanonicalizing(
            Club::withoutGlobalScopes()->pluck('id')->all(),
            $user->getTenants($panel)->pluck('id')->all(),
        );

        foreach ($clubs as $club) {
            $this->assertTrue($user->canAccessTenant($club));
        }
    }

    public function test_regular_club_admin_cannot_access_panel(): void
    {
        $club = Club::factory()->create();
        $user = User::factory()->create();
        setPermissionsTeamId($club);
        $user->assignRole('club admin');

        $this->assertFalse($user->isSuperAdmin());
        $this->assertFalse($user->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_super_admin_can_use_api_without_club_roles(): void
    {
        $clubs = Club::factory()->count(2)->create();
        $user = $this->makeSuperAdmin(User::factory()->create());

        $response = $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('clubs')
            ->get('/api/v1/clubs');

        $response->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        foreach ($clubs as $club) {
            $this->assertContains((string) $club->id, $ids);
        }
    }
}
