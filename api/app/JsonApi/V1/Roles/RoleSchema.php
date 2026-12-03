<?php

namespace App\JsonApi\V1\Roles;

use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role;
use LaravelJsonApi\Eloquent\Schema;
use App\JsonApi\Filters\QueryFilter;
use LaravelJsonApi\Eloquent\Fields\ID;
use LaravelJsonApi\Eloquent\Fields\Str;
use LaravelJsonApi\Eloquent\Fields\DateTime;
use LaravelJsonApi\Eloquent\Filters\WhereIdIn;
use LaravelJsonApi\Eloquent\Contracts\Paginator;
use LaravelJsonApi\Eloquent\Fields\Relations\HasMany;
use App\JsonApi\V1\PagePagination;

class RoleSchema extends Schema
{
    /**
     * The model the schema corresponds to.
     */
    public static string $model = Role::class;

    /**
     * Get the resource fields.
     */
    public function fields(): array
    {
        return [
            ID::make(),
            Str::make('name')->sortable(),
            DateTime::make('createdAt')->sortable()->readOnly(),
            DateTime::make('updatedAt')->sortable()->readOnly(),
            HasMany::make('permissions')->type('permissions'),
        ];
    }

    /**
     * Get the resource filters.
     */
    public function filters(): array
    {
        return [
            WhereIdIn::make($this),
            QueryFilter::make('query', ['name']),
        ];
    }

    /**
     * Get the resource paginator.
     */
    public function pagination(): ?Paginator
    {
        return PagePagination::make();
    }

    /**
     * The super admin role is never exposed via the API.
     */
    public function indexQuery(?Request $request, Builder $query): Builder
    {
        return $query->where('name', '!=', 'super admin');
    }
}
