<?php

namespace App\Services\Recommendations;

use App\Enums\RecommendationInteractionType;
use App\Models\Place;
use App\Models\RecommendationImpressionBatch;
use App\Models\RecommendationRequest;
use App\Models\RecommendationResult;
use App\Models\User;
use App\Models\UserInteraction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class RecommendationTrackingService
{
    public function __construct(
        private readonly RecommendationScoringEngine $engine,
        private readonly InteractionService $interactionService,
    ) {}

    public function generate(
        User $user,
        array $filters,
        ?string $algorithmVersion,
        ?string $requestUuid,
        int $limit,
        array $context = []
    ): array {
        $requestUuid ??= (string) Str::uuid();
        if (RecommendationRequest::query()->where('request_uuid', $requestUuid)->exists()) {
            throw ValidationException::withMessages([
                'request_uuid' => ['This request UUID has already been used.'],
            ]);
        }

        $algorithmVersion ??= (string) config('recommendations.default_algorithm');
        $algorithm = (array) config("recommendations.algorithms.{$algorithmVersion}", []);
        $startedAt = microtime(true);
        $trackedRequest = RecommendationRequest::create([
            'request_uuid' => $requestUuid,
            'user_id' => $user->id,
            'algorithm_version' => $algorithmVersion,
            'algorithm_name' => $algorithm['name'] ?? null,
            'interaction_weights_version' => config('recommendations.interaction_weights_version'),
            'weights_snapshot' => $this->weightsSnapshot($algorithmVersion),
            'context' => [
                'filters' => collect($filters)->except(['algorithm', 'limit', 'request_uuid'])->all(),
                ...$context,
                'downstream_request_uuid' => $requestUuid,
            ],
            'status' => 'processing',
            'requested_at' => now(),
        ]);

        try {
            $engineResult = $this->engine->recommend($user, $filters, $algorithmVersion);
            $candidateCount = $engineResult['items']->count();
            $limitedItems = $engineResult['items']->take($limit)->values();
            $persistedItems = collect();
            $durationMs = $this->elapsedMilliseconds($startedAt);
            $fallbackUsed = $engineResult['user_state'] !== 'behavioral_user';

            DB::transaction(function () use (
                $trackedRequest,
                $engineResult,
                $limitedItems,
                &$persistedItems,
                $candidateCount,
                $durationMs,
                $fallbackUsed
            ): void {
                $trackedRequest->update([
                    'user_state' => $engineResult['user_state'],
                    'profile_confidence' => $engineResult['profile_confidence'],
                    'interaction_weights_version' => $engineResult['interaction_weights_version'],
                    'status' => 'success',
                    'fallback_used' => $fallbackUsed,
                    'fallback_reason' => $fallbackUsed ? $engineResult['user_state'] : null,
                    'candidate_count' => $candidateCount,
                    'result_count' => $limitedItems->count(),
                    'duration_ms' => $durationMs,
                    'completed_at' => now(),
                ]);

                $persistedItems = $limitedItems->map(function (array $item) use ($trackedRequest): array {
                    $result = RecommendationResult::create([
                        'result_uuid' => (string) Str::uuid(),
                        'recommendation_request_id' => $trackedRequest->id,
                        'place_id' => $item['place']->id,
                        'raw_rank' => $item['raw_rank'],
                        'final_rank' => $item['final_rank'],
                        'raw_score' => $item['raw_score'],
                        'final_score' => $item['final_score'],
                        'score_breakdown' => $item['score_breakdown'],
                        'reason_codes' => $item['reason_codes'],
                    ]);

                    $item['result_uuid'] = $result->result_uuid;

                    return $item;
                });
            });

            $engineResult['request_uuid'] = $requestUuid;
            $engineResult['duration_ms'] = $durationMs;
            $engineResult['fallback_used'] = $fallbackUsed;
            $engineResult['candidate_count'] = $candidateCount;
            $engineResult['result_count'] = $persistedItems->count();
            $engineResult['items'] = $persistedItems;

            Log::info('recommendation.completed', [
                'request_uuid' => $requestUuid,
                'user_id' => $user->id,
                'algorithm_version' => $algorithmVersion,
                'interaction_weights_version' => $engineResult['interaction_weights_version'],
                'user_state' => $engineResult['user_state'],
                'fallback_used' => $fallbackUsed,
                'fallback_reason' => $fallbackUsed ? $engineResult['user_state'] : null,
                'duration_ms' => $durationMs,
                'candidate_count' => $candidateCount,
                'result_count' => $limitedItems->count(),
            ]);

            return $engineResult;
        } catch (Throwable $exception) {
            $durationMs = $this->elapsedMilliseconds($startedAt);
            $trackedRequest->update([
                'status' => 'failed',
                'duration_ms' => $durationMs,
                'error_code' => class_basename($exception),
                'error_message' => Str::limit($exception->getMessage(), 2000),
                'completed_at' => now(),
            ]);

            Log::error('recommendation.failed', [
                'request_uuid' => $requestUuid,
                'user_id' => $user->id,
                'algorithm_version' => $algorithmVersion,
                'duration_ms' => $durationMs,
                'error_code' => class_basename($exception),
                'error_message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    public function attributionContext(
        User $user,
        ?Place $place,
        ?string $requestUuid,
        ?string $resultUuid
    ): array {
        if ($requestUuid === null && $resultUuid === null) {
            return [];
        }

        if ($requestUuid === null || $resultUuid === null) {
            throw ValidationException::withMessages([
                'attribution' => ['Both request_uuid and result_uuid are required for recommendation attribution.'],
            ]);
        }

        $request = RecommendationRequest::query()
            ->where('request_uuid', $requestUuid)
            ->where('user_id', $user->id)
            ->first();
        if ($request === null) {
            throw ValidationException::withMessages(['request_uuid' => ['Recommendation request not found.']]);
        }

        $result = RecommendationResult::query()
            ->where('result_uuid', $resultUuid)
            ->where('recommendation_request_id', $request->id)
            ->when($place !== null, fn ($query) => $query->where('place_id', $place->id))
            ->first();
        if ($result === null) {
            throw ValidationException::withMessages(['result_uuid' => ['Recommendation result does not match this request and place.']]);
        }

        return [
            'recommendation_request_id' => $request->id,
            'recommendation_result_id' => $result->id,
        ];
    }

    public function recordImpressions(User $user, array $data): array
    {
        $request = RecommendationRequest::query()
            ->where('request_uuid', $data['request_uuid'])
            ->where('user_id', $user->id)
            ->first();
        if ($request === null) {
            throw ValidationException::withMessages(['request_uuid' => ['Recommendation request not found.']]);
        }

        $existingBatch = RecommendationImpressionBatch::query()->where('event_uuid', $data['event_uuid'])->first();
        if ($existingBatch !== null) {
            if ((int) $existingBatch->user_id !== (int) $user->id
                || (int) $existingBatch->recommendation_request_id !== (int) $request->id) {
                throw ValidationException::withMessages(['event_uuid' => ['This event UUID belongs to another impression batch.']]);
            }

            return ['batch' => $existingBatch, 'idempotent_replay' => true];
        }

        $eventUuids = collect($data['impressions'])->pluck('event_uuid')->all();
        if (UserInteraction::query()->whereIn('event_uuid', $eventUuids)->exists()) {
            throw ValidationException::withMessages(['impressions' => ['One or more impression event UUIDs have already been used.']]);
        }

        $results = RecommendationResult::query()
            ->where('recommendation_request_id', $request->id)
            ->whereIn('result_uuid', collect($data['impressions'])->pluck('result_uuid'))
            ->with('place')
            ->get()
            ->keyBy('result_uuid');
        if ($results->count() !== count($data['impressions'])) {
            throw ValidationException::withMessages(['impressions' => ['Every impression must belong to the supplied recommendation request.']]);
        }

        $batch = DB::transaction(function () use ($user, $request, $results, $data): RecommendationImpressionBatch {
            $batch = RecommendationImpressionBatch::create([
                'event_uuid' => $data['event_uuid'],
                'recommendation_request_id' => $request->id,
                'user_id' => $user->id,
                'source' => $data['source'] ?? 'recommendations.list',
                'visible_at' => $data['visible_at'] ?? now(),
                'metadata' => $data['metadata'] ?? null,
            ]);

            foreach ($data['impressions'] as $impression) {
                $result = $results->get($impression['result_uuid']);
                if ($result?->place === null) {
                    throw ValidationException::withMessages(['impressions' => ['A recommended place is no longer available.']]);
                }

                $this->interactionService->record(
                    $user,
                    $result->place,
                    RecommendationInteractionType::RecommendationView->value,
                    $data['source'] ?? 'recommendations.list',
                    [
                        'request_uuid' => $request->request_uuid,
                        'result_uuid' => $result->result_uuid,
                        'position' => $impression['position'] ?? $result->final_rank,
                        'raw_rank' => $result->raw_rank,
                        'final_rank' => $result->final_rank,
                    ],
                    [
                        'event_uuid' => $impression['event_uuid'],
                        'duration_ms' => $impression['duration_ms'] ?? null,
                        'occurred_at' => $data['visible_at'] ?? now(),
                        'recommendation_request_id' => $request->id,
                        'recommendation_result_id' => $result->id,
                        'impression_batch_id' => $batch->id,
                    ]
                );
            }

            $batch->update(['impressions_count' => count($data['impressions'])]);

            return $batch->fresh();
        });

        Log::info('recommendation.impressions_recorded', [
            'request_uuid' => $request->request_uuid,
            'batch_event_uuid' => $batch->event_uuid,
            'user_id' => $user->id,
            'impressions_count' => $batch->impressions_count,
        ]);

        return ['batch' => $batch, 'idempotent_replay' => false];
    }

    public function metrics(User $user): array
    {
        $base = UserInteraction::query()
            ->where('user_id', $user->id)
            ->whereNotNull('recommendation_result_id');
        $impressions = (clone $base)
            ->where('interaction_type', RecommendationInteractionType::RecommendationView->value)
            ->distinct()->count('recommendation_result_id');
        $clicks = (clone $base)
            ->whereIn('interaction_type', [
                RecommendationInteractionType::RecommendationClick->value,
                RecommendationInteractionType::PlaceClick->value,
            ])->distinct()->count('recommendation_result_id');
        $conversions = (clone $base)
            ->whereIn('interaction_type', [
                RecommendationInteractionType::FavoriteAdd->value,
                RecommendationInteractionType::ItineraryAdd->value,
            ])->distinct()->count('recommendation_result_id');

        return [
            'requests' => RecommendationRequest::query()->where('user_id', $user->id)->count(),
            'impressions' => $impressions,
            'clicks' => $clicks,
            'conversions' => $conversions,
            'ctr' => $impressions > 0 ? round($clicks / $impressions, 4) : 0.0,
            'conversion_rate' => $impressions > 0 ? round($conversions / $impressions, 4) : 0.0,
        ];
    }

    private function weightsSnapshot(string $algorithmVersion): array
    {
        return [
            'algorithm' => config("recommendations.algorithms.{$algorithmVersion}"),
            'interaction_weights_version' => config('recommendations.interaction_weights_version'),
            'interaction_weights' => config('recommendations.interaction_weights'),
            'cold_start_weights' => config('recommendations.cold_start_weights'),
            'time_decay' => config('recommendations.time_decay'),
            'reranking' => config('recommendations.reranking'),
            'inspiration' => config('recommendations.inspiration'),
        ];
    }

    private function elapsedMilliseconds(float $startedAt): int
    {
        return max(0, (int) round((microtime(true) - $startedAt) * 1000));
    }
}
