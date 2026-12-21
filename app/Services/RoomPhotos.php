<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class RoomPhotos
{
    public const LIMIT = 8;

    private const DEFAULTS = ['entrance', 'corner', 'counter', 'bathroom'];

    /** @return list<string> */
    public static function ids(?string $photos): array
    {
        return $photos === null ? self::DEFAULTS : json_decode($photos, true, flags: JSON_THROW_ON_ERROR);
    }

    public static function version(object $room): string
    {
        return hash('sha256', $room->id.':'.implode(',', self::ids($room->photos)));
    }

    /** @return list<array{id: string, src?: string}> */
    public static function present(object $room): array
    {
        return array_map(static function (string $id) use ($room): array {
            if (in_array($id, self::DEFAULTS, true)) {
                return ['id' => $id];
            }

            return [
                'id' => $id,
                'src' => route('room.photo', ['room' => $room->id, 'filename' => $id], absolute: false),
            ];
        }, self::ids($room->photos));
    }

    /**
     * Called while holding the room lock. Only files in this room's current
     * gallery can be retained. Shared photos never exist on the upload disk.
     *
     * @param  list<array{id: string, file?: UploadedFile}>  $photos
     */
    public static function replace(object $room, string $version, array $photos): ?string
    {
        if ($version !== self::version($room)) {
            throw ValidationException::withMessages(['photos' => 'Foto kamar sudah berubah. Muat ulang halaman sebelum mengedit lagi.']);
        }

        $current = self::ids($room->photos);
        $allowed = array_unique([...self::DEFAULTS, ...$current]);
        $next = [];
        $directory = 'room-photos/'.$room->id;

        foreach ($photos as $photo) {
            $id = $photo['id'];
            if ($id === 'upload') {
                $path = $photo['file']->store($directory, 'local');
                if (! $path) {
                    throw ValidationException::withMessages(['photos' => 'Foto gagal disimpan. Silakan coba lagi.']);
                }
                DB::afterRollBack(fn () => Storage::disk('local')->delete($path));
                $id = basename($path);
            } elseif (! in_array($id, $allowed, true) || in_array($id, $next, true)) {
                throw ValidationException::withMessages(['photos' => 'Foto tidak dikenali atau dipilih dua kali.']);
            }
            $next[] = $id;
        }

        foreach (array_diff($current, self::DEFAULTS, $next) as $removed) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($directory.'/'.$removed));
        }

        return $next === self::DEFAULTS ? null : json_encode($next, JSON_THROW_ON_ERROR);
    }
}
