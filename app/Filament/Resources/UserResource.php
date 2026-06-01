<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Support\AdminAccess;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static BackedEnum | string | null $navigationIcon = 'heroicon-o-users';

    protected static string | UnitEnum | null $navigationGroup = 'Hệ thống';

    protected static ?string $navigationLabel = 'Người dùng';

    protected static ?string $modelLabel = 'người dùng';

    protected static ?string $pluralModelLabel = 'Người dùng';

    protected static ?int $navigationSort = 10;

    public static function canAccess(): bool
    {
        return AdminAccess::canAdmin();
    }

    public static function canCreate(): bool
    {
        return AdminAccess::canAdmin();
    }

    public static function canEdit(Model $record): bool
    {
        return AdminAccess::canAdmin();
    }

    public static function canDelete(Model $record): bool
    {
        return AdminAccess::canAdmin();
    }

    public static function canDeleteAny(): bool
    {
        return AdminAccess::canAdmin();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Hồ sơ')
                    ->schema([
                        TextInput::make('name')
                            ->label('Tên đăng nhập')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('display_name')
                            ->label('Tên hiển thị')
                            ->maxLength(100),
                        TextInput::make('username')
                            ->label('Username')
                            ->maxLength(50)
                            ->unique(ignoreRecord: true),
                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->required()
                            ->unique(ignoreRecord: true),
                        TextInput::make('avatar_url')
                            ->label('Avatar URL')
                            ->url()
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Section::make('Quyền và trạng thái')
                    ->schema([
                        Select::make('role')
                            ->label('Vai trò')
                            ->options([
                                'user' => 'User',
                                'moderator' => 'Moderator',
                                'admin' => 'Admin',
                            ])
                            ->required(),
                        Select::make('status')
                            ->label('Trạng thái')
                            ->options([
                                'active' => 'Hoạt động',
                                'suspended' => 'Tạm khóa',
                                'banned' => 'Cấm vĩnh viễn',
                            ])
                            ->required(),
                        Select::make('community_id')
                            ->label('Cộng đồng chính')
                            ->relationship('community', 'name')
                            ->searchable()
                            ->preload(),
                        TextInput::make('password')
                            ->label('Mật khẩu')
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->maxLength(255),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('avatar_url')
                    ->label('Avatar')
                    ->circular()
                    ->defaultImageUrl(fn (User $record): string => 'https://ui-avatars.com/api/?name=' . urlencode($record->display_name ?: $record->name)),
                TextColumn::make('display_name')
                    ->label('Tên')
                    ->placeholder(fn (User $record): string => $record->name)
                    ->searchable(['display_name', 'name'])
                    ->sortable(),
                TextColumn::make('username')
                    ->label('Username')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('role')
                    ->label('Vai trò')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'admin' => 'danger',
                        'moderator' => 'warning',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'suspended' => 'warning',
                        'banned' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('community.name')
                    ->label('Cộng đồng')
                    ->toggleable(),
                TextColumn::make('last_active_at')
                    ->label('Online gần nhất')
                    ->since()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Vai trò')
                    ->options([
                        'user' => 'User',
                        'moderator' => 'Moderator',
                        'admin' => 'Admin',
                    ]),
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options([
                        'active' => 'Hoạt động',
                        'suspended' => 'Tạm khóa',
                        'banned' => 'Cấm',
                    ]),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()->label('Sửa'),
                Action::make('ban')
                    ->label('Cấm')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => $record->status !== 'banned')
                    ->action(fn (User $record) => $record->update(['status' => 'banned'])),
                Action::make('unban')
                    ->label('Mở khóa')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (User $record): bool => $record->status === 'banned')
                    ->action(fn (User $record) => $record->update(['status' => 'active'])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('Xóa'),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['community'])
            ->withTrashed();
    }
}
