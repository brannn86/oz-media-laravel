<?php

namespace App\Filament\Dashboard\Resources\Users\Pages;

use App\Filament\Dashboard\Resources\Users\UserResource;
use App\Models\User;
use App\Notifications\Dashboard\DashboardInvitation;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * @property User $record
 */
class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /** @var array<string, mixed> */
    private array $access = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->access = Arr::only($data, ['dashboard_roles', 'approval_permissions']);

        // Unusable until they set their own from the invite.
        return [...Arr::except($data, ['dashboard_roles', 'approval_permissions']), 'password' => Str::password(40)];
    }

    protected function afterCreate(): void
    {
        UserResource::syncAccess($this->record, $this->access);
        DashboardInvitation::sendTo($this->record);
    }

    protected function getCreatedNotificationTitle(): string
    {
        return 'Undangan dikirim ke '.$this->record->email;
    }
}
