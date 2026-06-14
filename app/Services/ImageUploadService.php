<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ImageUploadService
{
    public function upload(UploadedFile $file, string $directory = 'places', ?string $disk = null): string
    {
        $this->validate($file);

        $diskName = $disk ?: config('filesystems.default');
        $path = $file->store($directory, $diskName);

        return Storage::disk($diskName)->url($path);
    }

    public function uploadMany(array $files, string $directory = 'places', ?string $disk = null): array
    {
        $urls = [];

        foreach ($files as $file) {
            $urls[] = $this->upload($file, $directory, $disk);
        }

        return $urls;
    }

    private function validate(UploadedFile $file): void
    {
        $validator = Validator::make([
            'image' => $file,
        ], [
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:5120'],
        ]);

        if ($validator->fails()) {
            throw ValidationException::withMessages([
                'images' => $validator->errors()->all(),
            ]);
        }
    }
}