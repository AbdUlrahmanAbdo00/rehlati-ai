<?php

namespace Database\Seeders;

use App\Models\OpeningHour;
use App\Models\Place;
use App\Models\PlaceDemographic;
use App\Models\PlaceImage;
use App\Models\PlaceRawReview;
use App\Models\PlaceTag;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PlacesSeeder extends Seeder
{
    private const DAY_MAP = [
        'saturday' => 'saturday',
        'sunday' => 'sunday',
        'monday' => 'monday',
        'tuesday' => 'tuesday',
        'wednesday' => 'wednesday',
        'thursday' => 'thursday',
        'friday' => 'friday',
        // Arabic keys (fallback)
        'السبت' => 'saturday',
        'الأحد' => 'sunday',
        'الإثنين' => 'monday',
        'الاثنين' => 'monday',
        'الثلاثاء' => 'tuesday',
        'الأربعاء' => 'wednesday',
        'الخميس' => 'thursday',
        'الجمعة' => 'friday',
    ];

    // Tag-type classifier based on Arabic keywords
    private const TAG_RULES = [
        'heritage' => ['تاريخ', 'أثر', 'أثري', 'قديم', 'تراث', 'مسماري', 'مملكة', 'إيبلا', 'ابلا', 'عثماني', 'روماني', 'بيزنطي', 'إسلامي', 'كنيسة', 'قلعة', 'مسجد', 'معبد', 'متحف'],
        'nature' => ['طبيع', 'جبل', 'نهر', 'بحيرة', 'غابة', 'حديقة', 'ساحل', 'شلال', 'وادي', 'بحر', 'خضر', 'أشجار'],
        'food' => ['طعام', 'أكل', 'مطبخ', 'مطعم', 'قهوة', 'حلوى', 'شراب', 'مأكل', 'مشرب', 'فول', 'كباب'],
        'activity' => ['تسلق', 'رياضة', 'مشي', 'سباحة', 'تعليم', 'دراسة', 'ثقافي', 'تعليمي', 'زيارة', 'رحلة'],
        'vibe' => ['هادئ', 'رومانسي', 'فخم', 'بوهيمي', 'شعبي', 'حديث', 'عصري', 'تقليدي', 'مميز'],
        'emotion' => ['مريح', 'مثير', 'ممتع', 'مدهش', 'ساحر', 'جميل', 'رائع'],
        'audience' => ['عائلة', 'عائلي', 'أزواج', 'أصدقاء', 'منفرد', 'أطفال', 'كبار'],
        'timing' => ['صباح', 'مساء', 'ليل', 'نهار', 'موسم', 'صيف', 'شتاء', 'ربيع', 'خريف'],
    ];

    public function run(): void
    {
        $admin = User::where('role', 'Admin')->first();
        $adminId = $admin?->id ?? 1;

        $dataDir = database_path('seeders/data');

        if (! is_dir($dataDir)) {
            $this->command->warn("No data directory found at {$dataDir}. Skipping places seeder.");

            return;
        }

        $files = glob("{$dataDir}/*.json");

        if (empty($files)) {
            $this->command->warn('No JSON files found in data directory.');

            return;
        }

        foreach ($files as $file) {
            $this->command->info('Seeding: '.basename($file));
            $places = json_decode(file_get_contents($file), true);

            if (! is_array($places)) {
                $this->command->warn('Invalid JSON in '.basename($file));

                continue;
            }

            // Support both a single place object or an array of places
            if (array_key_exists('name_ar', $places)) {
                $places = [$places];
            }

            foreach ($places as $data) {
                $this->seedPlace($data, $adminId);
            }
        }
    }

    private function seedPlace(array $data, int $adminId): void
    {
        DB::transaction(function () use ($data, $adminId): void {
            $googlePlaceId = $data['_google_place_id'] ?? null;

            // ── 1. places ──────────────────────────────────────────────────
            $place = Place::firstOrCreate(
                $googlePlaceId ? ['google_place_id' => $googlePlaceId] : ['name_ar' => $data['name_ar'], 'city' => $data['city']],
                $this->buildPlaceAttributes($data, $adminId)
            );

            // If already exists, update with latest data
            if (! $place->wasRecentlyCreated) {
                $place->update($this->buildPlaceAttributes($data, $adminId));
                $place->recalculateCombinedRating();
            }

            // ── 2. place_tags ──────────────────────────────────────────────
            if (! empty($data['tags']) && is_array($data['tags'])) {
                foreach ($data['tags'] as $tag) {
                    $tag = trim((string) $tag);
                    if ($tag === '') {
                        continue;
                    }

                    PlaceTag::firstOrCreate(
                        ['place_id' => $place->id, 'tag' => $tag],
                        ['tag_type' => $this->guessTagType($tag)]
                    );
                }
            }

            // ── 3. place_demographics ──────────────────────────────────────
            if (! empty($data['demographics'])) {
                $d = $data['demographics'];
                PlaceDemographic::updateOrCreate(
                    ['place_id' => $place->id],
                    [
                        'family_friendly' => (bool) ($d['family_friendly'] ?? false),
                        'couples_romantic' => (bool) ($d['couples_romantic'] ?? false),
                        'friends_social' => (bool) ($d['friends_social'] ?? false),
                        'adventure_solo' => (bool) ($d['adventure_solo'] ?? false),
                        'wheelchair_accessible' => (bool) ($d['wheelchair_accessible'] ?? false),
                        'child_friendly' => (bool) ($d['child_friendly'] ?? false),
                        'elderly_friendly' => (bool) ($d['elderly_friendly'] ?? false),
                    ]
                );
            }

            // ── 4. opening_hours ───────────────────────────────────────────
            if (! empty($data['opening_hours']) && is_array($data['opening_hours'])) {
                foreach ($data['opening_hours'] as $dayKey => $rawText) {
                    $day = self::DAY_MAP[mb_strtolower(trim((string) $dayKey))] ?? null;
                    if ($day === null) {
                        continue;
                    }

                    $parsed = $this->parseArabicTime((string) $rawText);

                    OpeningHour::updateOrCreate(
                        ['place_id' => $place->id, 'day_of_week' => $day],
                        [
                            'opens_at' => $parsed['opens_at'],
                            'closes_at' => $parsed['closes_at'],
                            'is_closed' => $parsed['is_closed'],
                            'raw_text' => (string) $rawText,
                        ]
                    );
                }
            }

            // ── 5. place_images ────────────────────────────────────────────
            $photos = $data['photos'] ?? [];

            // Wikimedia first (higher quality, free license)
            if (! empty($photos['wikimedia_url'])) {
                PlaceImage::firstOrCreate(
                    ['place_id' => $place->id, 'wikimedia_url' => $photos['wikimedia_url']],
                    [
                        'image_url' => $photos['wikimedia_url'],
                        'is_main_image' => true,
                        'photo_order' => 0,
                        'photo_source' => 'wikimedia',
                        'wikimedia_url' => $photos['wikimedia_url'],
                        'wikimedia_attribution' => $photos['wikimedia_attribution'] ?? null,
                    ]
                );
            }

            // Google photos
            if (! empty($photos['google_photos']) && is_array($photos['google_photos'])) {
                $hasMain = ! empty($photos['wikimedia_url']);

                foreach (array_values($photos['google_photos']) as $idx => $photo) {
                    $photoName = $photo['photo_name'] ?? null;
                    if (! $photoName) {
                        continue;
                    }
                    $imageUrl = $photo['image_url'] ?? $photo['url'] ?? $photo['path'] ?? $photoName;

                    PlaceImage::firstOrCreate(
                        ['place_id' => $place->id, 'photo_name' => $photoName],
                        [
                            'image_url' => $imageUrl,
                            'is_main_image' => (! $hasMain && $idx === 0),
                            'photo_order' => $hasMain ? $idx + 1 : $idx,
                            'photo_source' => 'google',
                            'photo_name' => $photoName,
                            'width' => $photo['width'] ?? null,
                            'height' => $photo['height'] ?? null,
                        ]
                    );

                    if (! $hasMain && $idx === 0) {
                        $hasMain = true;
                    }
                }
            }

            // ── 6. place_raw_reviews ───────────────────────────────────────
            $reviews = $data['_reviews_for_claude'] ?? [];
            if (is_array($reviews)) {
                foreach ($reviews as $reviewText) {
                    $reviewText = trim((string) $reviewText);
                    if ($reviewText === '') {
                        continue;
                    }

                    // Avoid exact duplicates
                    PlaceRawReview::firstOrCreate(
                        ['place_id' => $place->id, 'review_text' => $reviewText]
                    );
                }
            }
        });
    }

    private function buildPlaceAttributes(array $data, int $adminId): array
    {
        return [
            'name_ar' => $data['name_ar'] ?? '',
            'name_en' => $data['name_en'] ?? '',
            'short_description_ar' => $data['short_description_ar'] ?? null,
            'description_ar' => $data['description_ar'] ?? null,
            'description_en' => $data['description_en'] ?? null,
            'governorate' => $data['governorate'] ?? '',
            'city' => $data['city'] ?? '',
            'area_type' => $data['area_type'] ?? null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'distance_to_center_km' => $data['distance_to_center_km'] ?? null,
            'category' => $data['category'] ?? 'Cultural_Hub',
            'sub_category' => $data['sub_category'] ?? null,
            'sub_category_ar' => $data['sub_category_ar'] ?? null,
            'cultural_vibe' => $data['cultural_vibe'] ?? null,
            'budget_tier' => $data['budget_tier'] ?? null,
            'average_budget_syp_min' => $data['average_budget_syp_min'] ?? null,
            'average_budget_syp_max' => $data['average_budget_syp_max'] ?? null,
            'duration_min_minutes' => $data['duration_min_minutes'] ?? null,
            'duration_max_minutes' => $data['duration_max_minutes'] ?? null,
            'best_seasons' => $this->normalizeJsonArray($data['best_seasons'] ?? null),
            'best_time_of_day' => $data['best_time_of_day'] ?? null,
            'physical_difficulty' => $data['physical_difficulty'] ?? 'easy',
            'ai_recommendation_triggers' => $data['ai_recommendation_triggers'] ?? null,
            'global_counterpart' => $data['global_counterpart'] ?? null,
            'has_live_events' => (bool) ($data['has_live_events'] ?? false),
            'outdoor_seating' => (bool) ($data['outdoor_seating'] ?? false),
            'has_restroom' => (bool) ($data['has_restroom'] ?? false),
            'popularity_score' => $data['popularity_score'] ?? 50,
            'safety_status' => $data['safety_status'] ?? 'open',
            'status' => 'Approved',
            'added_by' => $adminId,
            'scores' => $this->normalizeJsonArray($data['scores'] ?? null),
            'group_suitability' => $this->normalizeJsonArray($data['group_suitability'] ?? null),
            'ai_recommendation_reason' => $data['ai_recommendation_reason'] ?? null,
            'google_place_id' => $data['_google_place_id'] ?? null,
            'google_rating' => $data['_google_rating'] ?? null,
            'google_reviews_count' => $data['_google_reviews_count'] ?? null,
            'combined_rating' => $data['_google_rating'] ?? null,
            'combined_reviews_count' => isset($data['_google_rating'])
                ? max(0, (int) ($data['_google_reviews_count'] ?? 0))
                : 0,
            'phone' => $data['_google_phone'] ?? null,
            'website' => $data['_google_website'] ?? null,
            'google_types' => $this->normalizeJsonArray($data['_google_types'] ?? null),
        ];
    }

    private function normalizeJsonArray(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function parseArabicTime(string $raw): array
    {
        $raw = trim($raw);

        $closedWords = ['مغلق', 'مغلق طوال اليوم', 'مغلقة', 'إغلاق'];
        foreach ($closedWords as $word) {
            if (mb_stripos($raw, $word) !== false) {
                return ['opens_at' => null, 'closes_at' => null, 'is_closed' => true];
            }
        }

        if (mb_stripos($raw, '24 ساعة') !== false || mb_stripos($raw, 'على مدار') !== false) {
            return ['opens_at' => '00:00:00', 'closes_at' => '23:59:00', 'is_closed' => false];
        }

        // Match "H:MM ص – H:MM م"  or  "H:MM AM – H:MM PM"
        $pattern = '/(\d{1,2}:\d{2})\s*(ص|م|AM|PM|am|pm)\s*[–\-–]\s*(\d{1,2}:\d{2})\s*(ص|م|AM|PM|am|pm)/u';
        if (preg_match($pattern, $raw, $m)) {
            return [
                'opens_at' => $this->to24h($m[1], $m[2]),
                'closes_at' => $this->to24h($m[3], $m[4]),
                'is_closed' => false,
            ];
        }

        return ['opens_at' => null, 'closes_at' => null, 'is_closed' => false];
    }

    private function to24h(string $time, string $period): string
    {
        [$h, $min] = explode(':', $time);
        $h = (int) $h;

        $isPm = in_array(mb_strtolower($period), ['م', 'pm'], true);
        $isAm = in_array(mb_strtolower($period), ['ص', 'am'], true);

        if ($isPm && $h !== 12) {
            $h += 12;
        } elseif ($isAm && $h === 12) {
            $h = 0;
        }

        return sprintf('%02d:%02d:00', $h, (int) $min);
    }

    private function guessTagType(string $tag): string
    {
        $tagLower = mb_strtolower($tag);

        foreach (self::TAG_RULES as $type => $keywords) {
            foreach ($keywords as $kw) {
                if (mb_strpos($tagLower, $kw) !== false) {
                    return $type;
                }
            }
        }

        return 'activity';
    }
}
