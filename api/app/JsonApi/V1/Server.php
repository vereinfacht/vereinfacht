<?php

namespace App\JsonApi\V1;

use App\Models\Club;
use App\Models\User;
use App\Actions\Media\ClaimUploadedMedia;
use App\Models\Member;
use App\Models\PaymentPeriod;
use App\Models\Receipt;
use App\Models\Division;
use App\Models\Statement;
use App\Models\Membership;
use App\Models\TaxAccount;
use App\Models\Transaction;
use App\Models\FinanceAccount;
use App\Models\FinanceContact;
use App\Models\MembershipType;
use App\Models\Scopes\ClubScope;
use App\Models\DivisionMembershipType;
use App\JsonApi\V1\Clubs\ClubSchema;
use App\JsonApi\V1\Roles\RoleSchema;
use App\JsonApi\V1\Users\UserSchema;
use Illuminate\Support\Facades\Auth;
use App\JsonApi\V1\Media\MediaSchema;
use Illuminate\Database\Eloquent\Model;
use LaravelJsonApi\Core\Document\Error;
use App\JsonApi\V1\Members\MemberSchema;
use App\JsonApi\V1\Receipts\ReceiptSchema;
use App\JsonApi\V1\Divisions\DivisionSchema;
use App\JsonApi\V1\Statements\StatementSchema;
use App\JsonApi\V1\Memberships\MembershipSchema;
use App\JsonApi\V1\Permissions\PermissionSchema;
use App\JsonApi\V1\TaxAccounts\TaxAccountSchema;
use App\JsonApi\V1\Transactions\TransactionSchema;
use LaravelJsonApi\Core\Exceptions\JsonApiException;
use LaravelJsonApi\Core\Server\Server as BaseServer;
use App\JsonApi\V1\PaymentPeriods\PaymentPeriodSchema;
use App\JsonApi\V1\FinanceAccounts\FinanceAccountSchema;
use App\JsonApi\V1\FinanceContacts\FinanceContactSchema;
use App\JsonApi\V1\MembershipTypes\MembershipTypeSchema;
use App\JsonApi\V1\TaxAccountCharts\TaxAccountChartSchema;
use App\JsonApi\V1\DivisionMembershipTypes\DivisionMembershipTypeSchema;

class Server extends BaseServer
{
    /**
     * The base URI namespace for this server.
     */
    protected string $baseUri = '/api/v1';

    /**
     * Bootstrap the server when it is handling an HTTP request.
     */
    public function serving(): void
    {
        Auth::shouldUse('sanctum');

        $this->addClubScope();

        Membership::saving(static function (Membership $membership): void {
            self::handleClubAssociation($membership);
        });

        Member::saving(static function (Member $member): void {
            self::handleClubAssociation($member);
        });

        Division::saving(static function (Division $division): void {
            self::handleClubAssociation($division);
        });

        FinanceAccount::saving(static function (FinanceAccount $financeAccount): void {
            self::handleClubAssociation($financeAccount);
        });

        Transaction::saving(static function (Transaction $transaction): void {
            self::handleClubAssociation($transaction);
        });

        Statement::saving(static function (Statement $statement): void {
            self::handleClubAssociation($statement);
        });

        Receipt::saved(static function (Receipt $receipt): void {
            self::handleMediaAttachment($receipt);
        });

        Member::saved(static function (Member $member): void {
            self::handleMediaAttachment($member);
        });
    }

    /**
     * Attaches uploaded media referenced in the request to the saved model.
     * Only media uploaded by the current user for the current club is claimed,
     * and any invalid reference aborts the save (the save runs in a transaction).
     */
    protected static function handleMediaAttachment(Model $model): void
    {
        $request = request();

        if (!$request->isJson() || !$request->has('data.relationships.media.data')) {
            return;
        }

        $mediaIds = collect($request->input('data.relationships.media.data', []))
            ->pluck('id')
            ->all();

        ClaimUploadedMedia::execute($mediaIds, $model, getPermissionsTeamId(), Auth::user());
    }

    protected static function handleClubAssociation(Model $model)
    {
        $user = Auth::user();
        $club = $model->club;

        if ($club && $user->can('view', $club)) {
            return $model->club()->associate($club->getKey());
        }

        if (!$club && $user instanceof Club) {
            return $model->club()->associate($user->id);
        }

        if (!$club && getPermissionsTeamId()) {
            return $model->club()->associate(getPermissionsTeamId());
        }

        if (!$club) {
            throw new JsonApiException(Error::fromArray([
                'status' => 422,
                'detail' => 'A club relationship is required to save this resource.',
            ]));
        }

        throw new JsonApiException(Error::fromArray([
            'status' => 403,
            'detail' => 'You are not allowed to save a resource for this club.',
        ]));
    }

    /**
     * Get the server's list of schemas.
     */
    protected function allSchemas(): array
    {
        return [
            ClubSchema::class,
            UserSchema::class,
            RoleSchema::class,
            MemberSchema::class,
            ReceiptSchema::class,
            DivisionSchema::class,
            MembershipSchema::class,
            PermissionSchema::class,
            StatementSchema::class,
            TransactionSchema::class,
            PaymentPeriodSchema::class,
            MembershipTypeSchema::class,
            FinanceAccountSchema::class,
            FinanceContactSchema::class,
            DivisionMembershipTypeSchema::class,
            MediaSchema::class,
            TaxAccountSchema::class,
            TaxAccountChartSchema::class,
        ];
    }

    protected function addClubScope(): void
    {
        // To prevent resources for other clubs showing up when
        // indexing (this includes relatable queries) as a club
        // or club admin, remember to add the ClubScope to relevant
        // models. See ClubScope for more information.
        Club::addGlobalScope(new ClubScope);
        User::addGlobalScope(new ClubScope);
        Member::addGlobalScope(new ClubScope);
        Receipt::addGlobalScope(new ClubScope);
        Division::addGlobalScope(new ClubScope);
        Membership::addGlobalScope(new ClubScope);
        Transaction::addGlobalScope(new ClubScope);
        MembershipType::addGlobalScope(new ClubScope);
        FinanceAccount::addGlobalScope(new ClubScope);
        FinanceContact::addGlobalScope(new ClubScope);
        Statement::addGlobalScope(new ClubScope);
        PaymentPeriod::addGlobalScope(new ClubScope);
        TaxAccount::addGlobalScope(new ClubScope);
        DivisionMembershipType::addGlobalScope(new ClubScope);
    }
}
