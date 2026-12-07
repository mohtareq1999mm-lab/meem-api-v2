<?php

namespace Modules\Marketing\Services\GoogleAds;

use InvalidArgumentException;
use Modules\Marketing\Models\GoogleAdCampaign;
use RuntimeException;

/**
 * B5: product-level Google Search Ad campaign orchestration.
 *
 * Parity port of legacy app/Services/GoogleAdsCampaignService.php (243 lines).
 * The five-step sequence is unchanged: create a non-shared budget, create a
 * PAUSED Search campaign, create the ad group, create the responsive search ad,
 * then enable the campaign now that the ad exists. Only the transport moved:
 * the legacy code built protobuf operations through the google-ads SDK, this
 * port issues the same operations through GoogleAdsService (REST JSON).
 */
class GoogleAdsCampaignService
{
    public function __construct(
        private readonly GoogleAdsService $googleAdsService,
    ) {}

    /**
     * Create budget, PAUSED Search campaign, AdGroup, and Responsive Search Ad,
     * then enable the campaign.
     *
     * @param  array<int, string>  $headlines
     * @param  array<int, string>  $descriptions
     * @return array{
     *     google_budget_resource: string,
     *     google_campaign_id: string,
     *     google_campaign_resource: string,
     *     google_ad_group_resource: string,
     *     google_ad_resource: string,
     *     status: string
     * }
     */
    public function createAndPublishProductAd(
        GoogleAdCampaign $adCampaign,
        string $productUrl,
        array $headlines,
        array $descriptions,
    ): array {
        $campaignLabel = 'Product #'.$adCampaign->product_id.' - '.$adCampaign->id.' - '.now()->format('YmdHis');

        // 1. Create non-shared CampaignBudget (amount in micros).
        $budgetResource = $this->googleAdsService->createBudget(
            $campaignLabel.' Budget',
            (float) $adCampaign->daily_budget
        );

        // 2. Create SEARCH Campaign initially PAUSED.
        $campaignResource = $this->googleAdsService->createCampaign($campaignLabel, $budgetResource);
        $campaignIdParts = explode('/', $campaignResource);
        $googleCampaignId = (string) end($campaignIdParts);

        // 3. Create AdGroup linked to Campaign.
        $adGroupResource = $this->googleAdsService->createAdGroup($campaignLabel.' AdGroup', $campaignResource);

        // 4. Create Responsive Search Ad inside AdGroupAd.
        $adResource = $this->googleAdsService->createResponsiveSearchAd(
            $adGroupResource,
            $productUrl,
            array_values($headlines),
            array_values($descriptions)
        );

        // 5. Enable the Campaign now that AdGroup and RSA are ready.
        $this->googleAdsService->mutateCampaignStatus($campaignResource, 'ENABLED');

        return [
            'google_budget_resource' => $budgetResource,
            'google_campaign_id' => $googleCampaignId,
            'google_campaign_resource' => $campaignResource,
            'google_ad_group_resource' => $adGroupResource,
            'google_ad_resource' => $adResource,
            'status' => GoogleAdCampaign::STATUS_ENABLED,
        ];
    }

    /**
     * Toggle campaign status between ENABLED and PAUSED.
     */
    public function toggleCampaignStatus(GoogleAdCampaign $adCampaign): GoogleAdCampaign
    {
        if (! $adCampaign->google_campaign_id) {
            throw new InvalidArgumentException('Campaign has not been published to Google Ads yet.');
        }

        $targetStatus = $adCampaign->status === GoogleAdCampaign::STATUS_ENABLED
            ? GoogleAdCampaign::STATUS_PAUSED
            : GoogleAdCampaign::STATUS_ENABLED;

        $this->googleAdsService->mutateCampaignStatus(
            $this->googleAdsService->campaignResourceName((string) $adCampaign->google_campaign_id),
            $targetStatus
        );

        $adCampaign->update([
            'status' => $targetStatus,
            'error_message' => null,
        ]);

        return $adCampaign->fresh();
    }

    /**
     * Resolve the acting customer id (legacy read services.google_ads first, then google.ads).
     */
    public function resolveCustomerId(): string
    {
        $raw = config('services.google_ads.customer_id') ?? config('google.ads.customer_id');

        if (! is_string($raw) || trim($raw) === '') {
            throw new RuntimeException('Missing required GOOGLE_ADS_CUSTOMER_ID configuration.');
        }

        $digits = str_replace('-', '', trim($raw));

        if (! preg_match('/^\d{10}$/', $digits)) {
            throw new InvalidArgumentException("Invalid Google Ads Customer ID [{$raw}]. Expected 10 digits.");
        }

        return $digits;
    }
}
