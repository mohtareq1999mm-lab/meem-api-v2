<?php

namespace Modules\Cms\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Cms\Models\ContentPage;
use Modules\Cms\Models\Hero;
use Modules\Cms\Models\Section;
use Modules\Cms\Models\SectionType;
use Modules\Cms\Models\SectionTypeSetting;
use Modules\Cms\Models\StaticPage;
use Modules\Cms\Models\StaticSection;
use Modules\Cms\Observers\ContentPageObserver;
use Modules\Cms\Observers\HeroObserver;
use Modules\Cms\Observers\SectionObserver;
use Modules\Cms\Observers\SectionTypeObserver;
use Modules\Cms\Observers\SectionTypeSettingObserver;
use Modules\Cms\Observers\StaticPageObserver;
use Modules\Cms\Observers\StaticSectionObserver;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the module.
     *
     * Laravel discovers listeners only in the application's own event service provider, not in this one.
     * List the module's listeners here, or add the module's Listeners directory to the application's
     * discovery paths with withEvents(discover: [...]) in bootstrap/app.php.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [];

    /**
     * Model observers (legacy app/Providers/EventServiceProvider.php line 305, M3 heroes).
     *
     * @var array<class-string, array<int, class-string>|class-string>
     */
    protected $observers = [
        ContentPage::class => [ContentPageObserver::class],
        Hero::class => [HeroObserver::class],
        Section::class => [SectionObserver::class],
        SectionType::class => [SectionTypeObserver::class],
        SectionTypeSetting::class => [SectionTypeSettingObserver::class],
        StaticPage::class => [StaticPageObserver::class],
        StaticSection::class => [StaticSectionObserver::class],
    ];

    /**
     * Keep Laravel's email verification listener from being registered once more for this module.
     *
     * The application's event service provider already registers it; without this override,
     * each module would send the verification email again.
     */
    protected function configureEmailVerification(): void {}
}
