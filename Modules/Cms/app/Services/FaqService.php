<?php

namespace Modules\Cms\Services;

use Illuminate\Database\Eloquent\Collection;
use Modules\Cms\Models\Faqs;

// Parity port of App\Services\General\faqService (legacy app/Services/General/faqService.php lines 7-13).
// The legacy class name is lower-case `faqService`; v2 uses PSR-style FaqService (behavior identical).
class FaqService
{
    public function getFaqs(): Collection
    {
        return Faqs::active()->get();
    }
}
