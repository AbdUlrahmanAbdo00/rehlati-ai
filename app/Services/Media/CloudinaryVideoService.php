<?php

namespace App\Services\Media;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class CloudinaryVideoService
{
    public function uploadRemoteVideo(
        string $sourceUrl,
        ?string $publicId = null,
        array $options = []
    ): array {
        $cloudName = (string) config('services.cloudinary.cloud_name');
        $apiKey = (string) config('services.cloudinary.api_key');
        $apiSecret = (string) config('services.cloudinary.api_secret');
        $timeout = max(10, (int) config('services.cloudinary.timeout', 90));

        if ($cloudName === '' || $apiKey === '' || $apiSecret === '') {
            throw new RuntimeException('Cloudinary is not configured.');
        }

        $payload = array_filter([
            'file' => $sourceUrl,
            'timestamp' => time(),
            'folder' => $options['folder'] ?? config('services.cloudinary.folder', 'rehlati/place-media'),
            'public_id' => $publicId ?? ($options['public_id'] ?? null),
            'overwrite' => 'true',
            'invalidate' => 'true',
            'upload_preset' => config('services.cloudinary.upload_preset') ?: null,
        ], static fn ($value): bool => $value !== null && $value !== '');

        $payload['api_key'] = $apiKey;
        $payload['signature'] = $this->signature($payload, $apiSecret);

        $response = Http::asForm()
            ->timeout($timeout)
            ->post("https://api.cloudinary.com/v1_1/{$cloudName}/video/upload", $payload);

        if (! $response->successful()) {
            throw new RuntimeException(
                'Cloudinary upload failed: '.$response->status().' '.$response->body()
            );
        }

        $data = $response->json();
        if (! is_array($data) || empty($data['secure_url']) || empty($data['public_id'])) {
            throw new RuntimeException('Cloudinary returned an invalid upload response.');
        }

        return [
            'provider' => 'cloudinary',
            'cloud_name' => $cloudName,
            'public_id' => (string) $data['public_id'],
            'secure_url' => (string) $data['secure_url'],
            'thumbnail_url' => $this->thumbnailUrl($data, $cloudName),
            'duration_seconds' => isset($data['duration']) ? (float) $data['duration'] : null,
            'bytes' => isset($data['bytes']) ? (int) $data['bytes'] : null,
            'version' => $data['version'] ?? null,
            'format' => $data['format'] ?? null,
            'raw' => $data,
        ];
    }

    public function deleteVideo(string $publicId): void
    {
        $cloudName = (string) config('services.cloudinary.cloud_name');
        $apiKey = (string) config('services.cloudinary.api_key');
        $apiSecret = (string) config('services.cloudinary.api_secret');
        $timeout = max(10, (int) config('services.cloudinary.timeout', 90));

        if ($cloudName === '' || $apiKey === '' || $apiSecret === '') {
            throw new RuntimeException('Cloudinary is not configured.');
        }

        $payload = [
            'public_id' => $publicId,
            'timestamp' => time(),
            'api_key' => $apiKey,
        ];
        $payload['signature'] = $this->signature($payload, $apiSecret);

        $response = Http::asForm()
            ->timeout($timeout)
            ->post("https://api.cloudinary.com/v1_1/{$cloudName}/video/destroy", $payload);

        if (! $response->successful()) {
            throw new RuntimeException(
                'Cloudinary delete failed: '.$response->status().' '.$response->body()
            );
        }
    }

    private function signature(array $payload, string $apiSecret): string
    {
        $signable = Arr::except($payload, ['file', 'api_key', 'signature']);
        ksort($signable);

        $base = collect($signable)
            ->map(fn ($value, string $key): string => $key.'='.$value)
            ->implode('&');

        return sha1($base.$apiSecret);
    }

    private function thumbnailUrl(array $data, string $cloudName): ?string
    {
        if (empty($data['public_id'])) {
            return null;
        }

        $version = isset($data['version']) ? 'v'.$data['version'].'/' : '';

        return sprintf(
            'https://res.cloudinary.com/%s/video/upload/so_0/%s%s.jpg',
            $cloudName,
            $version,
            $data['public_id']
        );
    }
}
