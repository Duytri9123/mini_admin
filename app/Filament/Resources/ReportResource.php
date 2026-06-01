<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ReportResource\Pages;
use App\Filament\Support\AdminAccess;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\Story;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ReportResource extends Resource
{
    protected static ?string $model = Report::class;

    protected static BackedEnum | string | null $navigationIcon = 'heroicon-o-flag';

    protected static string | UnitEnum | null $navigationGroup = 'Vận hành';

    protected static ?string $navigationLabel = 'Báo cáo';

    protected static ?string $modelLabel = 'báo cáo';

    protected static ?string $pluralModelLabel = 'Báo cáo';

    protected static ?int $navigationSort = 10;

    public static function canAccess(): bool
    {
        return AdminAccess::canModerate();
    }

    public static function canEdit(Model $record): bool
    {
        return AdminAccess::canModerate();
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Report::where('status', 'open')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Chi tiết báo cáo')
                    ->schema([
                        TextInput::make('reporter.name')
                            ->label('Người báo cáo')
                            ->disabled(),
                        TextInput::make('reportable_type')
                            ->label('Loại nội dung')
                            ->formatStateUsing(fn (?string $state): string => self::targetLabel($state))
                            ->disabled(),
                        TextInput::make('reportable_id')
                            ->label('ID nội dung')
                            ->disabled(),
                        TextInput::make('reason')
                            ->label('Lý do')
                            ->disabled(),
                        Textarea::make('details')
                            ->label('Chi tiết')
                            ->disabled()
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Section::make('Xử lý')
                    ->schema([
                        Select::make('status')
                            ->label('Trạng thái')
                            ->options(self::statusOptions())
                            ->required(),
                        Textarea::make('resolution')
                            ->label('Ghi chú xử lý')
                            ->maxLength(500),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reporter.display_name')
                    ->label('Người báo cáo')
                    ->placeholder(fn (Report $record): ?string => $record->reporter?->name)
                    ->searchable(['users.display_name', 'users.name']),
                TextColumn::make('reportable_type')
                    ->label('Loại')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => self::targetLabel($state))
                    ->color(fn (?string $state): string => match ($state) {
                        Post::class => 'primary',
                        Story::class => 'warning',
                        Comment::class => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('reportable_id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('reason')
                    ->label('Lý do')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::reasonOptions()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'harassment', 'inappropriate' => 'danger',
                        'spam', 'misinformation' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('status')
                    ->label('Trạng thái')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::statusOptions()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'open' => 'danger',
                        'reviewing' => 'warning',
                        'resolved' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')
                    ->label('Thời gian')
                    ->since()
                    ->sortable(),
                TextColumn::make('resolved_at')
                    ->label('Đã xử lý')
                    ->since()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Trạng thái')
                    ->options(self::statusOptions())
                    ->default('open'),
                SelectFilter::make('reason')
                    ->label('Lý do')
                    ->options(self::reasonOptions()),
            ])
            ->recordActions([
                EditAction::make()->label('Xử lý'),
                Action::make('reviewing')
                    ->label('Đang xem')
                    ->icon('heroicon-o-eye')
                    ->color('warning')
                    ->visible(fn (Report $record): bool => $record->status === 'open')
                    ->action(fn (Report $record) => $record->update(['status' => 'reviewing'])),
                Action::make('hide_content')
                    ->label('Ẩn nội dung')
                    ->icon('heroicon-o-eye-slash')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (Report $record): bool => in_array($record->status, ['open', 'reviewing'], true))
                    ->action(fn (Report $record) => self::resolveReport($record, 'hidden')),
                Action::make('remove_content')
                    ->label('Xóa nội dung')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Report $record): bool => in_array($record->status, ['open', 'reviewing'], true))
                    ->action(fn (Report $record) => self::resolveReport($record, 'removed')),
                Action::make('dismiss')
                    ->label('Bỏ qua')
                    ->icon('heroicon-o-x-circle')
                    ->color('gray')
                    ->visible(fn (Report $record): bool => in_array($record->status, ['open', 'reviewing'], true))
                    ->action(fn (Report $record) => self::dismissReport($record)),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListReports::route('/'),
            'edit' => Pages\EditReport::route('/{record}/edit'),
        ];
    }

    private static function resolveReport(Report $report, string $resolution): void
    {
        $target = $report->reportable;

        if ($target instanceof Model) {
            $status = $resolution === 'removed'
                ? 'removed'
                : (in_array($target::class, [Post::class, Comment::class], true) ? 'hidden' : 'removed');

            if (in_array('status', $target->getFillable(), true)) {
                $target->forceFill(['status' => $status])->save();
            }

            if ($resolution === 'removed' && method_exists($target, 'delete')) {
                $target->delete();
            }
        }

        $report->update([
            'status' => 'resolved',
            'resolution' => $resolution,
            'resolved_by' => auth()->id(),
            'resolved_at' => now(),
        ]);
    }

    private static function dismissReport(Report $report): void
    {
        $report->update([
            'status' => 'dismissed',
            'resolution' => 'dismissed',
            'resolved_by' => auth()->id(),
            'resolved_at' => now(),
        ]);
    }

    private static function targetLabel(?string $state): string
    {
        return match ($state) {
            Post::class => 'Bài viết',
            Story::class => 'Story',
            Comment::class => 'Bình luận',
            default => $state ?: 'Không rõ',
        };
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        return [
            'open' => 'Mở',
            'reviewing' => 'Đang xem xét',
            'resolved' => 'Đã xử lý',
            'dismissed' => 'Bỏ qua',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function reasonOptions(): array
    {
        return [
            'spam' => 'Spam',
            'harassment' => 'Quấy rối',
            'inappropriate' => 'Không phù hợp',
            'misinformation' => 'Thông tin sai',
            'other' => 'Khác',
        ];
    }
}
