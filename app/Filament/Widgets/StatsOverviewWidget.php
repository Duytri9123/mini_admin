<?php

namespace App\Filament\Widgets;

use App\Filament\Support\AdminAccess;
use App\Models\Checkin;
use App\Models\Location;
use App\Models\Post;
use App\Models\Report;
use App\Models\Story;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverviewWidget extends BaseWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Tổng quan vận hành';

    protected ?string $description = 'Theo dõi realtime map, backlog kiểm duyệt và hoạt động cộng đồng.';

    public static function canView(): bool
    {
        return AdminAccess::canModerate();
    }

    protected function getStats(): array
    {
        $activeUsers = User::where('status', 'active')->count();
        $usersOnline = User::where('last_active_at', '>=', now()->subMinutes(15))->count();
        $openReports = Report::where('status', 'open')->count();
        $activePosts = Post::where('status', 'active')->count();
        $activeStories = Story::active()->count();
        $checkinsToday = Checkin::whereDate('created_at', today())->count();
        $hotLocations = Location::whereHas('checkins', fn ($query) => $query->where('created_at', '>=', now()->subHours(6)))->count();

        return [
            Stat::make('Người dùng active', number_format($activeUsers))
                ->description(number_format($usersOnline) . ' online trong 15 phút')
                ->descriptionIcon('heroicon-m-signal')
                ->color('success')
                ->icon('heroicon-o-users'),

            Stat::make('Báo cáo mở', number_format($openReports))
                ->description($openReports > 0 ? 'Cần xử lý trong moderation queue' : 'Không có backlog')
                ->descriptionIcon('heroicon-m-flag')
                ->color($openReports > 0 ? 'danger' : 'success')
                ->icon('heroicon-o-flag'),

            Stat::make('Nội dung active', number_format($activePosts))
                ->description(number_format($activeStories) . ' story còn hiệu lực')
                ->descriptionIcon('heroicon-m-document-text')
                ->color('primary')
                ->icon('heroicon-o-document-text'),

            Stat::make('Check-in hôm nay', number_format($checkinsToday))
                ->description(number_format($hotLocations) . ' địa điểm có hoạt động 6h qua')
                ->descriptionIcon('heroicon-m-map-pin')
                ->color('warning')
                ->icon('heroicon-o-map-pin'),
        ];
    }
}
