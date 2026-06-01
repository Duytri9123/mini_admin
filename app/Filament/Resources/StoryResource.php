<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StoryResource\Pages;
use App\Filament\Support\AdminAccess;
use App\Models\Story;
use BackedEnum;
use Filament\Actions\Action;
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

class StoryResource extends Resource
{
    protected static ?string $model = Story::class;

    protected static BackedEnum | string | null $navigationIcon = 'heroicon-o-film';

    protected static string | UnitEnum | null $navigationGroup = 'Vận hành';

    protected static ?string $navigationLabel = 'Stories';

    protected static ?string $modelLabel = 'story';

    protected static ?string $pluralModelLabel = 'Stories';

    protected static ?int $navigationSort = 40;

    public static function canAccess(): bool
    {
        return AdminAccess::canModerate();
    }

    public static function canEdit(Model $record): bool
    {
        return AdminAccess::canModerate();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Story')
                    ->schema([
                        Select::make('user_id')
                            ->label('Tác giả')
                            ->relationship('user', 'name')
                            ->disabled(),
                        Select::make('location_id')
                            ->label('Địa điểm')
                            ->relationship('location', 'name')
                            ->disabled(),
                        TextInput::make('media_type')
                            ->label('Loại media')
                            ->disabled(),
                        TextInput::make('media_url')
                            ->label('Media URL')
                            ->disabled()
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Section::make('Kiểm duyệt')
                    ->schema([
                        Select::make('status')
                            ->label('Trạng thái')
                            ->options(self::statusOptions())
                            ->required(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('media_url')
                    ->label('Media')
                    ->square()
                    ->height(44),
                TextColumn::make('user.display_name')
                    ->label('Tác giả')
                    ->placeholder(fn (Story $record): ?string => $record->user?->name),
                TextColumn::make('location.name')
                    ->label('Địa điểm')
                    ->toggleable(),
                TextColumn::make('media_type')
                    ->label('Loại')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'video' ? 'warning' : 'primary'),
                TextColumn::make('views_count')
                    ->label('Lượt xem')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::statusOptions()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'expired' => 'gray',
                        'removed' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('expires_at')
                    ->label('Hết hạn')
                    ->since()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Ngày đăng')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options(self::statusOptions()),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()->label('Sửa'),
                Action::make('remove')
                    ->label('Xóa nội dung')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Story $record): bool => $record->status !== 'removed')
                    ->action(function (Story $record): void {
                        $record->update(['status' => 'removed']);
                        $record->delete();
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStories::route('/'),
            'edit' => Pages\EditStory::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['user', 'location'])
            ->withTrashed();
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        return [
            'active' => 'Hoạt động',
            'expired' => 'Hết hạn',
            'removed' => 'Đã xóa',
        ];
    }
}
