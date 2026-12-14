<?php

namespace App\Filament\Dashboard\Resources\Users;

use App\Enums\AdminRole;
use App\Enums\DashboardRole;
use App\Filament\Dashboard\Resources\Users\Pages\CreateUser;
use App\Filament\Dashboard\Resources\Users\Pages\EditUser;
use App\Filament\Dashboard\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Notifications\Dashboard\DashboardInvitation;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Dashboard accounts, managed by the Head (Manage:DashboardUser). Invite-only:
 * no password here, the user sets it from the emailed link. Only @ozmedianet.com.
 * Offboarding = untick every role (the account stays, sign-in stops).
 *
 * Listeners never show up here, and other roles (admin) are never touched:
 * dashboard roles and approval rights are synced by hand in the pages.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'pengguna';

    protected static ?string $pluralModelLabel = 'Pengguna';

    protected static ?string $slug = 'users';

    /**
     * Not the admin UserPolicy: only the Head manages dashboard accounts, and nobody deletes them here.
     */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $allowed = auth()->user()->can('Manage:DashboardUser')
            && ! in_array($action, ['delete', 'deleteAny', 'forceDelete', 'forceDeleteAny'], true);

        return $allowed ? Response::allow() : Response::deny();
    }

    /**
     * Company mailboxes that hold a dashboard role or belong to a department (so deactivated staff stay listed).
     *
     * @return Builder<User>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('email', 'like', '%@'.DashboardRole::EMAIL_DOMAIN)
            ->where(fn (Builder $query) => $query
                ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', DashboardRole::values()))
                ->orWhereHas('departments'))
            ->with(['roles', 'departments']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Akun')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            // The same check as panel access (User::isDashboardUser()).
                            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                if (! DashboardRole::allowsEmail($value)) {
                                    $fail('Hanya email @'.DashboardRole::EMAIL_DOMAIN.'.');
                                }
                            })
                            ->dehydrateStateUsing(fn (string $state): string => strtolower(trim($state)))
                            ->unique(ignoreRecord: true)
                            ->disabledOn('edit')
                            ->helperText('Hanya email kantor @'.DashboardRole::EMAIL_DOMAIN.'. Link untuk membuat password dikirim ke email ini.'),
                    ]),
                Section::make('Akses')
                    ->columns(2)
                    ->schema([
                        CheckboxList::make('dashboard_roles')
                            ->label('Peran')
                            ->options(fn (): array => self::assignableRoles())
                            ->helperText('Kosongkan semua untuk menonaktifkan akun.'),
                        CheckboxList::make('approval_permissions')
                            ->label('Delegasi hak menyetujui')
                            ->options(fn (): array => self::delegableApprovals())
                            ->helperText('Di luar hak dari perannya.'),
                        CheckboxList::make('departments')
                            ->label('Departemen')
                            ->relationship('departments', 'name')
                            ->required(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable()->weight('medium'),
                TextColumn::make('email')->searchable()->copyable(),
                TextColumn::make('roles.name')
                    ->label('Peran')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => DashboardRole::tryFrom($state)?->getLabel() ?? $state)
                    ->color(fn (string $state): string => DashboardRole::tryFrom($state) ? 'primary' : 'gray')
                    ->placeholder('Nonaktif'),
                TextColumn::make('departments.name')->label('Departemen')->badge()->color('gray'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('resendInvite')
                    ->label('Kirim ulang undangan')
                    ->icon(Heroicon::OutlinedEnvelope)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->action(function (User $record): void {
                        DashboardInvitation::sendTo($record);
                        Notification::make()->success()->title('Undangan dikirim ke '.$record->email)->send();
                    }),
            ]);
    }

    /**
     * Management can only be given by a developer: it can approve sensitive content.
     *
     * @return array<string, string>
     */
    public static function assignableRoles(): array
    {
        return collect(DashboardRole::cases())
            ->reject(fn (DashboardRole $role): bool => $role === DashboardRole::Management && ! auth()->user()->hasRole(AdminRole::Dev->value))
            ->mapWithKeys(fn (DashboardRole $role): array => [$role->value => $role->getLabel()])
            ->all();
    }

    /**
     * Only approval rights the Head holds can be delegated.
     *
     * @return array<string, string>
     */
    public static function delegableApprovals(): array
    {
        return array_filter(
            DashboardRole::approvalPermissions(),
            fn (string $permission): bool => auth()->user()->can($permission),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Sets the user's dashboard roles and delegated approvals to the form's choices,
     * within what the editor may assign; every other role or permission stays.
     *
     * @param  array<string, mixed>  $data
     */
    public static function syncAccess(User $user, array $data): void
    {
        $assignable = array_keys(self::assignableRoles());
        $keep = $user->roles->pluck('name')->reject(fn (string $name): bool => in_array($name, $assignable, true));
        $user->syncRoles([...$keep, ...array_intersect($data['dashboard_roles'] ?? [], $assignable)]);

        $delegable = array_keys(self::delegableApprovals());
        $chosen = array_intersect($data['approval_permissions'] ?? [], $delegable);
        $user->revokePermissionTo(array_values(array_diff(array_intersect($delegable, $user->getDirectPermissions()->pluck('name')->all()), $chosen)));
        $user->givePermissionTo(array_values($chosen));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
