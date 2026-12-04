<?php

namespace App\Http\Controllers;

use Throwable;
use App\Models\FinanceAccount;
use App\Actions\Statement\ImportFile;
use App\Http\Requests\ImportStatementsRequest;

class StatementController extends Controller
{
    public function __construct(
        private ImportFile $fileImport
    ) {}

    public function import(ImportStatementsRequest $request)
    {
        // This route is not handled by the JSON:API server, so the ClubScope is
        // not applied here: always restrict the lookup to the current club.
        $financeAccount = FinanceAccount::query()
            ->where('club_id', getPermissionsTeamId())
            ->find($request->input('financeAccountId'));

        if (!$financeAccount) {
            return response()->json(['error' => 'Finance account not found'], 404);
        }

        $this->authorize('view', $financeAccount);

        try {
            $action = $this->fileImport->execute($request->file('file'), $financeAccount);
        } catch (Throwable $th) {
            return response()->json([
                'errors' => $th->getMessage(),
            ], 500, ['Content-Type' => 'application/vnd.api+json']);
        }

        return response()->json([
            'total_statements_created' => $action['total_statements_created'],
            'total_statements_skipped' => $action['total_statements_skipped'],
        ], 201, ['Content-Type' => 'application/vnd.api+json']);
    }
}
