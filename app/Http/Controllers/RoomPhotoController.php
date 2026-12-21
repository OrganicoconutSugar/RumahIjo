<?php

namespace App\Http\Controllers;

use App\Services\RoomPhotos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RoomPhotoController extends Controller
{
    public function __invoke(int $room, string $filename): BinaryFileResponse
    {
        $photos = DB::table('rooms')->where('id', $room)->where('is_active', true)->value('photos');
        abort_unless($photos && in_array($filename, RoomPhotos::ids($photos), true), 404);

        $path = 'room-photos/'.$room.'/'.$filename;
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=0, must-revalidate',
        ]);
    }
}
