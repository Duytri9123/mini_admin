<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Checkin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * CheckinController — "I'm here" events that drive the heatmap (design 5.1, 4.2).
 *
 * Requirements: 3.1 (check-in), 3.2 (heatmap update via observer)
 */
class CheckinController extends Controller
{
    /**
     * POST /checkins
     * Record a check-in at a location (optionally tied to an event).
     * CheckinObserver computes geohash6 and fires heatmap update.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'location_id' => 'required|integer|exists:locations,id',
            'event_id'    => 'nullable|integer|exists:events,id',
            'lat'         => 'required|numeric|between:-90,90',
            'lng'         => 'required|numeric|between:-180,180',
            'accuracy_m'  => 'nullable|numeric|min:0',
        ]);

        $checkin = $request->user()->checkins()->create($data);

        // Update user's last known position.
        $request->user()->forceFill([
            'last_lat'       => $data['lat'],
            'last_lng'       => $data['lng'],
            'last_active_at' => now(),
        ])->save();

        $checkin->load('location:id,name,category', 'event:id,title');

        return response()->json(['data' => $checkin], 201);
    }

    /**
     * GET /checkins
     * Recent check-ins for the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        $checkins = $request->user()
            ->checkins()
            ->with('location:id,name,category', 'event:id,title')
            ->latest()
            ->paginate($request->integer('limit', 20));

        return response()->json($checkins);
    }

    /**
     * DELETE /checkins/{checkin}
     * Remove own check-in.
     */
    public function destroy(Request $request, Checkin $checkin): JsonResponse
    {
        $this->authorize('delete', $checkin);

        $checkin->delete();

        return response()->json(['message' => 'Đã xóa check-in.']);
    }
}
