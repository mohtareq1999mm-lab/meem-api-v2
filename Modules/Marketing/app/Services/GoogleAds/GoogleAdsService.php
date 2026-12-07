<?php

namespace Modules\Marketing\Services\GoogleAds;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/**
 * B5: Google Ads API integration service.
 *
 * Parity port of legacy app/Services/GoogleAds/GoogleAdsService.php (274 lines)
 * and the transport half of app/Services/GoogleAdsCampaignService.php (243).
 * Legacy built a `googleads/google-ads-php` client (protobuf objects over gRPC
 * or REST). That package is not a dependency of this application, so the same
 * API operations are issued as Google Ads REST JSON calls instead; the request
 * bodies, operation order and returned values match what the SDK produced.
 *
 * Dark by default: with GOOGLE_ADS_ENABLED unset the integration is off, and
 * with no credentials every call fails closed with a RuntimeException before
 * any HTTP request is attempted (see `ensureEnabled` and `requireConfigString`).
 * Nothing here hardcodes credentials; configuration comes exclusively from
 * `config('google.ads.*')`.
 */
class GoogleAdsService
{
    private ?string $accessToken = null;

    /**
     * Resolve the Google Ads customer id the account acts on.
     *
     * @throws RuntimeException when the integration is disabled or unconfigured.
     */
    public function getCustomerId(): string
    {
        $this->ensureEnabled();

        return $this->normalizeCustomerId(
            $this->requireConfigString('google.ads.customer_id', 'GOOGLE_ADS_CUSTOMER_ID')
        );
    }

    /**
     * Exchange the refresh token for an access token (cached until it expires).
     *
     * @throws RuntimeException when the integration is disabled or unconfigured.
     */
    public function getAccessToken(): string
    {
        if ($this->accessToken !== null) {
            return $this->accessToken;
        }

        $this->ensureEnabled();

        $clientId = $this->requireConfigString('google.ads.oauth.client_id', 'GOOGLE_ADS_CLIENT_ID');
        $clientSecret = $this->requireConfigString('google.ads.oauth.client_secret', 'GOOGLE_ADS_CLIENT_SECRET');
        $refreshToken = $this->requireConfigString('google.ads.oauth.refresh_token', 'GOOGLE_ADS_REFRESH_TOKEN');
        $this->requireConfigString('google.ads.developer_token', 'GOOGLE_ADS_DEVELOPER_TOKEN');

        $cacheKey = 'google-ads:access-token:'.sha1($clientId.'|'.$refreshToken);
        $cached = Cache::get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $this->accessToken = $cached;
        }

        $tokenEndpoint = (string) config(
            'google.ads.oauth.token_endpoint',
            'https://oauth2.googleapis.com/token'
        );

        $response = Http::asForm()
            ->timeout((int) config('google.ads.timeout_seconds', 15))
            ->connectTimeout((int) config('google.ads.connect_timeout_seconds', 5))
            ->post($tokenEndpoint, [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'refresh_token' => $refreshToken,
                'grant_type' => 'refresh_token',
            ]);

        if ($response->failed()) {
            throw new RuntimeException(
                'Google Ads OAuth token request failed ['.$response->status().']: '
                .$this->errorMessage($response)
            );
        }

        $token = (string) $response->json('access_token', '');

        if ($token === '') {
            throw new RuntimeException('Google Ads OAuth token response did not include an access token.');
        }

        $expiresIn = (int) $response->json('expires_in', 3600);
        Cache::put($cacheKey, $token, max(60, $expiresIn - 60));

