<?php

namespace Modules\Product\Http\Resources\General;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Users\Http\Resources\UserResource;

// Parity port of App\Http\Resources\Product\ReviewResource (legacy app/Http/Resources/Product/ReviewResource.php, all lines).
class ReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rating' => $this->rating,
            'comment' => $this->comment,
            'user' => UserResource::make($this->whenLoaded('user')),
            'images' => $this->getmedia('reviews') ? $this->getmedia('reviews')->map(function ($media) {
                return $media->getUrl();
            }) : [],
            // Column is `approved` (Review::scopeApproved); `is_approved` does not exist.
            'is_approved' => (bool) $this->approved,
        ];
    }
}
