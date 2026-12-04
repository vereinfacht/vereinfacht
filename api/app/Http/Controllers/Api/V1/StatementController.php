<?php

namespace App\Http\Controllers\Api\V1;

use DateTime;
use App\Models\Statement;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Classes\StatementIdentifierGenerator;
use LaravelJsonApi\Core\Responses\DataResponse;
use App\Models\FinanceAccount;
use App\JsonApi\V1\Statements\StatementRequest;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\Destroy;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\FetchOne;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\FetchMany;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\FetchRelated;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\FetchRelationship;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\AttachRelationship;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\DetachRelationship;
use LaravelJsonApi\Laravel\Http\Controllers\Actions\UpdateRelationship;

class StatementController extends Controller
{
    use FetchMany;
    use FetchOne;
    use Destroy;
    use FetchRelated;
    use FetchRelationship;
    use UpdateRelationship;
    use AttachRelationship;
    use DetachRelationship;

    public function store(StatementRequest $request): DataResponse
    {
        $data = $request->validated();
        $financeAccount = FinanceAccount::findOrFail($data['financeAccount']['id']);

        return DB::transaction(function () use ($data, $financeAccount) {
            $statement = Statement::create([
                'date' => $data['date'],
                'club_id' => $financeAccount->club_id,
                'finance_account_id' => $financeAccount->id,
                'statement_type' => 'individual',
                'identifier' => $this->generateIdentifier($data),
            ]);

            Transaction::create([
                'title' => $data['title'],
                'description' => $data['description'],
                'valued_at' => $data['date'],
                'booked_at' => $data['date'],
                'amount' => $data['transactionAmount'],
                'currency' => 'EUR',
                'statement_id' => $statement->id,
            ]);

            $statement->load(['transactions', 'financeAccount', 'club']);

            return DataResponse::make($statement);
        });
    }

    public function update(StatementRequest $request, Statement $statement): DataResponse
    {
        $data = $request->validated();
        $financeAccount = FinanceAccount::findOrFail($data['financeAccount']['id']);

        return DB::transaction(function () use ($data, $statement, $financeAccount) {
            $statement->update([
                'date' => $data['date'],
                'finance_account_id' => $financeAccount->id,
                'statement_type' => 'individual',
                'identifier' => $this->generateIdentifier($data),
            ]);

            $transaction = $statement->transactions()->first();
            if ($transaction) {
                $transaction->update([
                    'title' => $data['title'],
                    'description' => $data['description'],
                    'valued_at' => $data['date'],
                    'booked_at' => $data['date'],
                    'amount' => $data['transactionAmount'],
                ]);
            }

            $statement->load(['transactions', 'financeAccount', 'club']);

            return DataResponse::make($statement);
        });
    }

    private function generateIdentifier(array $data): string
    {
        return StatementIdentifierGenerator::generate(
            new DateTime($data['date']),
            $data['transactionAmount'],
            $data['description']
        );
    }
}
