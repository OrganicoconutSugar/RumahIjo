<?php

namespace App\Http\Requests;

use App\Services\RoomPhotos;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOwnerRoomRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'room_type_id' => ['required', 'integer', 'exists:room_types,id'],
            'status' => ['required', 'in:available,occupied,maintenance'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'photo_version' => ['required_with:photos,photo_count', 'string', 'size:64'],
            'photo_count' => ['required_with:photo_version,photos', 'integer', 'between:0,'.RoomPhotos::LIMIT],
            'photos' => ['array', 'list', 'max:'.RoomPhotos::LIMIT],
            'photos.*' => ['array:id,file'],
            'photos.*.id' => ['required', 'string', 'max:50'],
            'photos.*.file' => [
                'bail', 'required_if:photos.*.id,upload', 'prohibited_unless:photos.*.id,upload',
                'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=8000,max_height=8000',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'photos.max' => 'Maksimal :max foto per kamar.',
            'photos.*.file.required_if' => 'Pilih foto yang ingin diunggah.',
            'photos.*.file.image' => 'Pilih foto JPG, PNG, atau WebP yang bisa dibuka.',
            'photos.*.file.mimes' => 'Gunakan foto JPG, PNG, atau WebP.',
            'photos.*.file.max' => 'Ukuran foto setelah diperkecil masih melebihi 2 MB.',
            'photos.*.file.dimensions' => 'Dimensi foto terlalu besar.',
            'photos.*.file.uploaded' => 'Foto gagal diunggah. Coba gunakan file yang lebih kecil.',
        ];
    }
}
