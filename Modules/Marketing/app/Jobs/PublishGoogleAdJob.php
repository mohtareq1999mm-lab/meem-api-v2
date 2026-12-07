<?php

namespace Modules\Marketing\Jobs;

use App\Enums\QueueName;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Marketing\Models\GoogleAdCampaign;
use Modules\Marketing\Services\GoogleAds\GoogleAdsCampaignService;
use Throwable;

/**
 * B5: parity port of legacy app/Jobs/PublishGoogleAdJob.php (65 lines).
 *
 * Dark by default: with no Google Ads configuration the campaign service
 * throws before any HTTP call and `failed()` records the reason, so the row
 * ends as FAILED and nothing leaves the application.
 */
class PublishGoogleAdJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    /**
     * @param  array<int, string>  $headlines
     * @param  array<int, string>  $descriptions
     */
    public function __construct(
        public readonly GoogleAdCampaign $adCampaign,
        public readonly string $productUrl,
        public readonly array $headlines,
        public readonly array $descriptions,
    ) {
        $this->onQueue(QueueName::medium());
    }

    public function handle(GoogleAdsCampaignService $service): void
    {
        $result = $service->createAndPublishProductAd(
            $this->adCampaign,
            $this->productUrl,
            $this->headlines,
            $this->descriptions
        );

        $this->adCampaign->update([
            'google_budget_resource' => $result['google_budget_resource'],
            'google_campaign_id' => $result['google_campaign_id'],
            'google_campaign_resource' => $result['google_campaign_resource'],
            'google_ad_group_resource' => $result['google_ad_group_resource'],
            'google_ad_resource' => $result['google_ad_resource'],
            'status' => GoogleAdCampaign::STATUS_ENABLED,
            'error_message' => null,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        $this->adCampaign->update([
            'status' => GoogleAdCampaign::STATUS_FAILED,
            'error_message' => mb_substr($exception->getMessage(), 0, 2000),
        ]);
    }
}
