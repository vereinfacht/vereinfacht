<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Club;
use App\Models\Member;
use App\Models\Membership;
use App\Enums\MemberStatusEnum;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use LaravelJsonApi\Core\Responses\DataResponse;
use App\Actions\Membership\ApplyMembershipAction;
use App\Http\Requests\PublicMembershipApplicationRequest;

/**
 * Unauthenticated endpoints for the public membership application form.
 * They replace the former approach of calling the JSON:API with a super admin token.
 */
class PublicClubController extends Controller
{
    private const INCLUDE_PATHS = [
        'divisions',
        'membershipTypes.divisionMembershipTypes.division',
        'paymentPeriods',
    ];

    public function show(string $slug): DataResponse
    {
        $withoutScopes = fn ($query) => $query->withoutGlobalScopes();

        $club = Club::withoutGlobalScopes()
            ->where('slug', $slug)
            ->with([
                'divisions' => $withoutScopes,
                'membershipTypes' => $withoutScopes,
                'membershipTypes.divisionMembershipTypes' => $withoutScopes,
                'membershipTypes.divisionMembershipTypes.division' => $withoutScopes,
                'paymentPeriods' => $withoutScopes,
            ])
            ->firstOrFail();

        return DataResponse::make(collect([$club]))
            ->withServer('v1')
            ->withIncludePaths(self::INCLUDE_PATHS);
    }

    public function apply(PublicMembershipApplicationRequest $request): JsonResponse
    {
        if ($request->isSpam()) {
            // Pretend success without saving anything or sending any email.
            return response()->json(['data' => null], 202);
        }

        $club = $request->club();
        $data = $request->validated();

        $membership = DB::transaction(function () use ($club, $data) {
            $membershipData = $data['membership'];

            $membership = new Membership([
                'bank_iban' => $membershipData['bankIban'],
                'bank_account_holder' => $membershipData['bankAccountHolder'],
                'started_at' => $membershipData['startedAt'],
                'notes' => $membershipData['notes'] ?? null,
                'voluntary_contribution' => $membershipData['voluntaryContribution'] ?? null,
                'membership_type_id' => $membershipData['membershipType']['id'],
            ]);
            $membership->club()->associate($club);
            $membership->paymentPeriod()->associate($membershipData['paymentPeriod']['id'] ?? null);
            $membership->save();

            foreach ($data['members'] as $memberData) {
                $member = new Member([
                    'first_name' => $memberData['firstName'],
                    'last_name' => $memberData['lastName'],
                    'gender' => $memberData['gender'] ?? null,
                    'address' => $memberData['address'],
                    'zip_code' => $memberData['zipCode'],
                    'city' => $memberData['city'],
                    'country' => $memberData['country'],
                    'birthday' => $memberData['birthday'],
                    'phone_number' => $memberData['phoneNumber'] ?? null,
                    'email' => $memberData['email'],
                    'consented_media_publication_at' => ($memberData['hasConsentedMediaPublication'] ?? false) ? now() : null,
                    'status' => MemberStatusEnum::INACTIVE->value,
                ]);
                $member->club()->associate($club);
                $member->membership()->associate($membership);
                $member->save();

                $member->divisions()->sync(collect($memberData['divisions'] ?? [])->pluck('id')->all());

                if (!$membership->owner_member_id) {
                    $membership->owner()->associate($member);
                    $membership->save();
                }
            }

            (new ApplyMembershipAction)->execute($membership->refresh());

            return $membership;
        });

        return response()->json([
            'data' => [
                'type' => 'memberships',
                'id' => (string) $membership->getKey(),
            ],
        ], 201);
    }
}
