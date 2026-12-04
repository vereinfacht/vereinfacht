<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Club;
use App\Models\User;
use App\Models\Member;
use App\Models\Division;
use App\Models\Membership;
use App\Models\FinanceAccount;
use App\Models\MembershipType;
use Spatie\Permission\Models\Role;
use App\Models\DivisionMembershipType;
use Illuminate\Support\Facades\Notification;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class TenantIsolationTest extends TestCase
{
    use DatabaseTransactions;

    private function userWithRole(Club $club, string $role): User
    {
        $user = User::factory()->create();
        setPermissionsTeamId($club);
        $user->assignRole($role);

        return $user;
    }

    public function test_division_membership_type_of_another_club_is_not_found(): void
    {
        $club = Club::factory()->create();
        $otherClub = Club::factory()->create();
        $admin = $this->userWithRole($club, 'club admin');

        $division = Division::factory()->create(['club_id' => $otherClub->id]);
        $membershipType = MembershipType::factory()->create(['club_id' => $otherClub->id]);
        $membershipType->divisions()->attach($division->id, ['monthly_fee' => 0]);
        $pivot = DivisionMembershipType::where('division_id', $division->id)->sole();

        $this
            ->actingAs($admin)
            ->jsonApi()
            ->delete("/api/v1/division-membership-types/{$pivot->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('division_membership_type', ['id' => $pivot->id]);
    }

    public function test_deactivating_finance_account_requires_delete_permission(): void
    {
        $club = Club::factory()->create();
        $role = Role::create(['name' => 'finance editor', 'guard_name' => 'web']);
        $role->givePermissionTo(['view financeAccounts', 'update financeAccounts']);
        $editor = $this->userWithRole($club, 'finance editor');
        $account = FinanceAccount::factory()->create(['club_id' => $club->id]);

        $this
            ->actingAs($editor)
            ->jsonApi()
            ->expects('finance-accounts')
            ->withData([
                'type' => 'finance-accounts',
                'id' => (string) $account->id,
                'attributes' => ['deletedAt' => now()->subMinute()->toJSON()],
            ])
            ->patch("/api/v1/finance-accounts/{$account->id}")
            ->assertStatus(422);

        $this->assertNotSoftDeleted('finance_accounts', ['id' => $account->id]);
    }

    public function test_club_admin_can_still_deactivate_finance_account(): void
    {
        $club = Club::factory()->create();
        $admin = $this->userWithRole($club, 'club admin');
        $account = FinanceAccount::factory()->create(['club_id' => $club->id]);

        $this
            ->actingAs($admin)
            ->jsonApi()
            ->expects('finance-accounts')
            ->withData([
                'type' => 'finance-accounts',
                'id' => (string) $account->id,
                'attributes' => ['deletedAt' => now()->subMinute()->toJSON()],
            ])
            ->patch("/api/v1/finance-accounts/{$account->id}")
            ->assertOk();

        $this->assertSoftDeleted('finance_accounts', ['id' => $account->id]);
    }

    public function test_applying_for_membership_requires_update_permission(): void
    {
        Notification::fake();

        $club = Club::factory()->create();
        $treasurer = $this->userWithRole($club, 'club treasurer');

        $membershipType = MembershipType::factory()->create([
            'club_id' => $club->id,
            'minimum_number_of_members' => 1,
            'maximum_number_of_members' => 3,
        ]);
        $membership = Membership::factory()->create([
            'club_id' => $club->id,
            'owner_member_id' => null,
            'status' => null,
            'membership_type_id' => $membershipType->id,
        ]);
        $owner = Member::factory()->create(['club_id' => $club->id, 'membership_id' => $membership->id]);
        $membership->update(['owner_member_id' => $owner->id]);

        $this
            ->actingAs($treasurer)
            ->jsonApi()
            ->expects('memberships')
            ->withData(['type' => 'memberships', 'id' => (string) $membership->id])
            ->post("/api/v1/memberships/{$membership->id}/-actions/apply")
            ->assertForbidden();

        $this->assertNull($membership->fresh()->status);
    }

    public function test_default_club_is_deterministic(): void
    {
        $lowerClub = Club::factory()->create();
        $higherClub = Club::factory()->create();
        $user = User::factory()->create();

        // assign the higher club first, so insertion order differs from id order
        setPermissionsTeamId($higherClub);
        $user->assignRole('club admin');
        setPermissionsTeamId($lowerClub);
        $user->unsetRelation('roles');
        $user->assignRole('club treasurer');

        $this->assertEquals($lowerClub->id, $user->getDefaultClub()->id);
    }
}
