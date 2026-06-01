<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CheckinController;
use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\Api\CommunityController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\FeedController;
use App\Http\Controllers\Api\FriendController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\ReactionController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\StoryController;
use App\Http\Controllers\Api\TrendingController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| These routes are loaded by bootstrap/app.php inside the "api" middleware
| group and the "api" URL prefix, so every route declared here is served
| under "/api/*". Domain endpoints (auth, map, feed, ...) are added in
| later tasks; this file currently only wires realtime channel auth.
|
*/

/*
| Broadcasting (Reverb) channel authentication.
|
| Registered inside the "api" group so the endpoint resolves to
| POST /api/broadcasting/auth and is protected by the Sanctum token guard.
| Reverb authorizes private/presence channels (e.g. private-user.{id},
| presence-area.{geohash5}) against this endpoint.
|
| Design: 3 Realtime Architecture, 15.2 Security
| Requirements: 9.3 (private channel auth via Sanctum at /api/broadcasting/auth),
|               16.4 (TLS admin host + matching CORS)
*/
Broadcast::routes(['middleware' => ['auth:sanctum']]);

// Channel authorization callbacks (area.*, presence-area.*, private-user.*).
// The authorization business logic is implemented in task 7.2.
require __DIR__.'/channels.php';

/*
| Authenticated user probe. Confirms the Sanctum guard is wired end-to-end
| (GET /api/user returns the token owner). Used by clients to validate a token.
| Requirements: 1.4 (authenticated requests via Bearer token).
*/
Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

/*
| Auth (design 6.1). Public: register/login/google. Protected: logout/me/fcm.
| Requirements: 1.1, 1.2, 1.3, 1.6, 9.4
*/
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/google', [AuthController::class, 'google']);
    Route::post('/phone/request-otp', [AuthController::class, 'requestPhoneOtp']);
    Route::post('/phone/verify-otp', [AuthController::class, 'verifyPhoneOtp']);
    Route::post('/phone/complete-profile', [AuthController::class, 'completePhoneProfile']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/fcm-token', [AuthController::class, 'storeFcmToken']);
    });
});

Route::get('/feed', [FeedController::class, 'index']);

/*
| Public map/trending endpoints — không cần auth để toast hiện ngay khi chưa login.
| Requirements: 2.1 (nearby), 6.1 (trending)
*/
Route::prefix('map')->group(function () {
    Route::get('/bootstrap', [LocationController::class, 'bootstrap']);
    Route::get('/nearby', [LocationController::class, 'nearby']);
});

Route::prefix('trending')->group(function () {
    Route::get('/nearby', [TrendingController::class, 'nearby']);
    Route::get('/places', [TrendingController::class, 'places']);
});

