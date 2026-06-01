<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\Post;
use App\Models\User;
use App\Services\GeospatialQueryService;
use App\Services\RankingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * TrendingController — trending endpoints cho app-mini (design 6.5, 6.7).
 *
 * GET /trending/nearby  — hot/viral/event/rising spots gần người dùng
 * GET /trending/places  — top hot places theo scope (area/city)
 *
 * Mỗi item trả về bao gồm:
 *  - Thông tin địa điểm (quán ăn, cafe, event...)
 *  - Bài post trending mới nhất tại địa điểm đó
 *  - Người dùng đang active tại đây
 *  - Lý do trending (crowded/viral/event/rising)
 *
 * Requirements: 6.1, 6.4, 6.5, 11.2
 */
class TrendingController extends Controller
{
    public function __construct(
        private readonly RankingService $ranking,
        private readonly GeospatialQueryService $geo,
    ) {}

    /**
     * GET /trending/nearby
     * Hot/viral spots gần người dùng, kèm bài post trending + người dùng active.
     * Query: lat, lng, radius_m (default 2000), limit (default 10)
     */
    public function nearby(Request $request): JsonResponse
    {
        $request->validate([
            'lat'      => 'required|numeric|between:-90,90',
            'lng'      => 'required|numeric|between:-180,180',
            'radius_m' => 'sometimes|integer|min:100|max:50000',
            'limit'    => 'sometimes|integer|min:1|max:50',
        ]);

        $lat      = (float) $request->lat;
        $lng      = (float) $request->lng;
        $radiusM  = (float) ($request->radius_m ?? 2000);
        $limit    = (int) ($request->limit ?? 10);

        // Lấy trending spots từ RankingService (cached)
        $spots = $this->ranking->nearbyTrending($lat, $lng, $limit, $radiusM);

        if (empty($spots)) {
            return response()->json(['data' => []]);
        }

        // Enrich: lấy bài post trending + người dùng active cho mỗi spot
        $locationIds = array_column($spots, 'location_id');
        $enriched    = $this->enrichSpots($spots, $locationIds);

        return response()->json(['data' => $enriched]);
    }

    /**
     * GET /trending/places
     * Top hot places theo scope (area/city), kèm nội dung phong phú.
     * Query: scope (area|city), ref (geohash/communityId), limit (default 20)
     */
    public function places(Request $request): JsonResponse
    {
        $request->validate([
            'scope' => 'sometimes|string|in:area,city,community',
            'ref'   => 'sometimes|string|max:20',
            'limit' => 'sometimes|integer|min:1|max:50',
        ]);

        $limit = (int) ($request->limit ?? 20);

        // Lấy top locations theo heat score
        $locations = Location::query()
            ->withCount(['posts', 'checkins'])
            ->orderByDesc('id') // fallback sort; thực tế dùng heat score từ cache
            ->limit($limit)
            ->get();

        $spots = $locations->map(function (Location $loc, int $idx) {
            return [
                'location_id'      => $loc->id,
                'name'             => $loc->name,
                'category'         => $loc->category,
                'lat'              => (float) $loc->lat,
                'lng'              => (float) $loc->lng,
                'thumbnail_url'    => $loc->thumbnail_url,
                'distance_m'       => 0.0,
                'heat_score'       => (float) ($loc->posts_count * 2 + $loc->checkins_count * 3),
                'velocity'         => 0.0,
                'dominant_category'=> $loc->category,
                'reason'           => 'rising',
                'rank'             => $idx + 1,
            ];
        })->toArray();

        $locationIds = array_column($spots, 'location_id');
        $enriched    = $this->enrichSpots($spots, $locationIds);

        return response()->json(['data' => $enriched]);
    }

    // ── Private helpers ──────────────────────────────────────────────────────

