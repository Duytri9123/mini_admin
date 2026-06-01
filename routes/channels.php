<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Channel authorization callbacks for the Reverb channels described in the
| design (§3.1 Channel model, §7 Realtime event contracts). Authorization for
| private/presence channels is evaluated through POST /api/broadcasting/auth
| using the Sanctum guard (wired in routes/api.php via Broadcast::routes()).
|
| Channel model (design §3.1):
|   area.{geohash}            public   — live marker / feed / activity deltas
|                                        for a viewport geohash cell. PUBLIC:
|                                        no authorization callback is required
|                                        (clients use Echo.channel(...)). Carries
|                                        only COARSE geohash-cell activity, never
|                                        raw user coordinates (Req 16.3).
|   presence-area.{geohash5}  presence — "who is active in this ~4.9km cell";
|                                        powers the live activity counter. Any
|                                        authenticated user may join; the
|                                        callback returns coarse member info only.
|   private-user.{userId}     private  — per-user notifications; a user may only
|                                        subscribe to their own id (Req 9.3).
|
| Requirements: 9.3 (private channel auth via Sanctum), 12.1 (viewport area +
|               own private channel), 16.3 (public channels carry only coarse
|               geohash activity — no exact coordinates / no PII).
*/

/*
| area.{geohash} — PUBLIC.
|
| Public channels are not authorized server-side: the Pusher/Reverb protocol
| never routes public-channel subscriptions through /api/broadcasting/auth, so
| no Broadcast::channel() callback is registered for `area.*`. This is
| intentional and keeps area channels open for anonymous map viewers (Req 12.1).
| Only coarse geohash-cell deltas are broadcast on these channels (Req 16.3);
| the broadcast events (task 11.1) are responsible for excluding raw coordinates.
*/

/*
| presence-area.{geohash5} — PRESENCE.
|
| Authorized for any authenticated user. Returning an array (truthy) authorizes
| the subscription and registers the returned payload as this member's presence
| info; returning null/false denies it. The payload is intentionally minimal
| (design §7.2 AreaPresenceMember): coarse identity only, no location data.
|
| The {geohash5} segment is constrained to a 5-character base-32 geohash so the
| presence "area" stays coarse (~4.9km cell), aligning with Req 16.3.
*/
Broadcast::channel('presence-area.{geohash5}', function (User $user, string $geohash5) {
    if (! preg_match('/^[0-9bcdefghjkmnpqrstuvwxyz]{5}$/', $geohash5)) {
        return null;
    }

    return [
        'userId' => (int) $user->id,
        'displayName' => $user->display_name ?? $user->name,
        'avatarUrl' => $user->avatar_url,
    ];
});

/*
| private-user.{userId} — PRIVATE (Req 9.3).
|
| A user may only subscribe to the channel matching their own id, so a token
| holder can never listen to another user's notifications.
*/
Broadcast::channel('private-user.{userId}', function (User $user, int $userId) {
    return (int) $user->id === $userId;
});
