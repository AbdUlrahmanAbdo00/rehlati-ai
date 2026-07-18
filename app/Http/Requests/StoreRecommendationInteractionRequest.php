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
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $type = (string) $this->input('interaction_type');
            if ($type !== '' && in_array($type, RecommendationInteractionType::placeRequiredValues(), true) && ! $this->filled('place_id')) {
                $validator->errors()->add('place_id', 'The place id field is required for this interaction type.');
            }
        });
    }
}
