<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LocationResource\Pages;
use App\Filament\Support\AdminAccess;
use App\Models\Location;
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

class LocationResource extends Resource
{
    protected static ?string $model = Location::class;

    protected static BackedEnum | string | null $navigationIcon = 'heroicon-o-map-pin';

    protected static string | UnitEnum | null $navigationGroup = 'Không gian';

    protected static ?string $navigationLabel = 'Địa điểm';

    protected static ?string $modelLabel = 'địa điểm';

    protected static ?string $pluralModelLabel = 'Địa điểm';

    protected static ?int $navigationSort = 10;

    public static function canAccess(): bool
    {
        return AdminAccess::canModerate();
    }

    public static function canCreate(): bool
    {
        return AdminAccess::canModerate();
    }

    public static function canEdit(Model $record): bool
    {
        return AdminAccess::canModerate();
    }

    public static function canDelete(Model $record): bool
    {
        return AdminAccess::canModerate();
    }

    public static function canDeleteAny(): bool
    {
        return AdminAccess::canModerate();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Thông tin địa điểm')
                    ->schema([
                        TextInput::make('name')
                            ->label('Tên địa điểm')
                            ->required()
                            ->maxLength(255),
                        Select::make('category')
                            ->label('Danh mục')
                            ->options(self::categoryOptions())
                            ->required(),
                        Select::make('community_id')
                            ->label('Cộng đồng')
                            ->relationship('community', 'name')
                            ->searchable()
                            ->preload(),
                        TextInput::make('thumbnail_url')
                            ->label('Ảnh đại diện')
                            ->url()
                            ->maxLength(500),
                    ])
                    ->columns(2),

                Section::make('Tọa độ và geohash')
                    ->schema([
                        TextInput::make('lat')
                            ->label('Latitude')
                            ->numeric()
                            ->required(),
                        TextInput::make('lng')
                            ->label('Longitude')
                            ->numeric()
                            ->required(),
                        TextInput::make('geohash5')
                            ->label('Geohash 5')
                            ->maxLength(12),
                        TextInput::make('geohash6')
                            ->label('Geohash 6')
                            ->maxLength(12),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('thumbnail_url')
                    ->label('Ảnh')
                    ->square()
                    ->height(44),
                TextColumn::make('name')
                    ->label('Địa điểm')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category')
                    ->label('Danh mục')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::categoryOptions()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'food' => 'warning',
                        'cafe' => 'primary',
                        'event' => 'success',
                        'nightlife' => 'danger',
                        'campus' => 'primary',
                        default => 'gray',
                    }),
                TextColumn::make('community.name')
                    ->label('Cộng đồng')
                    ->toggleable(),
                TextColumn::make('geohash6')
                    ->label('Geohash')
                    ->copyable()
                    ->toggleable(),
                TextColumn::make('checkins_count')
                    ->label('Check-in')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('Danh mục')
                    ->options(self::categoryOptions()),
                SelectFilter::make('community_id')
                    ->label('Cộng đồng')
                    ->relationship('community', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->headerActions([
                CreateAction::make()->label('Thêm địa điểm'),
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
            'index' => Pages\ListLocations::route('/'),
            'create' => Pages\CreateLocation::route('/create'),
            'edit' => Pages\EditLocation::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['community'])
            ->withCount('checkins');
    }

    /**
     * @return array<string, string>
     */
    private static function categoryOptions(): array
    {
        return [
            'food' => 'Ẩm thực',
            'cafe' => 'Cafe',
            'event' => 'Sự kiện',
            'nightlife' => 'Nightlife',
            'campus' => 'Campus',
            'other' => 'Khác',
        ];
    }
}
