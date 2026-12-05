<?php

namespace Modules\Product\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Parity port of Marvel\Http\Resources\ReviewResource (admin/legacy packages file, all lines).
class ReviewResource extends JsonResource
{
    /**
     * @return array<int|string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rating' => $this->rating,
            'comment' => $this->comment,
            'images' => $this->getmedia('reviews') ? $this->getmedia('reviews')->map(function ($media) {
                return $media->getUrl();
            }) : [],

            $this->mergeWhen(auth()->user()?->hasPermissionTo('approve-reviews'), [
                'is_approved' => (bool) $this->approved,
            ]),
        ];
    }
}
