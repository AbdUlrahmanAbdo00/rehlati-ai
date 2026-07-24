<?php

namespace App\Services\Embeddings;

use App\Models\Place;

class PlaceEmbeddingDocumentBuilder
{
    /** @return array{version: string, locale: string, content: array<string, mixed>} */
    public function document(Place $place): array
    {
        $place->loadMissing(['tags', 'demographics']);
        $tags = $place->tags->sortBy(fn ($tag): string => $tag->tag_type.'|'.$tag->tag)->values();
        $groupSuitability = collect($place->group_suitability ?? [])
            ->filter(fn ($score): bool => is_numeric($score) && (float) $score >= 0.6)
            ->keys()->sort()->values()->all();
        $traits = collect(Place::SCORE_KEYS)
            ->filter(fn (string $scoreKey): bool => (float) data_get($place->scores, $scoreKey, 0) >= 70)
            ->keys()->sort()->values()->all();
        $demographics = collect($place->demographics?->toArray() ?? [])
            ->only([
                'family_friendly', 'couples_romantic', 'friends_social', 'adventure_solo',
                'wheelchair_accessible', 'child_friendly', 'elderly_friendly',
            ])
            ->filter(fn ($enabled): bool => (bool) $enabled)
            ->keys()->sort()->values()->all();

        return [
            'version' => (string) config('ai.embeddings.document_version'),
            'locale' => (string) config('ai.embeddings.source_locale', 'ar-en'),
            'content' => [
                'name' => ['ar' => $place->name_ar, 'en' => $place->name_en],
                'description' => ['ar' => $place->description_ar, 'en' => $place->description_en],
                'category' => $place->category,
                'sub_category' => ['ar' => $place->sub_category_ar, 'en' => $place->sub_category],
                'location' => ['city' => $place->city, 'governorate' => $place->governorate],
                'area_type' => $place->area_type,
                'cultural_vibe' => $place->cultural_vibe,
                'traits' => $traits,
                'suitable_groups' => $groupSuitability,
                'demographics' => $demographics,
                'best_seasons' => collect($place->best_seasons ?? [])->sort()->values()->all(),
                'best_time_of_day' => $place->best_time_of_day,
                'activities' => $tags->where('tag_type', 'activity')->pluck('tag')->values()->all(),
                'reviewed_keywords' => $tags->pluck('tag')->unique()->sort()->values()->all(),
            ],
        ];
    }

    public function text(Place $place): string
    {
        return json_encode(
            $this->document($place),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    public function contentHash(Place $place): string
    {
        return hash('sha256', $this->text($place));
    }
}
