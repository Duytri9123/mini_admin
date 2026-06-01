<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EventResource\Pages;
use App\Filament\Support\AdminAccess;
use App\Models\Event;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class EventResource extends Resource
{
    protected static ?string $model = Event::class;

    protected static BackedEnum | string | null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string | UnitEnum | null $navigationGroup = 'Không gian';

    protected static ?string $navigationLabel = 'Sự kiện';

    protected static ?string $modelLabel = 'sự kiện';

    protected static ?string $pluralModelLabel = 'Sự kiện';

    protected static ?int $navigationSort = 30;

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
                Section::make('Thông tin sự kiện')
                    ->schema([
                        TextInput::make('title')
                            ->label('Tiêu đề')
                            ->required()
                            ->maxLength(255),
                        Select::make('status')
                            ->label('Trạng thái')
                            ->options(self::statusOptions())
                            ->required(),
                        Select::make('location_id')
                            ->label('Địa điểm')
                            ->relationship('location', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make('community_id')
                            ->label('Cộng đồng')
                            ->relationship('community', 'name')
                            ->searchable()
                            ->preload(),
                        Select::make('created_by')
                            ->label('Người tạo')
                            ->relationship('creator', 'name')
                            ->searchable()
                            ->preload()
                            ->default(fn (): ?int => auth()->id())
                            ->required(),
                        Textarea::make('description')
                            ->label('Mô tả')
                            ->rows(4)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Section::make('Thời gian')
                    ->schema([
                        DateTimePicker::make('starts_at')
                            ->label('Bắt đầu')
                            ->seconds(false),
                        DateTimePicker::make('ends_at')
                            ->label('Kết thúc')
                            ->seconds(false),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label('Sự kiện')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('location.name')
                    ->label('Địa điểm')
                    ->searchable(),
                TextColumn::make('community.name')
                    ->label('Cộng đồng')
                    ->toggleable(),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::statusOptions()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'upcoming' => 'primary',
                        'live' => 'success',
                        'ended' => 'gray',
                        default => 'gray',
                    }),
                TextColumn::make('starts_at')
                    ->label('Bắt đầu')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('checkins_count')
                    ->label('Check-in')
                    ->numeric()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options(self::statusOptions()),
                SelectFilter::make('community_id')
                    ->label('Cộng đồng')
                    ->relationship('community', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->headerActions([
                CreateAction::make()->label('Thêm sự kiện'),
            ])
            ->recordActions([
                EditAction::make()->label('Sửa'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('Xóa'),
                ]),
            ])
            ->defaultSort('starts_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEvents::route('/'),
            'create' => Pages\CreateEvent::route('/create'),
            'edit' => Pages\EditEvent::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['location', 'community', 'creator'])
            ->withCount('checkins');
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        return [
            'upcoming' => 'Sắp diễn ra',
            'live' => 'Đang diễn ra',
            'ended' => 'Đã kết thúc',
        ];
    }
}
