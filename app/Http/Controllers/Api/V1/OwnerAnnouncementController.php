<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAnnouncementRequest;
use App\Services\PortalActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OwnerAnnouncementController extends Controller
{
    public function index(): JsonResponse
    {
        $items = DB::table('announcements')
            ->join('users', 'users.id', '=', 'announcements.author_id')
            ->orderByDesc('announcements.published_at')
            ->orderByDesc('announcements.id')
            ->select('announcements.id', 'announcements.title', 'announcements.body', 'announcements.published_at', 'announcements.expires_at', 'users.name as author_name')
            ->get();

        return response()->json([
            'data' => $items,
        ]);
    }

    public function store(StoreAnnouncementRequest $request): JsonResponse
    {
        $data = $request->validated();

        $id = DB::transaction(function () use ($request, $data): int {
            $announcementId = DB::table('announcements')->insertGetId([
                'author_id' => $request->user()->id,
                'title' => $data['title'],
                'body' => $data['body'],
                'published_at' => now(),
                'expires_at' => $data['expires_at'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            PortalActivity::audit($request->user()->id, 'announcement.created', 'announcement', $announcementId, ['title', 'body', 'expires_at']);

            return $announcementId;
        });

        return response()->json([
            'message' => 'Pengumuman berhasil diterbitkan.',
            'data' => DB::table('announcements')->where('id', $id)->first(),
        ], 201);
    }

    public function destroy(Request $request, int $announcement): JsonResponse
    {
        $existing = DB::table('announcements')->where('id', $announcement)->first();
        abort_unless($existing !== null, 404);

        DB::transaction(function () use ($request, $announcement): void {
            DB::table('announcements')->where('id', $announcement)->delete();
            PortalActivity::audit($request->user()->id, 'announcement.deleted', 'announcement', $announcement, []);
        });

        return response()->json([
            'message' => 'Pengumuman berhasil dihapus.',
        ]);
    }
}
