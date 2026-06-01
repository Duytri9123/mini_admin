<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CommunityResource\Pages;
use App\Filament\Support\AdminAccess;
use App\Models\Community;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CommunityResource extends Resource
{
    protected static ?string $model = Community::class;

    protected static BackedEnum | string | null $navigationIcon = 'heroicon-o-building-library';

    protected static string | UnitEnum | null $navigationGroup = 'Không gian';

    protected static ?string $navigationLabel = 'Cộng đồng';

    protected static ?string $modelLabel = 'cộng đồng';

    protected static ?string $pluralModelLabel = 'Cộng đồng';

    protected static ?int $navigationSort = 20;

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
                Section::make('Thông tin cộng đồng')
                    ->schema([
                        TextInput::make('name')
                            ->label('Tên cộng đồng')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->label('Slug')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                        Select::make('type')
                            ->label('Loại')
                            ->options(self::typeOptions())
                            ->required(),
                        TextInput::make('banner_url')
                            ->label('Banner URL')
                            ->url()
                            ->maxLength(500),
                    ])
                    ->columns(2),

                Section::make('Vùng phủ')
                    ->schema([
                        TextInput::make('center_lat')
                            ->label('Latitude')
                            ->numeric(),
                        TextInput::make('center_lng')
                            ->label('Longitude')
                            ->numeric(),
                        TextInput::make('geohash5')
                            ->label('Geohash 5')
                            ->maxLength(12),
                        TextInput::make('radius_m')
                            ->label('Bán kính (m)')
                            ->numeric(),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('banner_url')
                    ->label('Banner')
                    ->square()
                    ->height(44),
                TextColumn::make('name')
                    ->label('Cộng đồng')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('Slug')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('type')
                    ->label('Loại')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::typeOptions()[$state] ?? $state)
                    ->color(fn (string $state): string => $state === 'campus' ? 'primary' : 'success'),
                TextColumn::make('members_count')
                    ->label('Thành viên')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('locations_count')
                    ->label('Địa điểm')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('events_count')
                    ->label('Sự kiện')
                    ->numeric()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Loại')
                    ->options(self::typeOptions()),
            ])
            ->headerActions([
                CreateAction::make()->label('Thêm cộng đồng'),
            ])
            ->recordActions([
                EditAction::make()->label('Sửa'),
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
            'index' => Pages\ListCommunities::route('/'),
            'create' => Pages\CreateCommunity::route('/create'),
            'edit' => Pages\EditCommunity::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withCount(['members', 'locations', 'events']);
    }

    /**
     * @return array<string, string>
     */
    private static function typeOptions(): array
    {
        return [
            'campus' => 'Campus',
            'neighborhood' => 'Khu vực',
        ];
    }
}
