<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\FinanceAccount;
use App\Models\Statement;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class StatementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_club_can_only_get_own_statements()
    {
        $club = Club::factory()->create();

        $financeAccount = FinanceAccount::factory()->create([
            'club_id' => $club->id
        ]);
        $statements = Statement::factory()->count(3)->create([
            'club_id' => $club->id,
            'finance_account_id' => $financeAccount->id,
        ]);

        $this
            ->actingAs($club)
            ->jsonApi()
            ->expects('statements')
            ->get('/api/v1/statements')
            ->assertOk()
            ->assertFetchedMany($statements);
    }

    private function clubAdmin(Club $club): User
    {
        $user = User::factory()->create();
        setPermissionsTeamId($club);
        $user->assignRole('club admin');

        return $user;
    }

    private function cashBox(Club $club): FinanceAccount
    {
        return FinanceAccount::factory()->create([
            'club_id' => $club->id,
            'account_type' => 'cash_box',
            'iban' => null,
            'initial_balance' => 0,
        ]);
    }

    private function manualStatementPayload(Club $club, FinanceAccount $account, ?Statement $statement = null): array
    {
        $payload = [
            'type' => 'statements',
            'attributes' => [
                'date' => '2026-01-15',
                'transactionAmount' => '12.50',
                'title' => 'Cash payment',
                'description' => 'Paid in cash',
            ],
            'relationships' => [
                'club' => ['data' => ['type' => 'clubs', 'id' => (string) $club->id]],
                'financeAccount' => ['data' => ['type' => 'finance-accounts', 'id' => (string) $account->id]],
            ],
        ];

        if ($statement) {
            $payload['id'] = (string) $statement->id;
        }

        return $payload;
    }

    public function test_can_create_manual_statement_on_cash_box(): void
    {
        $club = Club::factory()->create();
        $user = $this->clubAdmin($club);
        $cashBox = $this->cashBox($club);

        $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('statements')
            ->withData($this->manualStatementPayload($club, $cashBox))
            ->post('/api/v1/statements')
            ->assertCreated();

        $this->assertDatabaseHas('statements', ['finance_account_id' => $cashBox->id, 'club_id' => $club->id]);
    }

    public function test_cannot_create_manual_statement_on_bank_account(): void
    {
        $club = Club::factory()->create();
        $user = $this->clubAdmin($club);
        $bankAccount = FinanceAccount::factory()->create(['club_id' => $club->id, 'account_type' => 'bank_account']);

        $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('statements')
            ->withData($this->manualStatementPayload($club, $bankAccount))
            ->post('/api/v1/statements')
            ->assertStatus(422);

        $this->assertDatabaseMissing('statements', ['finance_account_id' => $bankAccount->id]);
    }

    public function test_cannot_move_manual_statement_to_bank_account(): void
    {
        $club = Club::factory()->create();
        $user = $this->clubAdmin($club);
        $cashBox = $this->cashBox($club);
        $bankAccount = FinanceAccount::factory()->create(['club_id' => $club->id, 'account_type' => 'bank_account']);

        $statement = Statement::factory()->create([
            'club_id' => $club->id,
            'finance_account_id' => $cashBox->id,
            'statement_type' => 'individual',
        ]);
        Transaction::factory()->create(['statement_id' => $statement->id]);

        $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('statements')
            ->withData($this->manualStatementPayload($club, $bankAccount, $statement))
            ->patch("/api/v1/statements/{$statement->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('statements', ['id' => $statement->id, 'finance_account_id' => $cashBox->id]);
    }

    public function test_can_update_manual_statement_with_frontend_payload(): void
    {
        $club = Club::factory()->create();
        $user = $this->clubAdmin($club);
        $cashBox = $this->cashBox($club);

        $statement = Statement::factory()->create([
            'club_id' => $club->id,
            'finance_account_id' => $cashBox->id,
            'statement_type' => 'individual',
        ]);
        Transaction::factory()->create(['statement_id' => $statement->id]);

        // the web application only sends the financeAccount relationship on update
        $payload = $this->manualStatementPayload($club, $cashBox, $statement);
        unset($payload['relationships']['club']);

        $this
            ->actingAs($user)
            ->jsonApi()
            ->expects('statements')
            ->withData($payload)
            ->patch("/api/v1/statements/{$statement->id}")
            ->assertOk();

        $this->assertDatabaseHas('transactions', ['statement_id' => $statement->id, 'title' => 'Cash payment']);
    }
}
