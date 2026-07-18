<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ImageUploadService
{
    public function upload(
        UploadedFile $file,
        string $directory = 'places',
        ?string $disk = null,
        string $errorKey = 'images'
    ): string
    {
        $this->validate($file, $errorKey);

        $diskName = $disk ?: config('filesystems.default');
        $path = $file->store($directory, $diskName);

        return Storage::disk($diskName)->url($path);
    }

    public function uploadMany(
        array $files,
        string $directory = 'places',
        ?string $disk = null,
        string $errorKey = 'images'
    ): array
    {
        $urls = [];

        foreach ($files as $file) {
            $urls[] = $this->upload($file, $directory, $disk, $errorKey);
        }

        return $urls;
    }

    private function validate(UploadedFile $file, string $errorKey): void
    {
        $validator = Validator::make([
            'image' => $file,
        ], [
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:5120'],
        ]);

        if ($validator->fails()) {
            throw ValidationException::withMessages([
                $errorKey => $validator->errors()->all(),
            ]);
        }
    }
}