/*
|--------------------------------------------------------------------------
| Protected API routes (Sanctum Bearer token required)
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->group(function () {

    /*
    | Map / Locations (design 4, 6.2)
    | Requirements: 2.1 (nearby), 4.1 (heatmap), 4.4 (trending)
    */
    Route::prefix('locations')->group(function () {
        Route::get('/nearby', [LocationController::class, 'nearby']);
        Route::get('/trending', [LocationController::class, 'trending']);
        Route::get('/{location}', [LocationController::class, 'show']);
        Route::get('/{location}/posts', [LocationController::class, 'posts']);
    });

    /*
    | Trending — hot/viral spots + top places (design 6.5, 6.7)
    | Requirements: 6.1, 6.4, 6.5, 11.2
    | (Public routes đã khai báo ở trên — block này giữ lại để auth users
    |  có thể gọi với token và nhận thêm personalized data sau này)
    */

    /*
    | Posts (design 5.1, 6.3)
    | Requirements: 5.1–5.5
    */
    Route::prefix('posts')->group(function () {
        Route::get('/', [PostController::class, 'index']);
        Route::post('/', [PostController::class, 'store']);
        Route::get('/{post}', [PostController::class, 'show']);
        Route::put('/{post}', [PostController::class, 'update']);
        Route::delete('/{post}', [PostController::class, 'destroy']);
        Route::patch('/{post}/moderate', [PostController::class, 'moderate']);

        // Comments nested under posts.
        Route::get('/{post}/comments', [CommentController::class, 'index']);
        Route::post('/{post}/comments', [CommentController::class, 'store']);
        Route::post('/{post}/reactions', [ReactionController::class, 'reactPost']);
        Route::delete('/{post}/reactions', [ReactionController::class, 'removePostReaction']);
    });

    /*
    | Comments (design 5.1)
    | Requirements: 5.1, 5.5, 13.1
    */
    Route::prefix('comments')->group(function () {
        Route::put('/{comment}', [CommentController::class, 'update']);
        Route::delete('/{comment}', [CommentController::class, 'destroy']);
        Route::patch('/{comment}/moderate', [CommentController::class, 'moderate']);
    });

    /*
    | Stories (design 5.1, 11.5)
    | Requirements: 11.1–11.5
    */
    Route::prefix('stories')->group(function () {
        Route::get('/', [StoryController::class, 'index']);
        Route::post('/', [StoryController::class, 'store']);
        Route::get('/{story}', [StoryController::class, 'show']);
        Route::delete('/{story}', [StoryController::class, 'destroy']);
        Route::patch('/{story}/moderate', [StoryController::class, 'moderate']);
    });

    /*
    | Check-ins (design 5.1, 4.2)
    | Requirements: 3.1, 3.2
    */
    Route::prefix('checkins')->group(function () {
        Route::get('/', [CheckinController::class, 'index']);
        Route::post('/', [CheckinController::class, 'store']);
        Route::delete('/{checkin}', [CheckinController::class, 'destroy']);
    });

    /*
    | Events (design 5.1)
    | Requirements: 7.1–7.3
    */
    Route::prefix('events')->group(function () {
        Route::get('/', [EventController::class, 'index']);
        Route::post('/', [EventController::class, 'store']);
        Route::get('/{event}', [EventController::class, 'show']);
        Route::put('/{event}', [EventController::class, 'update']);
        Route::delete('/{event}', [EventController::class, 'destroy']);
    });

    /*
    | Communities (design 5.1)
    | Requirements: 6.1–6.3
    */
    Route::prefix('communities')->group(function () {
        Route::get('/', [CommunityController::class, 'index']);
        Route::get('/{community}', [CommunityController::class, 'show']);
        Route::post('/{community}/join', [CommunityController::class, 'join']);
        Route::delete('/{community}/leave', [CommunityController::class, 'leave']);
        Route::get('/{community}/feed', [CommunityController::class, 'feed']);
    });

    /*
    | Reactions (design 5.1)
    | Requirements: 5.5
    */
    Route::post('/reactions', [ReactionController::class, 'toggle']);

    /*
    | Notifications (design 9)
    | Requirements: 9.1–9.3
    */
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('/read-all', [NotificationController::class, 'markAllRead']);
        Route::patch('/{notification}/read', [NotificationController::class, 'markRead']);
    });

    /*
    | Friends / contact graph
    */
    Route::prefix('friends')->group(function () {
        Route::get('/suggestions', [FriendController::class, 'suggestions']);
        Route::post('/contacts/import', [FriendController::class, 'importContacts']);
        Route::get('/requests', [FriendController::class, 'requests']);
        Route::post('/requests/{friendship}/accept', [FriendController::class, 'accept']);
        Route::post('/{user}/request', [FriendController::class, 'requestFriend']);
    });

    /*
    | Reports (design 10.2)
    | Requirements: 13.1, 13.2
    */
    Route::prefix('reports')->group(function () {
        Route::post('/', [ReportController::class, 'store']);
        Route::get('/', [ReportController::class, 'index']);
        Route::patch('/{report}/resolve', [ReportController::class, 'resolve']);
    });

    /*
    | User profiles (design 5.1, 6.1)
    | Requirements: 1.4, 2.2
    */
    Route::prefix('users')->group(function () {
        Route::put('/me', [UserController::class, 'update']);
        Route::post('/me/location', [UserController::class, 'updateLocation']);
        Route::get('/{user}', [UserController::class, 'show']);
    });
});
