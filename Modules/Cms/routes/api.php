<?php

use App\Enums\CouponType;
use App\Enums\DiscountType;
use App\Enums\FlashSaleType;
use App\Enums\ProductType;
use App\Enums\PromotionMountType;
use App\Enums\PromotionType;
use Illuminate\Support\Facades\Route;
use Modules\Cms\Http\Controllers\BannerController;
use Modules\Cms\Http\Controllers\ContactController;
use Modules\Cms\Http\Controllers\ContentPageController;
use Modules\Cms\Http\Controllers\FaqsController;
use Modules\Cms\Http\Controllers\General\BannerController as GeneralBannerController;
use Modules\Cms\Http\Controllers\General\ContentPageController as GeneralContentPageController;
use Modules\Cms\Http\Controllers\General\FaqController as GeneralFaqController;
use Modules\Cms\Http\Controllers\General\HeroController as GeneralHeroController;
use Modules\Cms\Http\Controllers\General\HomeController as GeneralHomeController;
use Modules\Cms\Http\Controllers\General\SiteReviewController as GeneralSiteReviewController;
use Modules\Cms\Http\Controllers\General\SliderController as GeneralSliderController;
use Modules\Cms\Http\Controllers\General\StaticPageController as GeneralStaticPageController;
use Modules\Cms\Http\Controllers\HeroController;
use Modules\Cms\Http\Controllers\SectionController;
use Modules\Cms\Http\Controllers\SectionTypeController;
use Modules\Cms\Http\Controllers\SiteReviewController;
use Modules\Cms\Http\Controllers\SliderController;
use Modules\Cms\Http\Controllers\StaticPageController;

/*
 * M1 banners: parity port of legacy Rest/Routes.php lines 219-221 (admin) and
 * routes/api.php lines 76-77 (storefront). The admin group is the legacy one
 * (auth:sanctum + throttle:admin + lang). The two custom routes precede the
 * apiResource, exactly as in the legacy file.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:admin', 'lang'])->group(function () {
    // ==================================== banner ========================/
    Route::put('banner/change-status', [BannerController::class, 'changeStatus'])->middleware('permission:update-banners');
    Route::post('banner/reorder', [BannerController::class, 'reorder'])->middleware('permission:update-banners');
    Route::apiResource('banners', BannerController::class)->middleware('permission:view-banners|create-banners|update-banners|delete-banners');

    // ==================================== slider (M2) ========================/
    // Legacy Rest/Routes.php lines 173-176. Note PATCH change-status and PUT reorder.
    Route::patch('sliders/change-status', [SliderController::class, 'changeStatus'])->middleware('permission:update-slider');
    Route::put('sliders/reorder', [SliderController::class, 'reorder'])->middleware('permission:update-slider');
    Route::apiResource('sliders', SliderController::class)->middleware('permission:view-slider|create-slider|update-slider|delete-slider');

    // ==================================== hero (M3) ========================/
    // Legacy Rest/Routes.php lines 178-181. Note the singular `hero` prefix and PATCH verbs.
    Route::patch('hero/change-status', [HeroController::class, 'changeStatus'])->middleware('permission:update-hero');
    Route::patch('hero/{id}/toggle-active', [HeroController::class, 'toggleActive'])->whereNumber('id')->middleware('permission:update-hero');
    Route::apiResource('hero', HeroController::class)->middleware('permission:view-hero|create-hero|update-hero|delete-hero');

    // ==================================== faqs (M4) ========================/
    // Legacy Rest/Routes.php lines 303-305.
    Route::put('faqs/reorder', [FaqsController::class, 'reorder'])->middleware('permission:update-faq');
    Route::apiResource('faqs', FaqsController::class)->middleware('permission:view-faqs|create-faq|update-faq|delete-faq');

    // ==================================== sections + section-types (M6) ========================/
    // Legacy Rest/Routes.php lines 368-374. Custom routes precede the apiResource.
    // M5 content-pages: legacy Rest/Routes.php lines 365-367.
    Route::post('content-pages/{content_page}/attach-sections', [ContentPageController::class, 'attachSections']);
    Route::patch('content-pages/{content_page}/toggle-active', [ContentPageController::class, 'toggleActive']);
    Route::apiResource('content-pages', ContentPageController::class);
    Route::put('sections/reorder', [SectionController::class, 'reorder']);
    Route::get('sections/types', [SectionController::class, 'getTypeSection']);
    Route::patch('sections/{section}/toggle-active', [SectionController::class, 'toggleStatus']);
    Route::apiResource('sections', SectionController::class);
    Route::apiResource('section-types', SectionTypeController::class)->except(['update', 'store', 'destroy']);
    Route::match(['post', 'put', 'patch'], 'section-types/{type}/settings', [SectionTypeController::class, 'updateSettings']);
    Route::get('section-types/{type}/settings', [SectionTypeController::class, 'settings']);

    // ==================================== site reviews (M8) ========================/
    // Legacy Rest/Routes.php lines 245-248.
    Route::get('site-reviews', [SiteReviewController::class, 'index'])->middleware('permission:view-site-reviews');
    Route::get('site-reviews/{id}', [SiteReviewController::class, 'show'])->whereNumber('id')->middleware('permission:view-site-reviews');
    Route::patch('site-reviews/{id}/approve', [SiteReviewController::class, 'approve'])->whereNumber('id')->middleware('permission:approve-site-reviews');
    Route::patch('site-reviews/{id}/reject', [SiteReviewController::class, 'reject'])->whereNumber('id')->middleware('permission:reject-site-reviews');

    // ==================================== contacts (M9) ========================/
    // Legacy Rest/Routes.php lines 131-134. Custom routes precede the apiResource.
    Route::post('contacts/{id}/reply', [ContactController::class, 'sendReply']);
    Route::delete('contacts/delete-all', [ContactController::class, 'deleteAll']);
    Route::delete('contacts/delete-all-read', [ContactController::class, 'deleteAllReadContacts']);
    Route::apiResource('contacts', ContactController::class)->except(['update', 'store']);

    // ==================================== static pages (M7) ========================/
    // Legacy Rest/Routes.php lines 376-384. Pages bind by slug; reorder precedes {static_section}.
    Route::get('static-pages', [StaticPageController::class, 'index']);
    Route::get('static-pages/{static_page:slug}', [StaticPageController::class, 'show']);
    Route::put('static-pages/{static_page:slug}', [StaticPageController::class, 'update']);
    Route::post('static-pages/{static_page:slug}/sections', [StaticPageController::class, 'storeSection']);
    Route::patch('static-pages/{static_page:slug}/sections/reorder', [StaticPageController::class, 'reorderSections']);
    Route::put('static-pages/{static_page:slug}/sections/{static_section}', [StaticPageController::class, 'updateSection']);
    Route::delete('static-pages/{static_page:slug}/sections/{static_section}', [StaticPageController::class, 'destroySection']);
});

/*
 * Storefront banner reads: legacy routes/api.php lines 76-77, inside the
 * `v1/general` group (`api` + `throttle:public-api`, no auth).
 */
