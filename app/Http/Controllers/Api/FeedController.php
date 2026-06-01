<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeedController extends Controller
{
    /** GET /feed — local feed for area/community/location scopes. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['sometimes', 'in:area,community,location'],
            'ref' => ['nullable', 'string', 'max:64'],
            'cursor' => ['nullable', 'string'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $limit = (int) ($data['limit'] ?? 20);
        $scope = $data['scope'] ?? 'area';
        $ref = $data['ref'] ?? null;

        $query = Post::with('user:id,name,display_name,username,avatar_url')
            ->where('status', 'active')
            ->latest('id');

        if ($ref) {
            if ($scope === 'community') {
                $query->where('community_id', $ref);
            } elseif ($scope === 'location') {
                $query->where('location_id', $ref);
            } else {
                $query->where('geohash6', 'like', $ref.'%');
            }
        }

        if (! empty($data['cursor'])) {
            $query->where('id', '<', (int) $data['cursor']);
        }

        $items = $query->limit($limit + 1)->get();
        $hasMore = $items->count() > $limit;
        $pageItems = $items->take($limit)->values();

        return response()->json([
            'data' => PostResource::collection($pageItems),
            'meta' => [
                'nextCursor' => $hasMore ? (string) $pageItems->last()?->id : null,
            ],
        ]);
    }
}
