<?php

namespace App\Rules;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Validation\ValidationRule;
use App\Actions\Media\ClaimUploadedMedia;

/**
 * Ensures every referenced media item may be attached by the current user
 * for the current club. Validates the JSON:API identifiers of a to-many relation.
 */
class ClaimableMedia implements ValidationRule
{
    public function __construct(private readonly ?Model $target = null)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ids = collect($value)
            ->pluck('id')
            ->filter(fn($id) => filled($id))
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            return;
        }

        $actor = auth()->user();
        $clubId = getPermissionsTeamId();

        if (!$actor || !$clubId) {
            $fail('The media references are invalid.');

            return;
        }

        $claimable = ClaimUploadedMedia::query($ids, $clubId, $actor, $this->target)->count();

        if ($claimable !== count($ids)) {
            $fail('The media references are invalid.');
        }
    }
}
