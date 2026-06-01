<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * NotificationController — per-user inbox (design 5.1, 9).
 *
 * Requirements: 9.1 (list), 9.2 (mark read), 9.3 (unread count)
 */
class NotificationController extends Controller
{
    /**
     * GET /notifications
     * Paginated notification inbox for the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        $notifications = $request->user()
            ->notifications()
            ->latest()
            ->paginate($request->integer('limit', 30));

        return response()->json($notifications);
    }

    /**
     * GET /notifications/unread-count
     * Number of unread notifications.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        $count = $request->user()
            ->notifications()
            ->where('is_read', false)
            ->count();

        return response()->json(['data' => ['count' => $count]]);
    }

    /**
     * PATCH /notifications/{notification}/read
     * Mark a single notification as read.
     */
    public function markRead(Request $request, Notification $notification): JsonResponse
    {
        // Ensure the notification belongs to the authenticated user.
        if ($notification->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Không tìm thấy.'], 404);
        }

        $notification->update(['is_read' => true]);

        return response()->json(['data' => $notification]);
    }

    /**
     * POST /notifications/read-all
     * Mark all notifications as read.
     */
    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()
            ->notifications()
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return response()->json(['message' => 'Đã đánh dấu tất cả là đã đọc.']);
    }
}
