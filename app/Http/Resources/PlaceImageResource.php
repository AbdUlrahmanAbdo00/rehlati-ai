<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlaceImageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                    => $this->id,
            'image_url'             => $this->image_url,
            'photo_name'            => $this->photo_name,
            'is_main_image'         => $this->is_main_image,
            'photo_order'           => $this->photo_order,
            'photo_source'          => $this->photo_source,
            'width'                 => $this->width,
            'height'                => $this->height,
            'wikimedia_attribution' => $this->wikimedia_attribution,
        ];
    }
}
