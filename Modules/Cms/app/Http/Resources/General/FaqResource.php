<?php

namespace Modules\Cms\Http\Resources\General;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Parity port of App\Http\Resources\Faqs\FaqResource (legacy app/Http/Resources/Faqs/FaqResource.php lines 9-26).
class FaqResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'faq_title' => $this->getTranslation('faq_title', app()->getLocale()),
            'faq_description' => $this->getTranslation('faq_description', app()->getLocale()),
            'status' => (int) $this->status,
            'order' => (int) $this->order,
        ];
    }
}