Route::prefix('v1/general')->middleware(['api', 'throttle:public-api'])->group(function () {
    Route::get('banners', [GeneralBannerController::class, 'index']);
    Route::get('banners/{slug}', [GeneralBannerController::class, 'getBannerBySlug']);
    // M2: legacy routes/api.php lines 79-80.
    Route::get('sliders', [GeneralSliderController::class, 'index']);
    Route::get('sliders/{slug}', [GeneralSliderController::class, 'getSliderBySlug']);
    // M3: legacy routes/api.php line 82.
    Route::get('hero', [GeneralHeroController::class, 'index']);
    // M5: legacy routes/api.php lines 92-95.
    Route::get('content-pages', [GeneralContentPageController::class, 'index']);
    Route::get('content-pages/{slug}', [GeneralContentPageController::class, 'show']);
    // M8: legacy routes/api.php line 129 (public list).
    Route::get('site-reviews', [GeneralSiteReviewController::class, 'index']);
    // M7: legacy routes/api.php lines 96-100.
    Route::get('static-pages', [GeneralStaticPageController::class, 'index']);
    Route::get('static-pages/{slug}', [GeneralStaticPageController::class, 'show']);
    // M10: legacy routes/api.php line 67.
    Route::get('nav-data', [GeneralHomeController::class, 'navData']);
    // M4: legacy routes/api.php line 113.
    Route::get('faqs', [GeneralFaqController::class, 'index']);
});

/*
 * M8 authenticated review submission: legacy routes/api.php line 331, inside the
 * `v1/general` authenticated group (`api` + `auth:sanctum` + `throttle:authenticated`).
 */
Route::prefix('v1/general')->middleware(['api', 'auth:sanctum', 'throttle:authenticated'])->group(function () {
    Route::post('site-reviews', [GeneralSiteReviewController::class, 'store']);
});

/*
 * M9 public contact inbox: legacy Rest/Routes.php lines 123-129 (`throttle:sensitive` + `lang`, no auth).
 * `POST contacts` is the alias kept by legacy. The `sensitive` limiter is undefined in legacy and here.
 */
Route::prefix('v1')->middleware(['throttle:sensitive', 'lang'])->group(function () {
    Route::post('contact-us', [ContactController::class, 'store']);
    Route::post('contacts', [ContactController::class, 'store'])->name('contacts.store');
});

/*
 * M10 enum-types: legacy Rest/Routes.php lines 626-638. Public closure route, no throttle, no lang.
 */
Route::prefix('v1')->group(function () {
    Route::get('enum-types', function () {
        return response()->json(
            [
                'discount-type' => DiscountType::getValues(),
                'coupon-type' => CouponType::getValues(),
                'product-type' => ProductType::getValues(),
                'promotion-type' => PromotionType::getValues(),
                'promotion-mount-type' => PromotionMountType::getValues(),
                'flash-sale-type' => FlashSaleType::getValues(),
            ],
            200
        );
    });
});
