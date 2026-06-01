<?php

namespace Tests\Feature;

use App\Events\ActivityCounterUpdated;
use App\Events\NewFeedItem;
use App\Events\NewMarker;
use App\Events\NotificationReceived;
use App\Services\GeohashService;
use Tests\TestCase;

/**
 * Verifies the realtime broadcast event contracts (design §7):
 *  - broadcastAs() names match the client Echo listeners (`.NewMarker`, ...)
 *  - broadcastOn() targets the correct channel (public area.* vs private user.*)
 *  - every payload carries a uuid `id` for client idempotency (design 3.3)
 *  - public area events expose only coarse geohash, never raw user coordinates
 *    (Requirement 16.3)
 *
 * Requirements: 3.6, 4.7, 5.4, 9.2, 16.3
 * Design: 7 Realtime Event Contracts, 3.1 Channels
 */
class BroadcastEventContractTest extends TestCase
{
    private function assertIsUuid(string $value): void
    {
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            $value,
            'payload id must be a uuid for client idempotency'
        );
    }

    public function test_new_marker_contract_and_coarse_coordinates(): void
    {
        // A raw GPS fix inside geohash cell "w3gv5" (somewhere in SE Asia).
        $geohash = 'w3gv5';
        $rawLat = 10.7769123;
        $rawLng = 106.7009456;

        $event = new NewMarker(
            geohash: $geohash,
            markerId: 'post-42',
            type: 'post',
            lat: $rawLat,
            lng: $rawLng,
            thumbnailUrl: 'https://cdn.example/p/42.jpg',
            label: 'Highlands Coffee',
            badge: ['kind' => 'count', 'value' => '12'],
        );

        $this->assertSame('NewMarker', $event->broadcastAs());
        $this->assertSame('area.'.$geohash, (string) $event->broadcastOn());

        $payload = $event->broadcastWith();

        $this->assertIsUuid($payload['id']);
        $this->assertSame('post-42', $payload['markerId']);
        $this->assertSame('post', $payload['type']);
        $this->assertSame('https://cdn.example/p/42.jpg', $payload['thumbnailUrl']);
        $this->assertSame('Highlands Coffee', $payload['label']);
        $this->assertSame(['kind' => 'count', 'value' => '12'], $payload['badge']);
        $this->assertArrayHasKey('createdAt', $payload);

        // Req 16.3: the broadcast coordinate must be the cell centre, NOT the
        // raw fix. It must therefore differ from the raw GPS value and lie
        // inside the geohash cell bounds.
        [$minLat, $minLng, $maxLat, $maxLng] = (new GeohashService)->bounds($geohash);

        $this->assertNotSame($rawLat, $payload['lat'], 'raw latitude must not be broadcast');
        $this->assertNotSame($rawLng, $payload['lng'], 'raw longitude must not be broadcast');
        $this->assertEqualsWithDelta(($minLat + $maxLat) / 2, $payload['lat'], 1e-9);
        $this->assertEqualsWithDelta(($minLng + $maxLng) / 2, $payload['lng'], 1e-9);
        $this->assertGreaterThanOrEqual($minLat, $payload['lat']);
        $this->assertLessThanOrEqual($maxLat, $payload['lat']);
        $this->assertGreaterThanOrEqual($minLng, $payload['lng']);
        $this->assertLessThanOrEqual($maxLng, $payload['lng']);
    }

    public function test_new_marker_omits_optional_fields_when_absent(): void
    {
        $event = new NewMarker(
            geohash: 'w3gv5',
            markerId: 'checkin-7',
            type: 'cafe',
            lat: 10.5,
            lng: 106.5,
            thumbnailUrl: 'https://cdn.example/c/7.jpg',
        );

        $payload = $event->broadcastWith();

        $this->assertArrayNotHasKey('label', $payload);
        $this->assertArrayNotHasKey('badge', $payload);
    }

    public function test_activity_counter_contract_and_no_coordinates(): void
    {
        $event = new ActivityCounterUpdated(
            geohash6: 'w3gv5kd',
            activeCount: 23,
            heatScore: 8.75,
            category: 'cafe',
        );

        $this->assertSame('ActivityCounterUpdated', $event->broadcastAs());
        $this->assertSame('area.w3gv5kd', (string) $event->broadcastOn());

        $payload = $event->broadcastWith();

        $this->assertIsUuid($payload['id']);
        $this->assertSame('w3gv5kd', $payload['geohash6']);
        $this->assertSame(23, $payload['activeCount']);
        $this->assertSame(8.75, $payload['heatScore']);
        $this->assertSame('cafe', $payload['category']);

        // Req 16.3: no raw coordinate fields on a public channel.
        $this->assertArrayNotHasKey('lat', $payload);
        $this->assertArrayNotHasKey('lng', $payload);
    }

    public function test_activity_counter_clamps_negative_count(): void
    {
        // Req 4.6 invariant mirrored on the wire: counter never negative.
        $event = new ActivityCounterUpdated('w3gv5', -5, 0.0, null);

        $this->assertSame(0, $event->broadcastWith()['activeCount']);
        $this->assertNull($event->broadcastWith()['category']);
    }

    public function test_new_feed_item_contract_and_no_coordinates(): void
    {
        $event = new NewFeedItem(
            geohash: 'w3gv5',
            postId: 99,
            type: 'review',
            authorName: 'Linh',
            authorAvatar: 'https://cdn.example/u/linh.png',
            excerpt: 'Best bánh mì in the district',
            thumbnailUrl: 'https://cdn.example/p/99.jpg',
            locationName: 'Bánh Mì Huỳnh Hoa',
        );

        $this->assertSame('NewFeedItem', $event->broadcastAs());
        $this->assertSame('area.w3gv5', (string) $event->broadcastOn());

        $payload = $event->broadcastWith();

        $this->assertIsUuid($payload['id']);
        $this->assertSame(99, $payload['postId']);
        $this->assertSame('review', $payload['type']);
        $this->assertSame('Linh', $payload['authorName']);
        $this->assertSame('https://cdn.example/u/linh.png', $payload['authorAvatar']);
        $this->assertSame('Best bánh mì in the district', $payload['excerpt']);
        $this->assertSame('https://cdn.example/p/99.jpg', $payload['thumbnailUrl']);
        $this->assertSame('Bánh Mì Huỳnh Hoa', $payload['locationName']);
        $this->assertArrayHasKey('createdAt', $payload);

        // Req 16.3: no raw coordinate fields on a public channel.
        $this->assertArrayNotHasKey('lat', $payload);
        $this->assertArrayNotHasKey('lng', $payload);
    }

    public function test_notification_received_contract_on_private_channel(): void
    {
        $event = new NotificationReceived(
            userId: 7,
            type: 'friend_checkin',
            title: 'Bạn của bạn vừa check-in',
            body: 'Minh đã check-in tại The Coffee House',
            data: ['locationId' => 123, 'checkinId' => 456],
        );

        $this->assertSame('NotificationReceived', $event->broadcastAs());
        // PrivateChannel prepends the `private-` prefix → matches channels.php.
        $this->assertSame('private-user.7', (string) $event->broadcastOn());

        $payload = $event->broadcastWith();

        $this->assertIsUuid($payload['id']);
        $this->assertSame('friend_checkin', $payload['type']);
        $this->assertSame('Bạn của bạn vừa check-in', $payload['title']);
        $this->assertSame('Minh đã check-in tại The Coffee House', $payload['body']);
        $this->assertSame(['locationId' => 123, 'checkinId' => 456], $payload['data']);
        $this->assertArrayHasKey('createdAt', $payload);
    }

    public function test_supplied_id_is_preserved_for_idempotency(): void
    {
        $id = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';

        $event = new ActivityCounterUpdated('w3gv5', 1, 1.0, null, id: $id);

        $this->assertSame($id, $event->broadcastWith()['id']);
    }

    public function test_all_public_area_events_implement_should_broadcast(): void
    {
        $contract = \Illuminate\Contracts\Broadcasting\ShouldBroadcast::class;

        $this->assertInstanceOf($contract, new ActivityCounterUpdated('w3gv5', 1, 1.0, null));
        $this->assertInstanceOf($contract, new NewMarker('w3gv5', 'm1', 'post', 1.0, 1.0, 't'));
        $this->assertInstanceOf($contract, new NewFeedItem('w3gv5', 1, 'text', 'A', 'a', 'x'));
        $this->assertInstanceOf($contract, new NotificationReceived(1, 'trending', 't', 'b'));
    }
}
