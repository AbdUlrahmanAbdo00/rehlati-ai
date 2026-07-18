<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpsertPlaceRatingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'review_text' => ['nullable', 'string', 'max:5000'],
            'visited_at' => ['nullable', 'date', 'before_or_equal:today'],
            'event_uuid' => ['nullable', 'uuid'],
        ];
    }
}
