<?php

namespace App\Http\Requests;

use App\Enums\RecommendationInteractionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRecommendationInteractionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'place_id' => ['nullable', 'integer', 'exists:places,id'],
            'interaction_type' => ['required', 'string', Rule::in(RecommendationInteractionType::values())],
            'source' => ['nullable', 'string', 'max:100'],
            'metadata' => ['nullable', 'array'],
            'event_uuid' => ['required', 'uuid'],
            'request_uuid' => ['nullable', 'uuid', 'required_with:result_uuid'],
            'result_uuid' => ['nullable', 'uuid', 'required_with:request_uuid'],
            'duration_ms' => ['nullable', 'integer', 'min:0'],
            'occurred_at' => ['nullable', 'date'],
            'session_id' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $type = (string) $this->input('interaction_type');
            if ($type !== '' && in_array($type, RecommendationInteractionType::placeRequiredValues(), true) && ! $this->filled('place_id')) {
                $validator->errors()->add('place_id', 'The place id field is required for this interaction type.');
            }

            if (in_array($type, [
                RecommendationInteractionType::RecommendationView->value,
                RecommendationInteractionType::RecommendationClick->value,
                RecommendationInteractionType::RecommendationSkip->value,
            ], true) && (! $this->filled('request_uuid') || ! $this->filled('result_uuid'))) {
                $validator->errors()->add('request_uuid', 'Recommendation events require request_uuid and result_uuid attribution.');
            }
        });
    }
}
