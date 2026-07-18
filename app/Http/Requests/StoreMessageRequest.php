<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'string'],
            'place_id' => ['nullable', 'integer', 'exists:places,id'],
            'itinerary_id' => ['nullable', 'integer', 'exists:itineraries,id'],
            'metadata' => ['nullable', 'array'],
            'metadata.behavior_action' => ['nullable', 'in:place_view,itinerary_add'],
        ];
    }
}
