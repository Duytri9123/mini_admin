<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * EventController — scheduled events at locations (design 5.1).
 *
 * Requirements: 7.1 (list), 7.2 (create), 7.3 (update/cancel)
 */
class EventController extends Controller
{
    /**
     * GET /events
     * Upcoming/live events, optionally filtered by community or location.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'community_id' => 'sometimes|integer|exists:communities,id',
            'location_id'  => 'sometimes|integer|exists:locations,id',
            'status'       => 'sometimes|in:upcoming,live,ended',
            'limit'        => 'sometimes|integer|min:1|max:50',
        ]);

        $query = Event::with(
            'location:id,name,category,lat,lng',
            'community:id,name,slug',
            'creator:id,name,username,avatar_url',
        )->latest('starts_at');

        if ($request->filled('community_id')) {
            $query->where('community_id', $request->community_id);
        }

        if ($request->filled('location_id')) {
            $query->where('location_id', $request->location_id);
        }

        $query->where('status', $request->input('status', 'upcoming'));

        return response()->json($query->paginate($request->integer('limit', 20)));
    }

    /**
     * POST /events
     * Create a new event (moderator/admin only).
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('moderate');

        $data = $request->validate([
            'location_id'  => 'required|integer|exists:locations,id',
            'community_id' => 'nullable|integer|exists:communities,id',
            'title'        => 'required|string|max:200',
            'description'  => 'nullable|string|max:2000',
            'starts_at'    => 'required|date|after:now',
            'ends_at'      => 'required|date|after:starts_at',
        ]);

        $event = Event::create([
            ...$data,
            'created_by' => $request->user()->id,
            'status'     => 'upcoming',
        ]);

        $event->load('location:id,name', 'community:id,name', 'creator:id,name,username');

        return response()->json(['data' => $event], 201);
    }

    /**
     * GET /events/{event}
     * Single event detail with check-in count.
     */
    public function show(Event $event): JsonResponse
    {
        $event->load(
            'location:id,name,category,lat,lng',
            'community:id,name,slug',
            'creator:id,name,username,avatar_url',
        )->loadCount('checkins');

        return response()->json(['data' => $event]);
    }

    /**
     * PUT /events/{event}
     * Update event (moderator/admin only).
     */
    public function update(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('moderate');

        $data = $request->validate([
            'title'       => 'sometimes|string|max:200',
            'description' => 'sometimes|string|max:2000',
            'starts_at'   => 'sometimes|date',
            'ends_at'     => 'sometimes|date|after:starts_at',
            'status'      => 'sometimes|in:upcoming,live,ended',
        ]);

        $event->update($data);

        return response()->json(['data' => $event]);
    }

    /**
     * DELETE /events/{event}
     * Cancel/delete an event (moderator/admin only).
     */
    public function destroy(Event $event): JsonResponse
    {
        Gate::authorize('moderate');

        $event->delete();

        return response()->json(['message' => 'Đã xóa sự kiện.']);
    }
}
