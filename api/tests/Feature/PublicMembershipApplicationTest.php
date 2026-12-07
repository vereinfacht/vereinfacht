<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Club;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use App\Notifications\ApplicationReceived;
use App\Models\Member;
use App\Models\Division;
use App\Models\Membership;
use App\Models\PaymentPeriod;
use App\Models\MembershipType;
use App\Enums\MemberStatusEnum;
use App\Enums\MembershipStatusEnum;
use Illuminate\Support\Facades\Notification;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class PublicMembershipApplicationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        // Open by default; individual tests enable the restriction.
        config(['services.public_api.key' => null]);
    }

    /**
     * @return array{0: Club, 1: MembershipType, 2: PaymentPeriod, 3: Division}
     */
    private function createApplicableClub(): array
    {
        $club = Club::factory()->create();
        $membershipType = MembershipType::factory()->create([
            'club_id' => $club->id,
            'minimum_number_of_members' => 1,
            'maximum_number_of_members' => 2,
        ]);
        $paymentPeriod = PaymentPeriod::factory()->create();
        $club->paymentPeriods()->attach($paymentPeriod);
        $division = Division::factory()->create(['club_id' => $club->id]);
        $membershipType->divisions()->attach($division->id, ['monthly_fee' => 0]);

        return [$club, $membershipType, $paymentPeriod, $division];
    }

    private function memberPayload(Division $division, string $email): array
    {
        return [
            'firstName' => 'Jane',
            'lastName' => 'Doe',
            'gender' => 'female',
            'address' => 'Main Street 1',
            'zipCode' => '12345',
            'city' => 'Flensburg',
            'country' => 'DE',
            'birthday' => '2000-01-01',
            'phoneNumber' => '0123456789',
            'email' => $email,
            'hasConsentedMediaPublication' => true,
            'divisions' => [['id' => (string) $division->id]],
        ];
    }

    private function applicationPayload(MembershipType $type, PaymentPeriod $period, Division $division, array $membershipOverrides = []): array
    {
        return [
            'membership' => array_merge([
                'bankIban' => 'DE89370400440532013000',
                'bankAccountHolder' => 'Jane Doe',
                'startedAt' => now()->addMonth()->startOfMonth()->toDateString(),
                'membershipType' => ['id' => (string) $type->id],
                'paymentPeriod' => ['id' => (string) $period->id],
            ], $membershipOverrides),
            'members' => [
                $this->memberPayload($division, 'jane@example.com'),
                $this->memberPayload($division, 'john@example.com'),
            ],
        ];
    }

    public function test_anyone_can_fetch_public_club_data_by_slug(): void
    {
        [$club] = $this->createApplicableClub();

        $response = $this->getJson("/api/v1/public/clubs/{$club->slug}");

        $response
            ->assertOk()
            ->assertJsonPath('data.0.id', (string) $club->id)
            ->assertJsonPath('data.0.attributes.slug', $club->slug);

        $includedTypes = collect($response->json('included'))->pluck('type')->unique()->values()->all();

        $this->assertContains('divisions', $includedTypes);
        $this->assertContains('membership-types', $includedTypes);
        $this->assertContains('payment-periods', $includedTypes);
        $this->assertNotContains('finance-accounts', $includedTypes);
    }

    public function test_public_club_data_returns_not_found_for_unknown_slug(): void
    {
        $this->getJson('/api/v1/public/clubs/does-not-exist')->assertNotFound();
    }

    public function test_anyone_can_apply_for_membership(): void
    {
        [$club, $type, $period, $division] = $this->createApplicableClub();

        $this
            ->postJson(
                "/api/v1/public/clubs/{$club->slug}/membership-applications",
                $this->applicationPayload($type, $period, $division),
            )
            ->assertCreated();

        $membership = Membership::where('club_id', $club->id)->sole();

        $this->assertEquals(MembershipStatusEnum::APPLIED->value, $membership->status);
        $this->assertEquals($type->id, $membership->membership_type_id);
        $this->assertEquals($period->id, $membership->payment_period_id);
        $this->assertNotNull($membership->owner_member_id);

        $members = Member::where('membership_id', $membership->id)->get();
        $this->assertCount(2, $members);

        foreach ($members as $member) {
            $this->assertEquals($club->id, $member->club_id);
            $this->assertEquals(MemberStatusEnum::INACTIVE->value, $member->status);
            $this->assertTrue($member->divisions()->whereKey($division->id)->exists());
        }
    }

    public function test_application_ignores_status_and_club_from_request_body(): void
    {
        [$club, $type, $period, $division] = $this->createApplicableClub();
        $otherClub = Club::factory()->create();

        $payload = $this->applicationPayload($type, $period, $division, ['status' => 'active']);
        $payload['clubId'] = (string) $otherClub->id;
        $payload['membership']['club'] = ['id' => (string) $otherClub->id];

        $this
            ->postJson("/api/v1/public/clubs/{$club->slug}/membership-applications", $payload)
            ->assertCreated();

        $membership = Membership::sole();

        $this->assertEquals($club->id, $membership->club_id);
        $this->assertEquals(MembershipStatusEnum::APPLIED->value, $membership->status);
        $this->assertEquals(0, Member::where('club_id', $otherClub->id)->count());
    }

    public function test_application_rejects_membership_type_of_another_club(): void
    {
        [$club, , $period, $division] = $this->createApplicableClub();
        [, $foreignType] = $this->createApplicableClub();

        $this
            ->postJson(
                "/api/v1/public/clubs/{$club->slug}/membership-applications",
                $this->applicationPayload($foreignType, $period, $division),
            )
            ->assertUnprocessable();

        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseCount('members', 0);
    }

    public function test_application_rejects_payment_period_not_offered_by_club(): void
    {
        [$club, $type, , $division] = $this->createApplicableClub();
        $unofferedPeriod = PaymentPeriod::factory()->create();

        $this
            ->postJson(
                "/api/v1/public/clubs/{$club->slug}/membership-applications",
                $this->applicationPayload($type, $unofferedPeriod, $division),
            )
            ->assertUnprocessable();

        $this->assertDatabaseCount('memberships', 0);
    }

    public function test_application_rejects_division_of_another_club(): void
    {
        [$club, $type, $period] = $this->createApplicableClub();
        [, , , $foreignDivision] = $this->createApplicableClub();

        $this
            ->postJson(
                "/api/v1/public/clubs/{$club->slug}/membership-applications",
                $this->applicationPayload($type, $period, $foreignDivision),
            )
            ->assertUnprocessable();

        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseCount('members', 0);
    }

    public function test_application_rejects_wrong_number_of_members(): void
    {
        [$club, $type, $period, $division] = $this->createApplicableClub();

        $payload = $this->applicationPayload($type, $period, $division);
        $payload['members'][] = $this->memberPayload($division, 'third@example.com');

        $this
            ->postJson("/api/v1/public/clubs/{$club->slug}/membership-applications", $payload)
            ->assertUnprocessable();

        $this->assertDatabaseCount('memberships', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | Honeypot
    |--------------------------------------------------------------------------
    */

    public function test_filled_honeypot_is_accepted_silently_without_saving(): void
    {
        [$club, $type, $period, $division] = $this->createApplicableClub();

        $payload = $this->applicationPayload($type, $period, $division);
        $payload['honeypot'] = 'https://spam.example.com';

        $this
            ->postJson("/api/v1/public/clubs/{$club->slug}/membership-applications", $payload)
            ->assertStatus(202);

        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseCount('members', 0);
        Notification::assertNothingSent();
    }

    public function test_empty_honeypot_does_not_block_application(): void
    {
        [$club, $type, $period, $division] = $this->createApplicableClub();

        $payload = $this->applicationPayload($type, $period, $division);
        $payload['honeypot'] = '';

        $this
            ->postJson("/api/v1/public/clubs/{$club->slug}/membership-applications", $payload)
            ->assertCreated();

        Notification::assertSentTo(Member::all(), ApplicationReceived::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Optional restriction to trusted clients (PUBLIC_API_KEY)
    |--------------------------------------------------------------------------
    */

    private function restrictPublicApi(): string
    {
        config(['services.public_api.key' => 'test-public-api-key']);

        return 'test-public-api-key';
    }

    public function test_restricted_public_api_rejects_requests_without_key(): void
    {
        $this->restrictPublicApi();
        [$club, $type, $period, $division] = $this->createApplicableClub();

        $this->getJson("/api/v1/public/clubs/{$club->slug}")->assertForbidden();
        $this
            ->postJson(
                "/api/v1/public/clubs/{$club->slug}/membership-applications",
                $this->applicationPayload($type, $period, $division),
            )
            ->assertForbidden();

        $this->assertDatabaseCount('memberships', 0);
    }

    public function test_restricted_public_api_rejects_wrong_key(): void
    {
        $this->restrictPublicApi();
        [$club] = $this->createApplicableClub();

        $this
            ->getJson("/api/v1/public/clubs/{$club->slug}", ['X-Public-Api-Key' => 'wrong'])
            ->assertForbidden();
    }

    public function test_restricted_public_api_does_not_reveal_unknown_slugs(): void
    {
        $this->restrictPublicApi();

        $this->getJson('/api/v1/public/clubs/does-not-exist')->assertForbidden();
    }

    public function test_restricted_public_api_accepts_valid_key(): void
    {
        $key = $this->restrictPublicApi();
        [$club, $type, $period, $division] = $this->createApplicableClub();
        $headers = ['X-Public-Api-Key' => $key];

        $this->getJson("/api/v1/public/clubs/{$club->slug}", $headers)->assertOk();
        $this
            ->postJson(
                "/api/v1/public/clubs/{$club->slug}/membership-applications",
                $this->applicationPayload($type, $period, $division),
                $headers,
            )
            ->assertCreated();
    }

    public function test_restricted_public_api_accepts_token_of_the_club_itself(): void
    {
        $this->restrictPublicApi();
        [$club, $type, $period, $division] = $this->createApplicableClub();

        Sanctum::actingAs($club);

        $this->getJson("/api/v1/public/clubs/{$club->slug}")->assertOk();
        $this
            ->postJson(
                "/api/v1/public/clubs/{$club->slug}/membership-applications",
                $this->applicationPayload($type, $period, $division),
            )
            ->assertCreated();
    }

    public function test_restricted_public_api_rejects_token_of_another_club(): void
    {
        $this->restrictPublicApi();
        [$club, $type, $period, $division] = $this->createApplicableClub();
        $otherClub = Club::factory()->create();

        Sanctum::actingAs($otherClub);

        $this->getJson("/api/v1/public/clubs/{$club->slug}")->assertForbidden();
        $this
            ->postJson(
                "/api/v1/public/clubs/{$club->slug}/membership-applications",
                $this->applicationPayload($type, $period, $division),
            )
            ->assertForbidden();

        $this->assertDatabaseCount('memberships', 0);
    }

    public function test_restricted_public_api_accepts_token_of_a_club_user(): void
    {
        $this->restrictPublicApi();
        [$club] = $this->createApplicableClub();

        $user = User::factory()->create();
        setPermissionsTeamId($club);
        $user->assignRole('club admin');

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/public/clubs/{$club->slug}")->assertOk();
    }

    public function test_restricted_public_api_rejects_token_of_a_user_of_another_club(): void
    {
        $this->restrictPublicApi();
        [$club] = $this->createApplicableClub();
        $otherClub = Club::factory()->create();

        $user = User::factory()->create();
        setPermissionsTeamId($otherClub);
        $user->assignRole('club admin');

        Sanctum::actingAs($user);

        $this->getJson("/api/v1/public/clubs/{$club->slug}")->assertForbidden();
    }

    public function test_restricted_public_api_accepts_super_admin_token(): void
    {
        $this->restrictPublicApi();
        [$club] = $this->createApplicableClub();

        Sanctum::actingAs($this->makeSuperAdmin(User::factory()->create()));

        $this->getJson("/api/v1/public/clubs/{$club->slug}")->assertOk();
    }
}
