<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FriendController extends Controller
{
    /** GET /friends/suggestions */
    public function suggestions(Request $request): JsonResponse
    {
        $user = $request->user();
        $connectedIds = $this->connectedUserIds($user->id);

        $suggestions = User::query()
            ->where('id', '!=', $user->id)
            ->where('status', 'active')
            ->whereNotIn('id', $connectedIds)
            ->withCount('posts')
            ->latest('last_active_at')
            ->limit(20)
            ->get()
            ->map(fn (User $candidate) => $this->formatSuggestion($candidate, 'nearby'));

        return response()->json(['data' => $suggestions]);
    }

    /** POST /friends/contacts/import */
    public function importContacts(Request $request): JsonResponse
    {
        $data = $request->validate([
            'contacts' => ['required', 'array', 'max:1000'],
            'contacts.*.name' => ['nullable', 'string', 'max:120'],
            'contacts.*.phone' => ['required', 'string', 'max:32'],
        ]);

        $user = $request->user();
        $phones = collect($data['contacts'])
            ->pluck('phone')
            ->map(fn (string $phone) => $this->normalizePhone($phone))
            ->filter()
            ->unique()
            ->values();

        $connectedIds = $this->connectedUserIds($user->id);

        $matches = User::query()
            ->where('id', '!=', $user->id)
            ->whereIn('phone', $phones)
            ->whereNotIn('id', $connectedIds)
            ->withCount('posts')
            ->get();

        return response()->json([
            'data' => [
                'matchedCount' => $matches->count(),
                'invitedCount' => max(0, $phones->count() - $matches->count()),
                'suggestions' => $matches
                    ->map(fn (User $candidate) => $this->formatSuggestion($candidate, 'contacts'))
                    ->values(),
            ],
        ]);
    }

    /** POST /friends/{user}/request */
    public function requestFriend(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        abort_if($actor->id === $user->id, 422, 'Không thể kết bạn với chính mình.');

        $firstId = min($actor->id, $user->id);
        $secondId = max($actor->id, $user->id);

        $existing = Friendship::where(function ($query) use ($actor, $user) {
            $query
                ->where('requester_id', $actor->id)
                ->where('addressee_id', $user->id);
        })->orWhere(function ($query) use ($actor, $user) {
            $query
                ->where('requester_id', $user->id)
                ->where('addressee_id', $actor->id);
        })->first();

        if ($existing) {
            return response()->json(['data' => $existing]);
        }

        $friendship = DB::transaction(function () use ($actor, $user, $firstId, $secondId) {
            return Friendship::firstOrCreate(
                ['requester_id' => $firstId, 'addressee_id' => $secondId],
                [
                    'requester_id' => $actor->id,
                    'addressee_id' => $user->id,
                    'status' => 'pending',
                ],
            );
        });

        return response()->json(['data' => $friendship], 201);
    }

    /** GET /friends/requests */
    public function requests(Request $request): JsonResponse
    {
        $items = Friendship::with('requester:id,name,display_name,username,avatar_url,phone')
            ->where('addressee_id', $request->user()->id)
            ->where('status', 'pending')
            ->latest()
            ->get();

        return response()->json(['data' => $items]);
    }

    /** POST /friends/requests/{friendship}/accept */
    public function accept(Request $request, Friendship $friendship): JsonResponse
    {
        abort_if($friendship->addressee_id !== $request->user()->id, 403);

        $friendship->forceFill([
            'status' => 'accepted',
            'accepted_at' => now(),
        ])->save();

        return response()->json(['data' => $friendship]);
    }

    /**
     * @return array<int>
     */
    private function connectedUserIds(int $userId): array
    {
        return Friendship::query()
            ->where('requester_id', $userId)
            ->orWhere('addressee_id', $userId)
            ->get()
            ->flatMap(fn (Friendship $friendship) => [
                $friendship->requester_id,
                $friendship->addressee_id,
            ])
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSuggestion(User $candidate, string $source): array
    {
        return [
            'id' => $candidate->id,
            'displayName' => $candidate->display_name ?: $candidate->name,
            'phone' => $candidate->phone,
            'avatarUrl' => $candidate->avatar_url,
            'source' => $source,
            'status' => 'suggested',
            'mutualCount' => 0,
            'postsCount' => (int) ($candidate->posts_count ?? 0),
            'distanceLabel' => null,
            'lastActiveLabel' => optional($candidate->last_active_at)->diffForHumans(),
        ];
    }

    private function normalizePhone(string $phone): string
    {
        $raw = preg_replace('/[\s\.\-]/', '', $phone) ?? $phone;

        if (str_starts_with($raw, '0')) {
            return '+84'.substr($raw, 1);
        }

        return $raw;
    }
}
