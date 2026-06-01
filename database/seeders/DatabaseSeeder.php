<?php

namespace Database\Seeders;

use App\Models\Checkin;
use App\Models\Comment;
use App\Models\Community;
use App\Models\Event;
use App\Models\Location;
use App\Models\Post;
use App\Models\Reaction;
use App\Models\Report;
use App\Models\Story;
use App\Models\User;
use App\Services\HeatmapAggregator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * DatabaseSeeder — mock data phong phú cho toast NEARBY TRENDING auto-rotate.
 *
 * Bao gồm:
 *  - 10 users (admin, mod, 8 regular users với avatar thực)
 *  - 2 communities (campus + downtown Hà Nội)
 *  - 10 locations (quán ăn, cafe, event, nightlife, campus)
 *  - 3 events (1 live, 1 upcoming, 1 ended)
 *  - 20+ posts với reactions/comments cao để trending
 *  - 15+ checkins gần đây (trong 2h) để active_users
 *  - Stories, reactions, comments
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        try {
            $this->command?->info('Seeding communities, users, locations...');
            $this->seedCommunities();
            $this->command?->info('Mock data seeded successfully.');
        } catch (\Throwable $e) {
            $this->command?->error('Seeder error: ' . $e->getMessage());
            $this->command?->error($e->getTraceAsString());
            throw $e;
        }
    }

    // ── Communities ──────────────────────────────────────────────────────────

    private function seedCommunities(): void
    {
        $campus = Community::updateOrCreate(
            ['slug' => 'hanoi-campus'],
            [
                'name'       => 'Hà Nội Campus',
                'type'       => 'campus',
                'center_lat' => 21.0285,
                'center_lng' => 105.8542,
                'geohash5'   => 'w3gvv',
                'radius_m'   => 2000,
                'banner_url' => 'https://images.unsplash.com/photo-1492538368677-f6e0afe31dcc?w=800',
            ],
        );

        $downtown = Community::updateOrCreate(
            ['slug' => 'hanoi-downtown'],
            [
                'name'       => 'Hà Nội Downtown',
                'type'       => 'neighborhood',
                'center_lat' => 21.0245,
                'center_lng' => 105.8412,
                'geohash5'   => 'w3gvf',
                'radius_m'   => 3000,
                'banner_url' => 'https://images.unsplash.com/photo-1583417319070-4a69db38a482?w=800',
            ],
        );

        $users = $this->seedUsers($campus, $downtown);
        $locations = $this->seedLocations($campus, $downtown);
        $events = $this->seedEvents($locations, $users, $campus, $downtown);
        $this->seedPostsAndActivity($users, $locations, $events, $campus, $downtown);
    }

    // ── Users ────────────────────────────────────────────────────────────────

    private function seedUsers(Community $campus, Community $downtown): array
    {
        $admin = User::updateOrCreate(['email' => 'admin@example.com'], [
            'name' => 'Admin', 'display_name' => 'Admin', 'username' => 'admin',
            'password' => Hash::make('password'), 'role' => 'admin', 'status' => 'active',
            'avatar_url' => 'https://i.pravatar.cc/150?img=1',
            'community_id' => $campus->id,
            'last_lat' => 21.0285, 'last_lng' => 105.8542,
            'last_geohash6' => 'w3gvvx', 'last_active_at' => now()->subMinutes(2),
        ]);
        $admin->syncRoles(['admin']);
        $admin->communities()->syncWithoutDetaching([$campus->id => ['role' => 'moderator']]);

        $mod = User::updateOrCreate(['email' => 'moderator@example.com'], [
            'name' => 'Minh Nguyen', 'display_name' => 'Minh', 'username' => 'minh_nguyen',
            'password' => Hash::make('password'), 'role' => 'moderator', 'status' => 'active',
            'avatar_url' => 'https://i.pravatar.cc/150?img=3',
            'community_id' => $downtown->id,
            'last_lat' => 21.0245, 'last_lng' => 105.8412,
            'last_geohash6' => 'w3gvff', 'last_active_at' => now()->subMinutes(5),
        ]);
        $mod->syncRoles(['moderator']);
        $mod->communities()->syncWithoutDetaching([$downtown->id => ['role' => 'moderator']]);

        $profiles = [
            ['email' => 'linh@example.com',   'name' => 'Linh Trần',    'username' => 'linh_tran',   'img' => 5,  'lat' => 21.0291, 'lng' => 105.8551, 'min' => 8],
            ['email' => 'hung@example.com',   'name' => 'Hùng Phạm',   'username' => 'hung_pham',   'img' => 7,  'lat' => 21.0278, 'lng' => 105.8530, 'min' => 12],
            ['email' => 'mai@example.com',    'name' => 'Mai Lê',       'username' => 'mai_le',      'img' => 9,  'lat' => 21.0262, 'lng' => 105.8498, 'min' => 20],
            ['email' => 'tuan@example.com',   'name' => 'Tuấn Vũ',     'username' => 'tuan_vu',     'img' => 11, 'lat' => 21.0255, 'lng' => 105.8420, 'min' => 35],
            ['email' => 'hoa@example.com',    'name' => 'Hoa Đặng',    'username' => 'hoa_dang',    'img' => 13, 'lat' => 21.0240, 'lng' => 105.8405, 'min' => 45],
            ['email' => 'nam@example.com',    'name' => 'Nam Bùi',      'username' => 'nam_bui',     'img' => 15, 'lat' => 21.0233, 'lng' => 105.8390, 'min' => 60],
            ['email' => 'thu@example.com',    'name' => 'Thu Hoàng',   'username' => 'thu_hoang',   'img' => 17, 'lat' => 21.0270, 'lng' => 105.8510, 'min' => 90],
            ['email' => 'khoa@example.com',   'name' => 'Khoa Ngô',    'username' => 'khoa_ngo',    'img' => 19, 'lat' => 21.0248, 'lng' => 105.8430, 'min' => 110],
        ];

        $regularUsers = [];
        foreach ($profiles as $p) {
            $u = User::updateOrCreate(['email' => $p['email']], [
                'name' => $p['name'], 'display_name' => $p['name'], 'username' => $p['username'],
                'password' => Hash::make('password'), 'role' => 'user', 'status' => 'active',
                'avatar_url' => "https://i.pravatar.cc/150?img={$p['img']}",
                'community_id' => $campus->id,
                'last_lat' => $p['lat'], 'last_lng' => $p['lng'],
                'last_geohash6' => 'w3gvvx', 'last_active_at' => now()->subMinutes($p['min']),
            ]);
            $u->syncRoles(['user']);
            $u->communities()->syncWithoutDetaching([$campus->id => ['role' => 'member']]);
            $regularUsers[] = $u;
        }

        return array_merge([$admin, $mod], $regularUsers);
    }

    // ── Locations ────────────────────────────────────────────────────────────

    private function seedLocations(Community $campus, Community $downtown): array
    {
        $data = [
            // ── Khu vực Hoàn Kiếm / Ba Đình ────────────────────────────────
            'pho_bat_dan' => [
                'name' => 'Phở Bát Đàn', 'category' => 'food',
                'lat' => 21.0338, 'lng' => 105.8490,
                'geohash6' => 'w3gvvh', 'geohash5' => 'w3gvv',
                'community_id' => $downtown->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1555396273-367ea4eb4db5?w=400',
            ],
            'bun_cha_hang_manh' => [
                'name' => 'Bún Chả Hàng Mành', 'category' => 'food',
                'lat' => 21.0312, 'lng' => 105.8478,
                'geohash6' => 'w3gvvf', 'geohash5' => 'w3gvv',
                'community_id' => $downtown->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1569050467447-ce54b3bbc37d?w=400',
            ],
            'banh_mi_25' => [
                'name' => 'Bánh Mì 25', 'category' => 'food',
                'lat' => 21.0295, 'lng' => 105.8502,
                'geohash6' => 'w3gvvg', 'geohash5' => 'w3gvv',
                'community_id' => $downtown->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1558618666-fcd25c85cd64?w=400',
            ],
            'com_tam_ba_ghien' => [
                'name' => 'Cơm Tấm Bà Ghiền', 'category' => 'food',
                'lat' => 21.0268, 'lng' => 105.8445,
                'geohash6' => 'w3gvve', 'geohash5' => 'w3gvv',
                'community_id' => $campus->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1512058564366-18510be2db19?w=400',
            ],
            'the_note_coffee' => [
                'name' => 'The Note Coffee', 'category' => 'cafe',
                'lat' => 21.0330, 'lng' => 105.8510,
                'geohash6' => 'w3gvvk', 'geohash5' => 'w3gvv',
                'community_id' => $downtown->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1501339847302-ac426a4a7cbb?w=400',
            ],
            'cafe_giang' => [
                'name' => 'Cà Phê Trứng Giảng', 'category' => 'cafe',
                'lat' => 21.0348, 'lng' => 105.8498,
                'geohash6' => 'w3gvvm', 'geohash5' => 'w3gvv',
                'community_id' => $downtown->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?w=400',
            ],
            'brew_lab' => [
                'name' => 'Brew Lab Campus', 'category' => 'cafe',
                'lat' => 21.0282, 'lng' => 105.8538,
                'geohash6' => 'w3gvvs', 'geohash5' => 'w3gvv',
                'community_id' => $campus->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1509042239860-f550ce710b93?w=400',
            ],
            'hanoi_rock_city' => [
                'name' => 'Hà Nội Rock City', 'category' => 'nightlife',
                'lat' => 21.0275, 'lng' => 105.8420,
                'geohash6' => 'w3gvvd', 'geohash5' => 'w3gvv',
                'community_id' => $downtown->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1506157786151-b8491531f063?w=400',
            ],
            'indie_night_yard' => [
                'name' => 'Indie Night Yard', 'category' => 'event',
                'lat' => 21.0258, 'lng' => 105.8408,
                'geohash6' => 'w3gvvc', 'geohash5' => 'w3gvv',
                'community_id' => $downtown->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1470229722913-7c0e2dbbafd3?w=400',
            ],
            'campus_canteen' => [
                'name' => 'Căng Tin Đại Học', 'category' => 'campus',
                'lat' => 21.0290, 'lng' => 105.8555,
                'geohash6' => 'w3gvvu', 'geohash5' => 'w3gvv',
                'community_id' => $campus->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1567521464027-f127ff144326?w=400',
            ],

            // ── Khu vực Tây Tựu / Bắc Từ Liêm (lat ~21.049, lng ~105.746) ─
            'pho_tay_tuu' => [
                'name' => 'Phở Tây Tựu', 'category' => 'food',
                'lat' => 21.0495, 'lng' => 105.7465,
                'geohash6' => 'w3gv5h', 'geohash5' => 'w3gv5',
                'community_id' => $campus->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1555396273-367ea4eb4db5?w=400',
            ],
            'bun_bo_tay_tuu' => [
                'name' => 'Bún Bò Huế Tây Tựu', 'category' => 'food',
                'lat' => 21.0510, 'lng' => 105.7480,
                'geohash6' => 'w3gv5j', 'geohash5' => 'w3gv5',
                'community_id' => $campus->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1569050467447-ce54b3bbc37d?w=400',
            ],
            'cafe_tay_tuu' => [
                'name' => 'Cà Phê Sân Vườn Tây Tựu', 'category' => 'cafe',
                'lat' => 21.0478, 'lng' => 105.7452,
                'geohash6' => 'w3gv5g', 'geohash5' => 'w3gv5',
                'community_id' => $campus->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1509042239860-f550ce710b93?w=400',
            ],
            'tra_sua_tay_tuu' => [
                'name' => 'Trà Sữa Gấu Bắc Từ Liêm', 'category' => 'cafe',
                'lat' => 21.0525, 'lng' => 105.7495,
                'geohash6' => 'w3gv5n', 'geohash5' => 'w3gv5',
                'community_id' => $campus->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?w=400',
            ],
            'com_binh_dan_tay_tuu' => [
                'name' => 'Cơm Bình Dân Bà Năm', 'category' => 'food',
                'lat' => 21.0488, 'lng' => 105.7438,
                'geohash6' => 'w3gv5f', 'geohash5' => 'w3gv5',
                'community_id' => $campus->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1512058564366-18510be2db19?w=400',
            ],
            'quan_nhau_tay_tuu' => [
                'name' => 'Quán Nhậu Sân Vườn Tây Hồ', 'category' => 'nightlife',
                'lat' => 21.0462, 'lng' => 105.7420,
                'geohash6' => 'w3gv5e', 'geohash5' => 'w3gv5',
                'community_id' => $campus->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1506157786151-b8491531f063?w=400',
            ],
            'banh_mi_tay_tuu' => [
                'name' => 'Bánh Mì Que Tây Tựu', 'category' => 'food',
                'lat' => 21.0502, 'lng' => 105.7508,
                'geohash6' => 'w3gv5p', 'geohash5' => 'w3gv5',
                'community_id' => $campus->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1558618666-fcd25c85cd64?w=400',
            ],
            'hoi_cho_tay_tuu' => [
                'name' => 'Chợ Tây Tựu', 'category' => 'event',
                'lat' => 21.0535, 'lng' => 105.7460,
                'geohash6' => 'w3gv5m', 'geohash5' => 'w3gv5',
                'community_id' => $campus->id,
                'thumbnail_url' => 'https://images.unsplash.com/photo-1470229722913-7c0e2dbbafd3?w=400',
            ],
        ];

        $locations = [];
        foreach ($data as $key => $attrs) {
            $locations[$key] = Location::updateOrCreate(
                ['name' => $attrs['name'], 'community_id' => $attrs['community_id']],
                $attrs,
            );
        }
        return $locations;
    }

    // ── Events ───────────────────────────────────────────────────────────────

    private function seedEvents(array $locs, array $users, Community $campus, Community $downtown): array
    {
        [$admin, $mod] = $users;

        $openMic = Event::updateOrCreate(['title' => 'Open Mic Night — Indie Yard'], [
            'location_id'  => $locs['indie_night_yard']->id,
            'community_id' => $downtown->id,
            'created_by'   => $mod->id,
            'description'  => 'Acoustic stage mở cho tất cả. Vào cửa tự do, mang theo đồ uống.',
            'starts_at'    => now()->addHours(2),
            'ends_at'      => now()->addHours(5),
            'status'       => 'upcoming',
        ]);

        $lunchRush = Event::updateOrCreate(['title' => 'Lunch Rush — Căng Tin'], [
            'location_id'  => $locs['campus_canteen']->id,
            'community_id' => $campus->id,
            'created_by'   => $admin->id,
            'description'  => 'Giờ cao điểm bữa trưa. Hôm nay có cơm gà đặc biệt.',
            'starts_at'    => now()->subMinutes(20),
            'ends_at'      => now()->addMinutes(60),
            'status'       => 'live',
        ]);

        $rockNight = Event::updateOrCreate(['title' => 'Rock Night — HRC'], [
            'location_id'  => $locs['hanoi_rock_city']->id,
            'community_id' => $downtown->id,
            'created_by'   => $mod->id,
            'description'  => 'Đêm nhạc rock Hà Nội. 3 ban nhạc local.',
            'starts_at'    => now()->addHours(5),
            'ends_at'      => now()->addHours(9),
            'status'       => 'upcoming',
        ]);

        return compact('openMic', 'lunchRush', 'rockNight');
    }

    // ── Posts, Checkins, Stories, Reactions ─────────────────────────────────

    private function seedPostsAndActivity(
        array $users, array $locs, array $events,
        Community $campus, Community $downtown
    ): void {
        [$admin, $mod, $linh, $hung, $mai, $tuan, $hoa, $nam, $thu, $khoa] = $users;

        // ── Posts trending (nhiều reactions) ────────────────────────────────
        $postData = [
            [
                'user' => $linh, 'loc' => $locs['pho_bat_dan'], 'com' => $downtown,
                'type' => 'review', 'reactions' => 47, 'comments' => 12,
                'content' => 'Phở Bát Đàn sáng nay đông kinh khủng nhưng xứng đáng chờ 🍜 Nước dùng trong vắt, thịt mềm tan. Đây là bát phở ngon nhất Hà Nội mình từng ăn!',
                'media' => ['https://images.unsplash.com/photo-1555396273-367ea4eb4db5?w=600'],
                'ago' => 25,
            ],
            [
                'user' => $hung, 'loc' => $locs['cafe_giang'], 'com' => $downtown,
                'type' => 'review', 'reactions' => 38, 'comments' => 9,
                'content' => 'Cà phê trứng Giảng — uống một lần là nghiện ☕ Lớp kem trứng béo ngậy, cà phê đắng vừa phải. Ngồi view phố cổ cực chill.',
                'media' => ['https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?w=600'],
                'ago' => 45,
            ],
            [
                'user' => $mai, 'loc' => $locs['bun_cha_hang_manh'], 'com' => $downtown,
                'type' => 'checkin', 'reactions' => 29, 'comments' => 7,
                'content' => 'Bún chả Hàng Mành — Obama từng ăn ở đây và mình hiểu tại sao 😄 Chả nướng thơm lừng, nước chấm chuẩn vị Hà Nội.',
                'media' => ['https://images.unsplash.com/photo-1569050467447-ce54b3bbc37d?w=600'],
                'ago' => 60,
            ],
            [
                'user' => $tuan, 'loc' => $locs['the_note_coffee'], 'com' => $downtown,
                'type' => 'review', 'reactions' => 55, 'comments' => 18,
                'content' => 'The Note Coffee — hàng nghìn tờ note dán kín trần nhà, mỗi tờ là một câu chuyện 📝 Không gian cực kỳ độc đáo, cà phê ngon, giá hợp lý.',
                'media' => ['https://images.unsplash.com/photo-1501339847302-ac426a4a7cbb?w=600'],
                'ago' => 90,
            ],
            [
                'user' => $hoa, 'loc' => $locs['banh_mi_25'], 'com' => $downtown,
                'type' => 'checkin', 'reactions' => 22, 'comments' => 5,
                'content' => 'Bánh mì 25 — hàng dài nhưng chỉ 5 phút là có bánh 🥖 Nhân đầy, giòn tan, 25k một cái. Ăn sáng hoàn hảo!',
                'media' => ['https://images.unsplash.com/photo-1558618666-fcd25c85cd64?w=600'],
                'ago' => 120,
            ],
            [
                'user' => $nam, 'loc' => $locs['hanoi_rock_city'], 'com' => $downtown,
                'type' => 'review', 'reactions' => 41, 'comments' => 14,
                'content' => 'Hà Nội Rock City tối qua cháy quá 🔥 Ban nhạc Ngũ Cung chơi live cực đỉnh. Âm thanh tốt, không khí điên cuồng. Ai mê rock thì phải đến!',
                'media' => ['https://images.unsplash.com/photo-1506157786151-b8491531f063?w=600'],
                'ago' => 180,
            ],
            [
                'user' => $thu, 'loc' => $locs['brew_lab'], 'com' => $campus,
                'type' => 'review', 'reactions' => 33, 'comments' => 8,
                'content' => 'Brew Lab buổi sáng yên tĩnh lắm, ngồi làm việc cả ngày được ☕ Wifi nhanh, ổ cắm đầy đủ, cold brew ngon. Sinh viên mà biết chỗ này là mê ngay.',
                'media' => ['https://images.unsplash.com/photo-1509042239860-f550ce710b93?w=600'],
                'ago' => 200,
            ],
            [
                'user' => $khoa, 'loc' => $locs['campus_canteen'], 'com' => $campus,
                'type' => 'checkin', 'reactions' => 18, 'comments' => 6,
                'content' => 'Căng tin hôm nay có cơm gà đặc biệt 🍗 Đông lắm nhưng đáng. Giá 35k đầy đủ cơm + canh + tráng miệng. Sinh viên nghèo mà ăn ngon!',
                'media' => null,
                'ago' => 30,
            ],
            [
                'user' => $mod, 'loc' => $locs['indie_night_yard'], 'com' => $downtown,
                'type' => 'review', 'reactions' => 62, 'comments' => 21,
                'content' => 'Indie Night Yard tối nay có Open Mic 🎸 Đến sớm để có chỗ ngồi đẹp. Free entry, chỉ cần mua đồ uống. Không khí cực chill và nghệ.',
                'media' => ['https://images.unsplash.com/photo-1470229722913-7c0e2dbbafd3?w=600'],
                'ago' => 15,
            ],
            [
                'user' => $admin, 'loc' => $locs['com_tam_ba_ghien'], 'com' => $campus,
                'type' => 'review', 'reactions' => 27, 'comments' => 9,
                'content' => 'Cơm Tấm Bà Ghiền — bí quyết gia truyền 20 năm 🍚 Sườn nướng thơm, bì trộn giòn, nước mắm pha chuẩn vị Nam. Hàng dài nhưng xứng đáng.',
                'media' => ['https://images.unsplash.com/photo-1512058564366-18510be2db19?w=600'],
                'ago' => 240,
            ],
        ];

        $posts = [];
        foreach ($postData as $pd) {
            $mediaVal = $pd['media'] ? array_map(fn($u) => ['type' => 'image', 'url' => $u], $pd['media']) : null;
            $p = Post::updateOrCreate(
                ['user_id' => $pd['user']->id, 'content' => $pd['content']],
                [
                    'location_id'     => $pd['loc']->id,
                    'community_id'    => $pd['com']->id,
                    'type'            => $pd['type'],
                    'media'           => $mediaVal,
                    'lat'             => $pd['loc']->lat,
                    'lng'             => $pd['loc']->lng,
                    'status'          => 'active',
                    'reactions_count' => $pd['reactions'],
                    'comments_count'  => $pd['comments'],
                    'created_at'      => now()->subMinutes($pd['ago']),
                    'updated_at'      => now()->subMinutes($pd['ago']),
                ],
            );
            $posts[] = $p;
        }

        // ── Comments ────────────────────────────────────────────────────────
        $commentData = [
            [$posts[0], $hung,  'Đồng ý! Mình ăn ở đây mỗi sáng thứ 2 rồi 😍'],
            [$posts[0], $mai,   'Hàng dài không bạn ơi? Mình hay đến lúc 7h sáng'],
            [$posts[1], $linh,  'Cà phê trứng ở đây là best Hà Nội luôn ☕'],
            [$posts[1], $tuan,  'Lần đầu uống hơi ngại nhưng uống xong là ghiền ngay'],
            [$posts[2], $hoa,   'Obama ăn ở đây thật không? Mình phải thử rồi 😄'],
            [$posts[3], $nam,   'The Note Coffee view đẹp lắm, chụp ảnh cực nghệ'],
            [$posts[3], $thu,   'Mình ngồi đây cả buổi chiều, không muốn về 😂'],
            [$posts[4], $khoa,  'Bánh mì 25 ngon thật, nhưng hàng dài kinh'],
            [$posts[5], $linh,  'Rock City tối qua đỉnh thật! Mình cũng có mặt 🤘'],
            [$posts[6], $hung,  'Brew Lab wifi nhanh không bạn? Mình cần chỗ làm việc'],
            [$posts[8], $mai,   'Open Mic tối nay mình đến! Có ai đi cùng không?'],
            [$posts[8], $tuan,  'Đặt chỗ trước chưa hay cứ đến là có?'],
        ];

        foreach ($commentData as [$post, $user, $content]) {
            Comment::updateOrCreate(
                ['post_id' => $post->id, 'user_id' => $user->id, 'content' => $content],
                ['parent_id' => null, 'status' => 'active'],
            );
        }

        // ── Reactions ────────────────────────────────────────────────────────
        $reactionTypes = ['like', 'love', 'fire', 'wow'];
        $reactionPairs = [
            [$linh, $posts[0]], [$hung, $posts[0]], [$mai, $posts[0]],
            [$tuan, $posts[1]], [$hoa, $posts[1]],
            [$nam, $posts[2]], [$thu, $posts[2]],
            [$khoa, $posts[3]], [$linh, $posts[3]], [$hung, $posts[3]],
            [$mai, $posts[4]],
            [$tuan, $posts[5]], [$hoa, $posts[5]], [$nam, $posts[5]],
            [$thu, $posts[6]], [$khoa, $posts[6]],
            [$linh, $posts[7]],
            [$hung, $posts[8]], [$mai, $posts[8]], [$tuan, $posts[8]],
            [$hoa, $posts[9]],
        ];

        foreach ($reactionPairs as $i => [$user, $post]) {
            Reaction::updateOrCreate(
                ['user_id' => $user->id, 'reactable_type' => Post::class, 'reactable_id' => $post->id],
                ['type' => $reactionTypes[$i % 4]],
            );
        }

        // ── Checkins gần đây (trong 2h) — để active_users hiện trên toast ──
        $checkinData = [
            // Phở Bát Đàn — 4 người đang ở đây
            [$linh,  $locs['pho_bat_dan'],       null,                  5],
            [$hung,  $locs['pho_bat_dan'],       null,                  18],
            [$mai,   $locs['pho_bat_dan'],       null,                  35],
            [$tuan,  $locs['pho_bat_dan'],       null,                  55],
            // Cà Phê Trứng Giảng — 3 người
            [$hoa,   $locs['cafe_giang'],        null,                  10],
            [$nam,   $locs['cafe_giang'],        null,                  28],
            [$thu,   $locs['cafe_giang'],        null,                  50],
            // Indie Night Yard — 5 người (có event)
            [$mod,   $locs['indie_night_yard'],  $events['openMic'],    8],
            [$khoa,  $locs['indie_night_yard'],  $events['openMic'],    22],
            [$linh,  $locs['indie_night_yard'],  $events['openMic'],    40],
            [$hung,  $locs['indie_night_yard'],  $events['openMic'],    65],
            [$mai,   $locs['indie_night_yard'],  $events['openMic'],    85],
            // Căng Tin — 3 người (lunch rush)
            [$tuan,  $locs['campus_canteen'],    $events['lunchRush'],  12],
            [$hoa,   $locs['campus_canteen'],    $events['lunchRush'],  30],
            [$nam,   $locs['campus_canteen'],    $events['lunchRush'],  48],
            // Brew Lab — 2 người
            [$thu,   $locs['brew_lab'],          null,                  15],
            [$khoa,  $locs['brew_lab'],          null,                  45],
            // Bún Chả — 2 người
            [$admin, $locs['bun_cha_hang_manh'], null,                  20],
            [$mod,   $locs['bun_cha_hang_manh'], null,                  70],
            // Rock City — 3 người
            [$linh,  $locs['hanoi_rock_city'],   null,                  25],
            [$hung,  $locs['hanoi_rock_city'],   null,                  55],
            [$mai,   $locs['hanoi_rock_city'],   null,                  95],
        ];

        foreach ($checkinData as [$user, $loc, $event, $minutesAgo]) {
            Checkin::updateOrCreate(
                ['user_id' => $user->id, 'location_id' => $loc->id, 'event_id' => $event?->id],
                [
                    'lat'        => $loc->lat,
                    'lng'        => $loc->lng,
                    'accuracy_m' => rand(5, 20),
                    'created_at' => now()->subMinutes($minutesAgo),
                    'updated_at' => now()->subMinutes($minutesAgo),
                ],
            );
        }

        // ── Stories ──────────────────────────────────────────────────────────
        $storyData = [
            [$linh,  $locs['pho_bat_dan'],      'https://images.unsplash.com/photo-1555396273-367ea4eb4db5?w=800', 42],
            [$hung,  $locs['cafe_giang'],       'https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?w=800', 28],
            [$mai,   $locs['indie_night_yard'], 'https://images.unsplash.com/photo-1470229722913-7c0e2dbbafd3?w=800', 67],
            [$tuan,  $locs['the_note_coffee'],  'https://images.unsplash.com/photo-1501339847302-ac426a4a7cbb?w=800', 15],
            [$hoa,   $locs['hanoi_rock_city'],  'https://images.unsplash.com/photo-1506157786151-b8491531f063?w=800', 33],
            [$mod,   $locs['brew_lab'],         'https://images.unsplash.com/photo-1509042239860-f550ce710b93?w=800', 19],
        ];

        foreach ($storyData as [$user, $loc, $mediaUrl, $views]) {
            Story::updateOrCreate(
                ['user_id' => $user->id, 'media_url' => $mediaUrl],
                [
                    'location_id' => $loc->id,
                    'media_type'  => 'image',
                    'lat'         => $loc->lat,
                    'lng'         => $loc->lng,
                    'status'      => 'active',
                    'views_count' => $views,
                    'expires_at'  => now()->addHours(rand(6, 22)),
                ],
            );
        }

        // ── Report mẫu ───────────────────────────────────────────────────────
        $spamPost = Post::updateOrCreate(
            ['user_id' => $admin->id, 'content' => '[SPAM] Mua bán tài khoản game giá rẻ, liên hệ zalo...'],
            [
                'location_id' => $locs['campus_canteen']->id,
                'community_id' => $campus->id,
                'type' => 'text', 'media' => null,
                'lat' => $locs['campus_canteen']->lat,
                'lng' => $locs['campus_canteen']->lng,
                'status' => 'hidden',
                'reactions_count' => 0, 'comments_count' => 0,
            ],
        );

        Report::updateOrCreate(
            ['reporter_id' => $linh->id, 'reportable_type' => Post::class, 'reportable_id' => $spamPost->id],
            ['reason' => 'spam', 'details' => 'Quảng cáo game không liên quan.', 'status' => 'open'],
        );
    }
}
