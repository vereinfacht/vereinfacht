<?php

namespace App\JsonApi\V1\Receipts;

use App\Rules\ClaimableMedia;
use Illuminate\Validation\Rule;
use LaravelJsonApi\Validation\Rule as JsonApiRule;
use LaravelJsonApi\Laravel\Http\Requests\ResourceRequest;

class ReceiptRequest extends ResourceRequest
{
    /**
     * Get the validation rules for the resource.
     */
    public function rules(): array
    {
        return [
            'referenceNumber' => ['nullable', 'string', 'max:255'],
            'receiptType' => ['required', Rule::in(['expense', 'income'])],
            'bookingDate' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'club' => ['required', JsonApiRule::toOne()],
            'financeContact' => [JsonApiRule::toOne()],
            'taxAccount' => [JsonApiRule::toOne()],
            'transactions' => [JsonApiRule::toMany()],
            'media' => [JsonApiRule::toMany(), new ClaimableMedia($this->model())],
        ];
    }
}