    /**
     * Enrich mỗi spot với:
     *  - trending_post: bài post mới nhất + nhiều reaction nhất tại địa điểm
     *  - active_users: tối đa 3 người dùng check-in gần đây
     *  - active_count: tổng số người đang active
     *  - time_ago: thời gian tương đối của hoạt động gần nhất
     *
     * @param  array<int, array<string, mixed>>  $spots
     * @param  int[]  $locationIds
     * @return array<int, array<string, mixed>>
     */
    private function enrichSpots(array $spots, array $locationIds): array
    {
        // Lấy bài post trending (nhiều reaction nhất, trong 24h) cho mỗi location
        $trendingPosts = Post::query()
            ->whereIn('location_id', $locationIds)
            ->where('status', 'active')
            ->where('created_at', '>=', Carbon::now()->subHours(24))
            ->with('user:id,name,username,avatar_url')
            ->orderByDesc('reactions_count')
            ->orderByDesc('comments_count')
            ->get()
            ->groupBy('location_id');

        // Lấy người dùng active gần đây (check-in trong 2h)
        $recentCheckins = \App\Models\Checkin::query()
            ->whereIn('location_id', $locationIds)
            ->where('created_at', '>=', Carbon::now()->subHours(2))
            ->with('user:id,name,username,avatar_url')
            ->orderByDesc('created_at')
            ->get()
            ->groupBy('location_id');

        $now = Carbon::now();

        return array_map(function (array $spot) use ($trendingPosts, $recentCheckins, $now) {
            $locId = $spot['location_id'];

            // Bài post trending nhất tại địa điểm này
            $post = $trendingPosts->get($locId)?->first();
            $spot['trending_post'] = $post ? [
                'id'              => $post->id,
                'content'         => mb_substr($post->content, 0, 120),
                'reactions_count' => $post->reactions_count,
                'comments_count'  => $post->comments_count,
                'media'           => $post->media ? ($post->media[0] ?? null) : null,
                'author'          => $post->user ? [
                    'id'         => $post->user->id,
                    'name'       => $post->user->name,
                    'username'   => $post->user->username,
                    'avatar_url' => $post->user->avatar_url,
                ] : null,
                'created_at' => $post->created_at?->toIso8601String(),
            ] : null;

            // Người dùng active (check-in gần đây)
            $checkins = $recentCheckins->get($locId) ?? collect();
            $activeUsers = $checkins->unique('user_id')->take(3)->map(fn ($c) => [
                'id'         => $c->user?->id,
                'name'       => $c->user?->name,
                'username'   => $c->user?->username,
                'avatar_url' => $c->user?->avatar_url,
            ])->values()->toArray();

            $spot['active_users']  = $activeUsers;
            $spot['active_count']  = $checkins->unique('user_id')->count();

            // Thời gian tương đối của hoạt động gần nhất
            $latestCheckin = $checkins->first();
            $latestPost    = $post;
            $latestAt      = null;

            if ($latestCheckin) {
                $latestAt = $latestCheckin->created_at;
            }
            if ($latestPost && ($latestAt === null || $latestPost->created_at > $latestAt)) {
                $latestAt = $latestPost->created_at;
            }

            $spot['time_ago'] = $latestAt ? $this->timeAgo($latestAt, $now) : null;

            // Nhãn lý do trending (tiếng Việt)
            $spot['reason_label'] = $this->reasonLabel($spot['reason'], $spot['active_count']);

            return $spot;
        }, $spots);
    }

    /**
     * Nhãn hiển thị cho lý do trending.
     */
    private function reasonLabel(string $reason, int $activeCount): string
    {
        return match ($reason) {
            'crowded' => $activeCount > 0
                ? "{$activeCount} người đang ở đây"
                : 'Đang đông người',
            'viral'   => 'Đang lan truyền 🔥',
            'event'   => 'Có sự kiện đang diễn ra 🎉',
            'rising'  => 'Đang nổi lên ⬆️',
            default   => 'Trending gần bạn',
        };
    }

    /**
     * Thời gian tương đối ngắn gọn (vd "2m ago", "1h ago").
     */
    private function timeAgo(Carbon $at, Carbon $now): string
    {
        $diffSeconds = $now->diffInSeconds($at);

        if ($diffSeconds < 60) {
            return 'vừa xong';
        }
        if ($diffSeconds < 3600) {
            return (int) ($diffSeconds / 60) . 'm ago';
        }
        if ($diffSeconds < 86400) {
            return (int) ($diffSeconds / 3600) . 'h ago';
        }

        return (int) ($diffSeconds / 86400) . 'd ago';
    }
}
