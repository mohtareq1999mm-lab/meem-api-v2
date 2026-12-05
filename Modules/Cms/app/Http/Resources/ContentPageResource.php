<?php

namespace Modules\Cms\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

// Parity port of App\Http\Resources\Pages\ContentPageResource
// (legacy app/Http/Resources/Pages/ContentPageResource.php).
class ContentPageResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'is_active' => (bool) $this->is_active,
            'sections' => SectionResource::collection($this->whenLoaded('sections')),
        ];
    }
}
