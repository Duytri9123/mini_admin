<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CommentResource\Pages;
use App\Filament\Support\AdminAccess;
use App\Models\Comment;
use BackedEnum;
use Filament\Actions\Action;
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

class CommentResource extends Resource
{
    protected static ?string $model = Comment::class;

    protected static BackedEnum | string | null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static string | UnitEnum | null $navigationGroup = 'Vận hành';

    protected static ?string $navigationLabel = 'Bình luận';

    protected static ?string $modelLabel = 'bình luận';

    protected static ?string $pluralModelLabel = 'Bình luận';

    protected static ?int $navigationSort = 50;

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
                Section::make('Bình luận')
                    ->schema([
                        Select::make('user_id')
                            ->label('Tác giả')
                            ->relationship('user', 'name')
                            ->disabled(),
                        Select::make('post_id')
                            ->label('Bài viết')
                            ->relationship('post', 'content')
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
                    ->placeholder(fn (Comment $record): ?string => $record->user?->name),
                TextColumn::make('content')
                    ->label('Nội dung')
                    ->limit(90)
                    ->searchable(),
                TextColumn::make('post.id')
                    ->label('Post ID')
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
                    ->since()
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
                Action::make('hide')
                    ->label('Ẩn')
                    ->icon('heroicon-o-eye-slash')
                    ->color('warning')
                    ->visible(fn (Comment $record): bool => $record->status === 'active')
                    ->action(fn (Comment $record) => $record->update(['status' => 'hidden'])),
                Action::make('remove')
                    ->label('Xóa')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Comment $record): bool => $record->status !== 'removed')
                    ->action(function (Comment $record): void {
                        $record->update(['status' => 'removed']);
                        $record->delete();
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListComments::route('/'),
            'edit' => Pages\EditComment::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['user', 'post'])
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
}
