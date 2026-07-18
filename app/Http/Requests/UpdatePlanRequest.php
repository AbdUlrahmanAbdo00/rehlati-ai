<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'governorate' => ['sometimes', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'trip_type' => ['nullable', 'string', 'max:50'],
            'budget_tier' => ['nullable', 'in:free,low,medium,high'],
            'language' => ['nullable', 'string', 'max:10'],
            'status' => ['nullable', 'in:draft,active,archived'],
            'source' => ['nullable', 'string', 'max:50'],
            'summary' => ['nullable', 'string'],
            'metadata' => ['nullable', 'array'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],

            // Full replace of items when provided
            'items' => ['sometimes', 'array'],
            'items.*.place_id' => ['required', 'integer', 'exists:places,id'],
            'items.*.day_number' => ['required', 'integer', 'min:1'],
            'items.*.visit_order' => ['required', 'integer', 'min:1'],
            'items.*.planned_date' => ['nullable', 'date'],
            'items.*.start_time' => ['nullable', 'date_format:H:i'],
            'items.*.end_time' => ['nullable', 'date_format:H:i'],
            'items.*.estimated_visit_minutes' => ['nullable', 'integer', 'min:1'],
            'items.*.estimated_arrival' => ['nullable', 'date_format:H:i'],
            'items.*.transit_minutes_from_prev' => ['nullable', 'integer', 'min:0'],
            'items.*.notes' => ['nullable', 'string'],
            'items.*.is_locked' => ['nullable', 'boolean'],
            'items.*.metadata' => ['nullable', 'array'],
            'items.*.recommendation_request_uuid' => ['nullable', 'uuid', 'required_with:items.*.recommendation_result_uuid'],
            'items.*.recommendation_result_uuid' => ['nullable', 'uuid', 'required_with:items.*.recommendation_request_uuid'],
        ];
    }
}
