<?php

namespace App\JsonApi\V1\Users;

use Closure;
use App\Models\User;
use Illuminate\Validation\Rule;
use LaravelJsonApi\Validation\Rule as JsonApiRule;
use LaravelJsonApi\Laravel\Http\Requests\ResourceRequest;

class UserRequest extends ResourceRequest
{
    /**
     * Get the validation rules for the resource.
     */
    public function rules(): array
    {
        /** @var User|null $target */
        $target = $this->model();
        $isSharedAccount = $this->isSharedAccount($target);

        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($target?->id),
                ...($isSharedAccount ? [$this->emailIsUnchanged($target)] : []),
            ],
            'password' => $isSharedAccount
                ? ['prohibited']
                : [
                    $this->isCreating() ? 'required' : 'nullable',
                    'string',
                    'min:8',
                    'max:255'
                ],
            'preferredLocale' => ['required', 'string', 'max:2', 'in:en,de'],
            'club' => [$this->isCreating() ? 'required' : 'nullable', JsonApiRule::toOne()],
            'roles' => [
                'required',
                JsonApiRule::toMany(),
                ...($target ? [$this->targetBelongsToCurrentClub($target)] : []),
            ],
        ];
    }

    /**
     * Accounts that also belong to other clubs are shared: their credentials
     * may only be changed by the user themself.
     */
    private function isSharedAccount(?User $target): bool
    {
        if (!$target || $this->user()?->is($target)) {
            return false;
        }

        return $target->belongsToOtherClubs(getPermissionsTeamId());
    }

    private function emailIsUnchanged(User $target): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($target) {
            if ($value !== $target->email) {
                $fail('The email of a user who also belongs to other clubs cannot be changed.');
            }
        };
    }

    /**
     * Roles are always synced within the current club, so the user must be part of it.
     */
    private function targetBelongsToCurrentClub(User $target): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($target) {
            if (!$target->belongsToClub(getPermissionsTeamId())) {
                $fail('The user does not belong to the current club.');
            }
        };
    }
}
