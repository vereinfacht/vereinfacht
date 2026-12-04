<?php

namespace App\Filament\Resources\Users\Pages;

use Illuminate\Support\Arr;
use Filament\Actions\DeleteAction;
use Illuminate\Database\Eloquent\Model;
use Filament\Resources\Pages\EditRecord;
use App\Filament\Resources\Users\UserResource;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * is_super_admin is intentionally not mass assignable, so it is set explicitly.
     * The field is absent when disabled (own account), which keeps the current value.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->fill(Arr::except($data, ['is_super_admin']));

        if (array_key_exists('is_super_admin', $data)) {
            $record->forceFill(['is_super_admin' => (bool) $data['is_super_admin']]);
        }

        $record->save();

        return $record;
    }
}
