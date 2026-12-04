<?php

namespace App\Filament\Resources\Users\Pages;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Database\Eloquent\Model;
use Filament\Resources\Pages\CreateRecord;
use App\Filament\Resources\Users\UserResource;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /**
     * is_super_admin is intentionally not mass assignable, so it is set explicitly.
     */
    protected function handleRecordCreation(array $data): Model
    {
        $user = new User(Arr::except($data, ['is_super_admin']));
        $user->forceFill(['is_super_admin' => (bool) ($data['is_super_admin'] ?? false)]);
        $user->save();

        return $user;
    }
}
