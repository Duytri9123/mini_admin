<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PostResource\Pages;
use App\Filament\Support\AdminAccess;
use App\Models\Post;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class PostResource extends Resource
{
    protected static ?string $model = Post::class;

    protected static BackedEnum | string | null $navigationIcon = 'heroicon-o-document-text';

    protected static string | UnitEnum | null $navigationGroup = 'Vận hành';

    protected static ?string $navigationLabel = 'Bài viết';

    protected static ?string $modelLabel = 'bài viết';

    protected static ?string $pluralModelLabel = 'Bài viết';

    protected static ?int $navigationSort = 30;

    public static function canAccess(): bool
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
                Section::make('Nội dung')
                    ->schema([
                        Select::make('user_id')
                            ->label('Tác giả')
                            ->relationship('user', 'name')
                            ->disabled(),
                        Select::make('location_id')
                            ->label('Địa điểm')
                            ->relationship('location', 'name')
                            ->disabled(),
                        Select::make('community_id')
                            ->label('Cộng đồng')
                            ->relationship('community', 'name')
                            ->disabled(),
                        Select::make('type')
                            ->label('Loại')
                            ->options(self::typeOptions())
                            ->disabled(),
                        Textarea::make('content')
                            ->label('Nội dung')
                            ->rows(5)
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
                TextColumn::make('user.display_name')
                    ->label('Tác giả')
                    ->placeholder(fn (Post $record): ?string => $record->user?->name)
                    ->searchable(['users.display_name', 'users.name']),
                TextColumn::make('type')
                    ->label('Loại')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::typeOptions()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'checkin' => 'primary',
                        'review' => 'success',
                        'video' => 'warning',
                        'meme' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('content')
                    ->label('Nội dung')
                    ->limit(72)
                    ->searchable(),
                TextColumn::make('location.name')
                    ->label('Địa điểm')
                    ->toggleable(),
                TextColumn::make('reactions_count')
                    ->label('Reaction')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('comments_count')
                    ->label('Bình luận')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::statusOptions()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'hidden' => 'warning',
                        'removed' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')
                    ->label('Ngày đăng')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options(self::statusOptions()),
                SelectFilter::make('type')
                    ->label('Loại')
                    ->options(self::typeOptions()),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()->label('Sửa'),
                Action::make('hide')
                    ->label('Ẩn')
                    ->icon('heroicon-o-eye-slash')
                    ->color('warning')
                    ->visible(fn (Post $record): bool => $record->status === 'active')
                    ->action(fn (Post $record) => $record->update(['status' => 'hidden'])),
                Action::make('remove')
                    ->label('Xóa nội dung')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Post $record): bool => $record->status !== 'removed')
                    ->action(function (Post $record): void {
                        $record->update(['status' => 'removed']);
                        $record->delete();
                    }),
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
            'index' => Pages\ListPosts::route('/'),
            'edit' => Pages\EditPost::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['user', 'location', 'community'])
            ->withTrashed();
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        return [
            'active' => 'Hoạt động',
            'hidden' => 'Đã ẩn',
            'removed' => 'Đã xóa',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function typeOptions(): array
    {
        return [
            'checkin' => 'Check-in',
            'review' => 'Review',
            'video' => 'Video',
            'meme' => 'Meme',
            'text' => 'Text',
        ];
    }
}
