<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Services\HeatmapAggregator;
use Illuminate\Database\Seeder;

/**
 * HeatDataSeeder — seed heat scores vào cache để RankingService
 * trả về nhiều trending spots (không chỉ spots có event).
 *
 * Mô phỏng hoạt động thực tế: check-in, post, reaction, story
 * tại các địa điểm mock trong 2h qua.
 */
class HeatDataSeeder extends Seeder
{
    public function run(): void
    {
        /** @var HeatmapAggregator $heatmap */
        $heatmap = app(HeatmapAggregator::class);
        $now = now()->getTimestamp();

        // Trọng số (mirror RLS_HEAT_WEIGHTS frontend)
        $weights = [
            'checkin'  => 3.0,
            'post'     => 2.0,
            'story'    => 2.0,
            'reaction' => 1.0,
        ];

        // Dữ liệu heat mock: [location_name, category, events]
        // events = [[type, count, minutes_ago], ...]
        $heatData = [
            'Phở Bát Đàn' => [
                'category' => 'food',
                'events' => [
                    ['checkin', 4, 10], ['post', 2, 25], ['reaction', 8, 30],
                    ['checkin', 2, 45], ['story', 1, 60],
                ],
            ],
            'Cà Phê Trứng Giảng' => [
                'category' => 'cafe',
                'events' => [
                    ['checkin', 3, 15], ['post', 3, 45], ['reaction', 12, 50],
                    ['story', 2, 70], ['checkin', 1, 90],
                ],
            ],
            'Indie Night Yard' => [
                'category' => 'event',
                'events' => [
                    ['checkin', 5, 8], ['post', 4, 15], ['reaction', 20, 20],
                    ['story', 3, 35], ['checkin', 3, 50], ['reaction', 15, 60],
                ],
            ],
            'Căng Tin Đại Học' => [
                'category' => 'campus',
                'events' => [
                    ['checkin', 3, 12], ['post', 2, 30], ['reaction', 6, 35],
                    ['checkin', 2, 50],
                ],
            ],
            'Bún Chả Hàng Mành' => [
                'category' => 'food',
                'events' => [
                    ['checkin', 2, 20], ['post', 2, 60], ['reaction', 7, 65],
                    ['story', 1, 80],
                ],
            ],
            'The Note Coffee' => [
                'category' => 'cafe',
                'events' => [
                    ['checkin', 2, 30], ['post', 3, 90], ['reaction', 18, 95],
                    ['story', 2, 110],
                ],
            ],
            'Hà Nội Rock City' => [
                'category' => 'nightlife',
                'events' => [
                    ['checkin', 3, 25], ['post', 2, 55], ['reaction', 14, 60],
                    ['story', 1, 75],
                ],
            ],
            'Brew Lab Campus' => [
                'category' => 'cafe',
                'events' => [
                    ['checkin', 2, 15], ['post', 2, 45], ['reaction', 5, 50],
                ],
            ],
            'Bánh Mì 25' => [
                'category' => 'food',
                'events' => [
                    ['checkin', 2, 20], ['post', 1, 60], ['reaction', 4, 65],
                ],
            ],
            'Cơm Tấm Bà Ghiền' => [
                'category' => 'food',
                'events' => [
                    ['checkin', 1, 40], ['post', 2, 120], ['reaction', 9, 125],
                ],
            ],
        ];

        $locations = Location::all()->keyBy('name');
        $seeded = 0;

        foreach ($heatData as $locationName => $data) {
            $location = $locations->get($locationName);
            if (! $location || ! $location->geohash6) {
                // Nếu chưa có geohash6, dùng geohash tính từ lat/lng
                $geohash = $this->simpleGeohash($location?->lat ?? 21.03, $location?->lng ?? 105.85);
                if ($location) {
                    $location->update(['geohash6' => $geohash]);
                }
            } else {
                $geohash = $location->geohash6;
            }

            foreach ($data['events'] as [$type, $count, $minutesAgo]) {
                $eventTs = $now - ($minutesAgo * 60);
                $weight = $weights[$type] ?? 1.0;

                for ($i = 0; $i < $count; $i++) {
                    // Phân tán nhẹ thời gian để velocity tính được
                    $ts = $eventTs + ($i * 30);
                    $heatmap->addEvent($geohash, $data['category'], $weight, $ts);
                }
            }

            $seeded++;
        }

        $this->command?->info("Heat data seeded for {$seeded} locations.");
    }

    /**
     * Tính geohash6 đơn giản từ lat/lng (base32 encoding).
     * Dùng khi location chưa có geohash6 trong DB.
     */
    private function simpleGeohash(float $lat, float $lng, int $precision = 6): string
    {
        $base32 = '0123456789bcdefghjkmnpqrstuvwxyz';
        $minLat = -90.0; $maxLat = 90.0;
        $minLng = -180.0; $maxLng = 180.0;
        $hash = '';
        $bits = 0;
        $bitsTotal = 0;
        $hashValue = 0;
        $isEven = true;

        while (strlen($hash) < $precision) {
            if ($isEven) {
                $mid = ($minLng + $maxLng) / 2;
                if ($lng > $mid) { $hashValue = ($hashValue << 1) | 1; $minLng = $mid; }
                else             { $hashValue = ($hashValue << 1);     $maxLng = $mid; }
            } else {
                $mid = ($minLat + $maxLat) / 2;
                if ($lat > $mid) { $hashValue = ($hashValue << 1) | 1; $minLat = $mid; }
                else             { $hashValue = ($hashValue << 1);     $maxLat = $mid; }
            }
            $isEven = !$isEven;
            if (++$bits === 5) {
                $hash .= $base32[$hashValue];
                $bits = 0;
                $hashValue = 0;
            }
        }
        return $hash;
    }
}
