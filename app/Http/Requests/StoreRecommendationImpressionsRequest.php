<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRecommendationImpressionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'request_uuid' => ['required', 'uuid'],
            'event_uuid' => ['required', 'uuid'],
            'source' => ['nullable', 'string', 'max:100'],
            'visible_at' => ['nullable', 'date'],
            'metadata' => ['nullable', 'array'],
            'impressions' => ['required', 'array', 'min:1', 'max:50'],
            'impressions.*.result_uuid' => ['required', 'uuid', 'distinct'],
            'impressions.*.event_uuid' => ['required', 'uuid', 'distinct'],
            'impressions.*.position' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'impressions.*.duration_ms' => ['nullable', 'integer', 'min:0', 'max:3600000'],
        ];
    }
}
