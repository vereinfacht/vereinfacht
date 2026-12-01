<?php

namespace App\JsonApi\V1\Users;

use Closure;
use Spatie\Permission\Models\Role;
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
        $userId = $this->model()?->id;

        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($userId)
            ],
            'password' => [
                $this->isCreating() ? 'required' : 'nullable',
                'string',
                'min:8',
                'max:255'
            ],
            'preferredLocale' => ['required', 'string', 'max:2', 'in:en,de'],
            'club' => [$this->isCreating() ? 'required' : 'nullable', JsonApiRule::toOne()],
            'roles' => ['required', JsonApiRule::toMany(), $this->superAdminRoleIsNotAssigned()],
        ];
    }

    /**
     * The super admin role may never be attached to a user via the API.
     */
    private function superAdminRoleIsNotAssigned(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $roleIds = collect($value)->pluck('id')->filter()->all();

            $hasSuperAdmin = Role::whereIn('id', $roleIds)
                ->where('name', 'super admin')
                ->exists();

            if ($hasSuperAdmin) {
                $fail('The super admin role cannot be assigned via the API.');
            }
        };
    }
}
