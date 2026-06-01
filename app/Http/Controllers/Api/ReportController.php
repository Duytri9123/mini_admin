<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\Story;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * ReportController — user-facing content reporting (design 10.2).
 *
 * Requirements: 13.1 (file report), 13.2 (moderation queue)
 */
class ReportController extends Controller
{
    /**
     * POST /reports
     * File a report against a post, story, or comment.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reportable_type' => 'required|in:post,story,comment',
            'reportable_id'   => 'required|integer',
            'reason'          => 'required|in:spam,harassment,inappropriate,misinformation,other',
            'details'         => 'nullable|string|max:500',
        ]);

        $modelClass = match ($data['reportable_type']) {
            'post'    => Post::class,
            'story'   => Story::class,
            'comment' => Comment::class,
        };

        $target = $modelClass::findOrFail($data['reportable_id']);

        // Prevent duplicate open reports from the same user.
        $existing = Report::where([
            'reporter_id'     => $request->user()->id,
            'reportable_type' => $target->getMorphClass(),
            'reportable_id'   => $target->id,
            'status'          => 'open',
        ])->first();

        if ($existing) {
            return response()->json(['message' => 'Bạn đã báo cáo nội dung này rồi.'], 422);
        }

        $report = Report::create([
            'reporter_id'     => $request->user()->id,
            'reportable_type' => $target->getMorphClass(),
            'reportable_id'   => $target->id,
            'reason'          => $data['reason'],
            'details'         => $data['details'] ?? null,
            'status'          => 'open',
        ]);

        return response()->json(['data' => $report], 201);
    }

    /**
     * GET /reports
     * Moderation queue (moderator/admin only).
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('moderate');

        $request->validate([
            'status' => 'sometimes|in:open,reviewing,resolved,dismissed',
            'limit'  => 'sometimes|integer|min:1|max:50',
        ]);

        $reports = Report::with([
            'reporter:id,name,username,avatar_url',
            'reportable',
        ])
            ->where('status', $request->input('status', 'open'))
            ->latest()
            ->paginate($request->integer('limit', 20));

        return response()->json($reports);
    }

    /**
     * PATCH /reports/{report}/resolve
     * Resolve or dismiss a report (moderator/admin only).
     */
    public function resolve(Request $request, Report $report): JsonResponse
    {
        Gate::authorize('moderate');

        $data = $request->validate([
            'status'     => 'required|in:resolved,dismissed',
            'resolution' => 'nullable|string|max:500',
        ]);

        $report->update([
            'status'      => $data['status'],
            'resolution'  => $data['resolution'] ?? null,
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
        ]);

        return response()->json(['data' => $report]);
    }
}
