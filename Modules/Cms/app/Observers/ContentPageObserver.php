<?php

namespace Modules\Cms\Observers;

use App\Enums\FrontendResource;
use App\Traits\HasCache;
use Modules\Cms\Models\ContentPage;

// Parity port of App\Observers\ContentPageObserver (legacy app/Observers/ContentPageObserver.php).
class ContentPageObserver
{
    use HasCache;

    public function created(ContentPage $contentPage): void
    {
        $this->flushContentPagesCache();
    }

    public function updated(ContentPage $contentPage): void
    {
        $this->flushContentPagesCache();
    }

    public function deleted(ContentPage $contentPage): void
    {
        $this->flushContentPagesCache();
    }

    public function restored(ContentPage $contentPage): void
    {
        $this->flushContentPagesCache();
    }

    public function forceDeleted(ContentPage $contentPage): void
    {
        $this->flushContentPagesCache();
    }

    private function flushContentPagesCache(): void
    {
        $this->flushTag(FrontendResource::CONTENT_PAGES->value);
    }
}
