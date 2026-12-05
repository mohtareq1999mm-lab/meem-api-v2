<?php

namespace Modules\Cms\Http\Resources;

use App\Http\Resources\Resource;
use Illuminate\Http\Request;

// Parity port of Marvel\Http\Resources\FaqResource
// (legacy packages/marvel/src/Http/Resources/FaqResource.php lines 7-31).
class FaqResource extends Resource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'faq_title' => request()->routeIs('faqs.index') ? $this->getTranslation('faq_title', app()->getLocale()) : [
                'ar' => $this->getTranslation('faq_title', 'ar'),
                'en' => $this->getTranslation('faq_title', 'en'),
            ],
            'faq_description' => request()->routeIs('faqs.index') ? $this->getTranslation('faq_description', app()->getLocale()) : [
                'ar' => $this->getTranslation('faq_description', 'ar'),
                'en' => $this->getTranslation('faq_description', 'en'),
            ],
            'status' => (int) $this->status,
            'order' => (int) $this->order,
        ];
    }
}