        return $this->accessToken = $token;
    }

    /**
     * Issue a Google Ads mutate call for one service.
     *
     * @param  array<int, array<string, mixed>>  $operations
     * @return array<string, mixed>
     */
    public function mutate(string $service, array $operations, bool $validateOnly = false): array
    {
        $payload = ['operations' => array_values($operations)];

        if ($validateOnly) {
            $payload['validateOnly'] = true;
        }

        return $this->decode(
            $this->client()->post($this->url($service.':mutate'), $payload),
            $service
        );
    }

    /**
     * Run a GAQL query via searchStream and return the flattened rows.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchStream(string $query): array
    {
        $response = $this->client()->post($this->url('googleAds:searchStream'), ['query' => $query]);
        $chunks = $this->decode($response, 'googleAds:searchStream');

        $rows = [];

        foreach ($chunks as $chunk) {
            if (! is_array($chunk) || ! isset($chunk['results']) || ! is_array($chunk['results'])) {
                continue;
            }

            foreach ($chunk['results'] as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
        }

        return $rows;
    }

    /**
     * Create a new Search campaign with a dedicated non-shared daily budget.
     *
     * @return array{id: string, resource_name: string, budget_resource_name: string}
     */
    public function createSearchCampaign(string $name, float $dailyBudgetAmount): array
    {
        if ($dailyBudgetAmount <= 0) {
            throw new InvalidArgumentException('Daily budget amount must be greater than zero.');
        }

        $budgetResourceName = $this->createBudget($name.' Budget #'.uniqid(), $dailyBudgetAmount);

        $campaignResourceName = $this->createCampaign($name, $budgetResourceName);

        return [
            'id' => $this->resourceId($campaignResourceName),
            'resource_name' => $campaignResourceName,
            'budget_resource_name' => $budgetResourceName,
        ];
    }

    /**
     * Update a campaign's status between ENABLED and PAUSED.
     */
    public function updateCampaignStatus(string $campaignId, string $status): string
    {
        $normalized = strtoupper(trim($status));

        if (! in_array($normalized, ['ENABLED', 'PAUSED'], true)) {
            throw new InvalidArgumentException("Unsupported campaign status [{$status}]. Use ENABLED or PAUSED.");
        }

        return $this->mutateCampaignStatus($this->campaignResourceName($campaignId), $normalized);
    }

    /**
     * Update a campaign budget's daily amount (in account currency, converted to micros).
     */
    public function updateCampaignBudget(string $budgetId, float $newDailyBudgetAmount): string
    {
        if ($newDailyBudgetAmount <= 0) {
            throw new InvalidArgumentException('Daily budget amount must be greater than zero.');
        }

        $result = $this->mutate('campaignBudgets', [[
            'update' => [
                'resourceName' => $this->resourceName('campaignBudgets', $budgetId),
                'amountMicros' => (string) $this->toMicros($newDailyBudgetAmount),
            ],
            'updateMask' => 'amountMicros',
        ]]);

        return $this->resultResourceName($result, 'campaign budget');
    }

    /**
     * List campaigns with budget and basic performance metrics via GAQL searchStream.
     *
     * @return array<int, array{
     *     id: string,
     *     name: string,
     *     status: string,
     *     daily_budget: float,
     *     clicks: int,
     *     impressions: int,
     *     cost: float
     * }>
     */
    public function listCampaigns(): array
    {
        $rows = $this->searchStream(
            'SELECT campaign.id, campaign.name, campaign.status, campaign_budget.amount_micros, '
            .'metrics.clicks, metrics.impressions, metrics.cost_micros '
            .'FROM campaign ORDER BY campaign.id DESC'
        );

        $campaigns = [];

        foreach ($rows as $row) {
            $campaign = is_array($row['campaign'] ?? null) ? $row['campaign'] : [];
            $budget = is_array($row['campaignBudget'] ?? null) ? $row['campaignBudget'] : [];
            $metrics = is_array($row['metrics'] ?? null) ? $row['metrics'] : [];

            $campaigns[] = [
                'id' => (string) ($campaign['id'] ?? ''),
                'name' => (string) ($campaign['name'] ?? ''),
                'status' => (string) ($campaign['status'] ?? ''),
                'daily_budget' => round(((int) ($budget['amountMicros'] ?? 0)) / 1_000_000, 2),
                'clicks' => (int) ($metrics['clicks'] ?? 0),
                'impressions' => (int) ($metrics['impressions'] ?? 0),
                'cost' => round(((int) ($metrics['costMicros'] ?? 0)) / 1_000_000, 2),
            ];
        }

        return $campaigns;
    }

    /**
     * Resource name for a campaign under the configured customer.
     */
    public function campaignResourceName(string $campaignId): string
    {
        return $this->resourceName('campaigns', $campaignId);
    }

    /**
     * Create a non-shared campaign budget and return its resource name.
     */
    public function createBudget(string $name, float $dailyBudgetAmount): string
    {
        if ($dailyBudgetAmount <= 0) {
            throw new InvalidArgumentException('Daily budget amount must be greater than zero.');
        }

        $result = $this->mutate('campaignBudgets', [[
            'create' => [
                'name' => $name,
                'deliveryMethod' => 'STANDARD',
                'amountMicros' => (string) $this->toMicros($dailyBudgetAmount),
                'explicitlyShared' => false,
            ],
        ]]);

        return $this->resultResourceName($result, 'campaign budget');
    }

    /**
     * Create a PAUSED Search campaign linked to a budget and return its resource name.
     */
    public function createCampaign(string $name, string $budgetResourceName): string
    {
        $result = $this->mutate('campaigns', [[
            'create' => [
                'name' => $name,
                'advertisingChannelType' => 'SEARCH',
                'status' => 'PAUSED',
                'manualCpc' => (object) [],
                'campaignBudget' => $budgetResourceName,
                'networkSettings' => [
                    'targetGoogleSearch' => true,
                    'targetSearchNetwork' => true,
                    'targetContentNetwork' => false,
                    'targetPartnerSearchNetwork' => false,
                ],
                'containsEuPoliticalAdvertising' => 'DOES_NOT_CONTAIN_EU_POLITICAL_ADVERTISING',
            ],
        ]]);

        return $this->resultResourceName($result, 'campaign');
    }

    /**
     * Create an enabled SEARCH_STANDARD ad group and return its resource name.
     */
    public function createAdGroup(string $name, string $campaignResourceName, int $cpcBidMicros = 1_000_000): string
    {
        $result = $this->mutate('adGroups', [[
            'create' => [
                'name' => $name,
                'campaign' => $campaignResourceName,
                'status' => 'ENABLED',
                'type' => 'SEARCH_STANDARD',
                'cpcBidMicros' => (string) $cpcBidMicros,
            ],
        ]]);

        return $this->resultResourceName($result, 'ad group');
    }

    /**
     * Create an enabled Responsive Search Ad and return its resource name.
     *
     * @param  array<int, string>  $headlines
     * @param  array<int, string>  $descriptions
     */
    public function createResponsiveSearchAd(
        string $adGroupResourceName,
        string $productUrl,
        array $headlines,
        array $descriptions
    ): string {
        $headlineAssets = array_map(
            static fn (string $text): array => ['text' => mb_substr(trim($text), 0, 30)],
            array_values($headlines)
        );

        $descriptionAssets = array_map(
            static fn (string $text): array => ['text' => mb_substr(trim($text), 0, 90)],
            array_values($descriptions)
        );

        $result = $this->mutate('adGroupAds', [[
            'create' => [
                'adGroup' => $adGroupResourceName,
                'status' => 'ENABLED',
                'ad' => [
                    'finalUrls' => [$productUrl],
                    'responsiveSearchAd' => [
                        'headlines' => $headlineAssets,
                        'descriptions' => $descriptionAssets,
                    ],
                ],
            ],
        ]]);

        return $this->resultResourceName($result, 'ad');
    }

    /**
     * Update one campaign's status by resource name.
     */
    public function mutateCampaignStatus(string $campaignResourceName, string $status): string
    {
        $result = $this->mutate('campaigns', [[
            'update' => [
                'resourceName' => $campaignResourceName,
                'status' => $status,
            ],
            'updateMask' => 'status',
        ]]);

        return $this->resultResourceName($result, 'campaign');
    }

    /**
     * Fail closed unless the integration is explicitly enabled.
     */
    private function ensureEnabled(): void
    {
        if (! (bool) config('google.ads.enabled', false)) {
            throw new RuntimeException(
                'Google Ads integration is disabled (GOOGLE_ADS_ENABLED is false). '
                .'The integration stays dark until it is enabled with credentials.'
            );
        }
    }

    private function client(): PendingRequest
    {
        $this->ensureEnabled();

        $developerToken = $this->requireConfigString('google.ads.developer_token', 'GOOGLE_ADS_DEVELOPER_TOKEN');
        $loginCustomerId = $this->normalizeCustomerId(
            $this->requireConfigString('google.ads.login_customer_id', 'GOOGLE_ADS_LOGIN_CUSTOMER_ID')
        );

        return Http::withToken($this->getAccessToken())
            ->withHeaders([
                'developer-token' => $developerToken,
                'login-customer-id' => $loginCustomerId,
            ])
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('google.ads.timeout_seconds', 15))
            ->connectTimeout((int) config('google.ads.connect_timeout_seconds', 5));
    }

    private function url(string $suffix): string
    {
        $base = rtrim((string) config('google.ads.base_url', 'https://googleads.googleapis.com'), '/');
        $version = (string) config('google.ads.api_version', 'v26');

        return "{$base}/{$version}/customers/{$this->getCustomerId()}/{$suffix}";
    }

    private function resourceName(string $collection, string $id): string
    {
        return "customers/{$this->getCustomerId()}/{$collection}/{$id}";
    }

    private function resourceId(string $resourceName): string
    {
        $parts = explode('/', $resourceName);

        return (string) end($parts);
    }

    private function toMicros(float $amount): int
    {
        return (int) round($amount * 1_000_000);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function resultResourceName(array $result, string $label): string
    {
        $resourceName = $result['results'][0]['resourceName'] ?? null;

        if (! is_string($resourceName) || $resourceName === '') {
            throw new RuntimeException("Google Ads did not return a {$label} resource name.");
        }

        return $resourceName;
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response, string $service): array
    {
        if ($response->failed()) {
            throw new RuntimeException(
                "Google Ads {$service} request failed [{$response->status()}]: ".$this->errorMessage($response)
            );
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    private function errorMessage(Response $response): string
    {
        $message = $response->json('error.message');

        if (! is_string($message) || $message === '') {
            $message = $response->body();
        }

        return mb_substr((string) $message, 0, 500);
    }

    private function normalizeCustomerId(string $raw): string
    {
        $digits = str_replace('-', '', trim($raw));

        if (! preg_match('/^\d{10}$/', $digits)) {
            throw new InvalidArgumentException("Invalid Google Ads Customer ID [{$raw}]. Expected 10 digits.");
        }

        return $digits;
    }

    private function requireConfigString(string $configKey, string $envName): string
    {
        $value = config($configKey);

        if (! is_string($value) || trim($value) === '') {
            throw new RuntimeException("Missing required Google Ads configuration: {$envName} ({$configKey}).");
        }

        return trim($value);
    }
}
