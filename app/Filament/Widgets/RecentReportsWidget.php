<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ReportResource;
use App\Filament\Support\AdminAccess;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\Story;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class RecentReportsWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    protected int | string | array $columnSpan = 'full';

    protected static ?string $heading = 'Báo cáo mới nhất';

    public static function canView(): bool
    {
        return AdminAccess::canModerate();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Report::query()
                    ->with(['reporter'])
                    ->where('status', 'open')
                    ->latest()
                    ->limit(10)
            )
            ->columns([
                TextColumn::make('reporter.display_name')
                    ->label('Người báo cáo')
                    ->placeholder(fn (Report $record): ?string => $record->reporter?->name),
                TextColumn::make('reportable_type')
                    ->label('Loại nội dung')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        Post::class => 'Bài viết',
                        Story::class => 'Story',
                        Comment::class => 'Bình luận',
                        default => $state ?: 'Không rõ',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        Post::class => 'primary',
                        Story::class => 'warning',
                        Comment::class => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('reason')
                    ->label('Lý do')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'harassment', 'inappropriate' => 'danger',
                        'spam', 'misinformation' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')
                    ->label('Thời gian')
                    ->since()
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('resolve')
                    ->label('Xử lý')
                    ->url(fn (Report $record): string => ReportResource::getUrl('edit', ['record' => $record]))
                    ->icon('heroicon-o-arrow-right'),
            ]);
    }
}
