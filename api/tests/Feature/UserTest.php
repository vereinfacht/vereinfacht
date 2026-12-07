<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Club;
use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class UserTest extends TestCase
{
    use DatabaseTransactions;

    private function setupClubAndAdmin(): array
    {
        $club = Club::factory()->create();
        setPermissionsTeamId($club);

        $user = User::factory()->create();
        $user->assignRole('club admin');

        return [$club, $user];
    }

    private function createUserRequestData(Club $club, array $overrides = []): array
    {
        $defaultData = [
            'data' => [
                'type' => 'users',
                'attributes' => [
                    'name' => 'John Doe',
                    'email' => 'john.doe@example.com',
                    'password' => 'securePassword123',
                    'preferredLocale' => 'de'
                ],
                'relationships' => [
                    'club' => [
                        'data' => [
                            'type' => 'clubs',
                            'id' => (string) $club->getKey()
                        ]
                    ],
                    'roles' => [
                        'data' => [
                            [
                                'type' => 'roles',
                                'id' => '3'
                            ]
                        ]
                    ]
                ]
            ]
        ];

        return array_merge_recursive($defaultData, $overrides);
    }

    public function test_club_can_only_get_own_users(): void
    {
        $otherClub = Club::factory()->create();
        $otherUser = User::factory()->create();

        setPermissionsTeamId($otherClub);
        $otherUser->assignRole('club admin');

        $club = Club::factory()->create();
        setPermissionsTeamId($club);

        // for some reason the application crashes, when assigning roles within
        // a collections each() callback.
        for ($i = 0; $i < 2; $i++) {
            User::factory()->create([
                'name' => 'user1'
            ])->assignRole('club admin');
        }
        $users = User::where('name', 'user1')->get();

        $response = $this
            ->actingAs($club)
            ->jsonApi()
            ->expects('users')
            ->get('/api/v1/users');

        $response
            ->assertOk()
            ->assertFetchedMany($users)
            ->assertJsonMissing([
                'data' => [
                    [
                        'type' => 'users',
                        'id' => $otherUser->getKey(),
                    ],
                ],
            ]);
    }

    public function test_admin_can_create_new_user_with_roles(): void
    {
        [$club, $user] = $this->setupClubAndAdmin();
        $requestData = $this->createUserRequestData($club);

        $response = $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('users')
            ->withData($requestData['data'])
            ->post('/api/v1/users');

        $response
            ->assertCreated()
            ->assertJson([
                'data' => [
                    'type' => 'users',
                    'attributes' => [
                        'name' => 'John Doe',
                        'email' => 'john.doe@example.com',
                        'preferredLocale' => 'de'
                    ]
                ]
            ]);

        $response = $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('users')
            ->includePaths('roles')
            ->get('/api/v1/users/' . $response->json('data.id'));

        $response
            ->assertOk()
            ->assertJson([
                'data' => [
                    'type' => 'users',
                    'id' => $response->json('data.id'),
                    'relationships' => [
                        'roles' => [
                            'data' => [
                                [
                                    'type' => 'roles',
                                    'id' => '3'
                                ]
                            ]
                        ]
                    ]
                ]
            ]);
    }

    public function test_admin_can_update_user_with_roles(): void
    {
        [$club, $user] = $this->setupClubAndAdmin();
        $requestData = $this->createUserRequestData($club);

        $response = $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('users')
            ->withData($requestData['data'])
            ->post('/api/v1/users');


        $userId = $response->json('data.id');

        $updateRequestData = [
            'data' => [
                'type' => 'users',
                'id' => $userId,
                'attributes' => [
                    'name' => 'Jahne Doe',
                    'email' => 'john.doe@example.com',
                    'preferredLocale' => 'en'
                ],
                'relationships' => [
                    'roles' => [
                        'data' => [
                            [
                                'type' => 'roles',
                                'id' => '2'
                            ]
                        ]
                    ]
                ]
            ]
        ];

        $updateResponse = $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('users')
            ->withData($updateRequestData['data'])
            ->patch("/api/v1/users/{$userId}");

        $updateResponse
            ->assertOk()
            ->assertJson([
                'data' => [
                    'type' => 'users',
                    'id' => $userId,
                    'attributes' => [
                        'name' => 'Jahne Doe',
                        'preferredLocale' => 'en'
                    ]
                ]
            ]);

        $response = $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('users')
            ->includePaths('roles')
            ->get("/api/v1/users/{$userId}");
        $response
            ->assertOk()
            ->assertJson([
                'data' => [
                    'type' => 'users',
                    'id' => $userId,
                    'relationships' => [
                        'roles' => [
                            'data' => [
                                [
                                    'type' => 'roles',
                                    'id' => '2'
                                ]
                            ]
                        ]
                    ]
                ]
            ]);
    }

    public function test_super_admin_role_no_longer_exists(): void
    {
        [$club, $user] = $this->setupClubAndAdmin();

        $response = $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('roles')
            ->get('/api/v1/roles');

        $response->assertOk();
        $this->assertNotContains('super admin', collect($response->json('data'))->pluck('attributes.name')->all());
        $this->assertContains('club admin', collect($response->json('data'))->pluck('attributes.name')->all());
    }

    /**
     * A super admin who also holds a regular role in the given club, so the club scope
     * alone would not hide them.
     */
    private function createSuperAdminInClub(Club $club): User
    {
        return $this->makeSuperAdmin(User::factory()->create(), $club);
    }

    public function test_club_admin_cannot_see_super_admin_user(): void
    {
        [$club, $user] = $this->setupClubAndAdmin();
        $superAdmin = $this->createSuperAdminInClub($club);
        setPermissionsTeamId($club);

        $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('users')
            ->get("/api/v1/users/{$superAdmin->id}")
            ->assertNotFound();

        $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('users')
            ->get('/api/v1/users')
            ->assertOk()
            ->assertJsonMissing(['id' => (string) $superAdmin->id]);
    }

    public function test_club_admin_cannot_update_super_admin_user(): void
    {
        [$club, $user] = $this->setupClubAndAdmin();
        $superAdmin = $this->createSuperAdminInClub($club);
        setPermissionsTeamId($club);
        $originalName = $superAdmin->name;

        $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('users')
            ->withData([
                'type' => 'users',
                'id' => (string) $superAdmin->id,
                'attributes' => [
                    'name' => 'Hijacked',
                    'email' => $superAdmin->email,
                    'preferredLocale' => 'de',
                ],
                'relationships' => [
                    'roles' => ['data' => [['type' => 'roles', 'id' => '3']]],
                ],
            ])
            ->patch("/api/v1/users/{$superAdmin->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('users', ['id' => $superAdmin->id, 'name' => $originalName]);
        $this->assertDatabaseHas('model_has_roles', ['model_id' => $superAdmin->id]);
    }

    public function test_club_admin_cannot_delete_super_admin_user(): void
    {
        [$club, $user] = $this->setupClubAndAdmin();
        $superAdmin = $this->createSuperAdminInClub($club);
        setPermissionsTeamId($club);

        $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('users')
            ->delete("/api/v1/users/{$superAdmin->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('users', ['id' => $superAdmin->id]);
    }

    public function test_user_policy_denies_club_users_to_manage_super_admin(): void
    {
        [$club, $user] = $this->setupClubAndAdmin();
        $superAdmin = $this->createSuperAdminInClub($club);
        setPermissionsTeamId($club);

        $policy = new UserPolicy();

        $this->assertFalse($policy->view($user, $superAdmin));
        $this->assertFalse($policy->update($user, $superAdmin));
        $this->assertFalse($policy->delete($user, $superAdmin));
        $this->assertFalse($policy->view($club, $superAdmin));
        $this->assertFalse($policy->update($club, $superAdmin));
        $this->assertFalse($policy->delete($club, $superAdmin));
    }

    public function test_club_admin_can_still_see_regular_club_user(): void
    {
        [$club, $user] = $this->setupClubAndAdmin();
        $this->createSuperAdminInClub($club);
        setPermissionsTeamId($club);

        $regular = User::factory()->create();
        $regular->assignRole('club admin');
        setPermissionsTeamId($club);

        $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('users')
            ->get("/api/v1/users/{$regular->id}")
            ->assertOk();
    }

    /**
     * Club admin of club A plus a user who is club admin in A and treasurer in club B.
     *
     * @return array{0: Club, 1: Club, 2: User, 3: User}
     */
    private function setupSharedUser(): array
    {
        $clubA = Club::factory()->create();
        $clubB = Club::factory()->create();

        setPermissionsTeamId($clubA);
        $admin = User::factory()->create();
        $admin->assignRole('club admin');
        $shared = User::factory()->create(['email' => 'shared@example.com']);
        $shared->assignRole('club admin');

        setPermissionsTeamId($clubB);
        $shared->unsetRelation('roles');
        $shared->assignRole('club treasurer');

        setPermissionsTeamId($clubA);

        return [$clubA, $clubB, $admin, User::find($shared->id)];
    }

    private function userUpdatePayload(User $user, array $attributes, array $roleNames): array
    {
        return [
            'type' => 'users',
            'id' => (string) $user->id,
            'attributes' => array_merge([
                'name' => $user->name,
                'email' => $user->email,
                'preferredLocale' => 'de',
            ], $attributes),
            'relationships' => [
                'roles' => [
                    'data' => array_map(
                        fn(string $name) => ['type' => 'roles', 'id' => (string) Role::findByName($name, 'web')->id],
                        $roleNames,
                    ),
                ],
            ],
        ];
    }

    public function test_club_admin_cannot_change_email_of_user_belonging_to_another_club(): void
    {
        [, , $admin, $shared] = $this->setupSharedUser();

        $this
            ->actingAs($admin)
            ->jsonApi()
            ->expects('users')
            ->withData($this->userUpdatePayload($shared, ['email' => 'attacker@example.com'], ['club admin']))
            ->patch("/api/v1/users/{$shared->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('users', ['id' => $shared->id, 'email' => 'shared@example.com']);
    }

    public function test_club_admin_cannot_change_password_of_user_belonging_to_another_club(): void
    {
        [, , $admin, $shared] = $this->setupSharedUser();
        $originalHash = $shared->password;

        $this
            ->actingAs($admin)
            ->jsonApi()
            ->expects('users')
            ->withData($this->userUpdatePayload($shared, ['password' => 'attackerPassword123'], ['club admin']))
            ->patch("/api/v1/users/{$shared->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('users', ['id' => $shared->id, 'password' => $originalHash]);
        $this->assertFalse(Hash::check('attackerPassword123', $originalHash));
    }

    public function test_club_admin_cannot_delete_user_belonging_to_another_club(): void
    {
        [, , $admin, $shared] = $this->setupSharedUser();

        $this
            ->actingAs($admin)
            ->jsonApi()
            ->delete("/api/v1/users/{$shared->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $shared->id]);
    }

    public function test_club_admin_can_change_roles_of_shared_user_within_own_club_only(): void
    {
        [$clubA, $clubB, $admin, $shared] = $this->setupSharedUser();

        $this
            ->actingAs($admin)
            ->jsonApi()
            ->expects('users')
            ->withData($this->userUpdatePayload($shared, [], ['club treasurer']))
            ->patch("/api/v1/users/{$shared->id}")
            ->assertOk();

        $treasurer = Role::findByName('club treasurer', 'web');
        $clubAdmin = Role::findByName('club admin', 'web');

        $this->assertDatabaseHas('model_has_roles', ['model_id' => $shared->id, 'club_id' => $clubA->id, 'role_id' => $treasurer->id]);
        $this->assertDatabaseMissing('model_has_roles', ['model_id' => $shared->id, 'club_id' => $clubA->id, 'role_id' => $clubAdmin->id]);
        $this->assertDatabaseHas('model_has_roles', ['model_id' => $shared->id, 'club_id' => $clubB->id, 'role_id' => $treasurer->id]);
    }

    public function test_club_admin_can_still_change_email_of_single_club_user(): void
    {
        [$club, $admin] = $this->setupClubAndAdmin();
        $single = User::factory()->create();
        $single->assignRole('club treasurer');
        setPermissionsTeamId($club);

        $this
            ->actingAs($admin)
            ->jsonApi()
            ->expects('users')
            ->withData($this->userUpdatePayload($single, ['email' => 'renamed@example.com'], ['club treasurer']))
            ->patch("/api/v1/users/{$single->id}")
            ->assertOk();

        $this->assertDatabaseHas('users', ['id' => $single->id, 'email' => 'renamed@example.com']);
    }

    public function test_user_update_response_only_contains_roles_of_current_club(): void
    {
        [, , $admin, $shared] = $this->setupSharedUser();

        $response = $this
            ->actingAs($admin)
            ->jsonApi()
            ->expects('users')
            ->includePaths('roles')
            ->withData($this->userUpdatePayload($shared, [], ['club admin']))
            ->patch("/api/v1/users/{$shared->id}");

        $response->assertOk();

        $roleIds = collect($response->json('data.relationships.roles.data'))->pluck('id')->all();

        $this->assertEquals([(string) Role::findByName('club admin', 'web')->id], $roleIds);
    }

    public function test_super_admin_cannot_update_roles_of_user_outside_current_club(): void
    {
        $clubA = Club::factory()->create();
        $clubB = Club::factory()->create();
        $superAdmin = $this->makeSuperAdmin(User::factory()->create(), $clubA);

        setPermissionsTeamId($clubB);
        $target = User::factory()->create();
        $target->assignRole('club admin');

        $this
            ->actingAs($superAdmin)
            ->jsonApi()
            ->expects('users')
            ->withData($this->userUpdatePayload($target, [], ['club treasurer']))
            ->patch("/api/v1/users/{$target->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('model_has_roles', [
            'model_id' => $target->id,
            'club_id' => $clubB->id,
            'role_id' => Role::findByName('club admin', 'web')->id,
        ]);
        $this->assertDatabaseMissing('model_has_roles', ['model_id' => $target->id, 'club_id' => $clubA->id]);
    }
}
