<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Club;
use App\Models\User;
use Mockery\MockInterface;
use App\Models\FinanceAccount;
use Illuminate\Http\UploadedFile;
use App\Actions\Statement\ImportFile;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class StatementImportTest extends TestCase
{
    use DatabaseTransactions;

    private function clubAdmin(Club $club): User
    {
        $user = User::factory()->create();
        setPermissionsTeamId($club);
        $user->assignRole('club admin');

        return $user;
    }

    private function statementFile(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'statement.txt',
            ":20:STARTUMS\n:25:12345678/0000000001\n"
        );
    }

    public function test_cannot_import_statements_into_finance_account_of_another_club(): void
    {
        $club = Club::factory()->create();
        $otherClub = Club::factory()->create();
        $user = $this->clubAdmin($club);
        $foreignAccount = FinanceAccount::factory()->create(['club_id' => $otherClub->id]);

        $this->mock(ImportFile::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('execute');
        });

        $this
            ->actingAs($user)
            ->postJson('/api/v1/import/statements', [
                'financeAccountId' => (string) $foreignAccount->id,
                'file' => $this->statementFile(),
            ])
            ->assertUnprocessable();

        $this->assertDatabaseMissing('statements', ['finance_account_id' => $foreignAccount->id]);
    }

    public function test_can_import_statements_into_own_finance_account(): void
    {
        $club = Club::factory()->create();
        $user = $this->clubAdmin($club);
        $account = FinanceAccount::factory()->create(['club_id' => $club->id]);

        $this->mock(ImportFile::class, function (MockInterface $mock) use ($account) {
            $mock->shouldReceive('execute')
                ->once()
                ->withArgs(fn($file, FinanceAccount $financeAccount) => $financeAccount->is($account))
                ->andReturn(['total_statements_created' => 1, 'total_statements_skipped' => 0]);
        });

        $this
            ->actingAs($user)
            ->postJson('/api/v1/import/statements', [
                'financeAccountId' => (string) $account->id,
                'file' => $this->statementFile(),
            ])
            ->assertCreated()
            ->assertJson(['total_statements_created' => 1]);
    }
}
