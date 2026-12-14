<?php

namespace App\Filament\Dashboard\Resources\Users\Pages;

use App\Filament\Dashboard\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Arr;

/**
 * @property User $record
 */
class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [
            ...$data,
            'dashboard_roles' => $this->record->roles->pluck('name')->intersect(array_keys(UserResource::assignableRoles()))->values()->all(),
            'approval_permissions' => $this->record->getDirectPermissions()->pluck('name')->intersect(array_keys(UserResource::delegableApprovals()))->values()->all(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        UserResource::syncAccess($this->record, $data);

        return Arr::except($data, ['dashboard_roles', 'approval_permissions']);
    }
}
