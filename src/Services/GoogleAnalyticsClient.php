<?php

namespace LaveroAdmin\Admin\Analytics\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsDimensionMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsPageMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSyncLog;

/**
 * Pure-PHP client for Google Analytics Data API v1beta using RS256 JWT or OAuth2 refresh tokens.
 */
class GoogleAnalyticsClient
{
    /**
     * Base URL for GA4 Data API v1beta.
     *
     * @var string
     */
    protected const API_BASE = 'https://analyticsdata.googleapis.com/v1beta';

    /**
     * Read-only OAuth2 scope required for Google Analytics Data API.
     *
     * @var string
     */
    protected const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

    /**
     * Cache key prefix for OAuth2 access tokens.
     *
     * @var string
     */
    protected const TOKEN_CACHE_PREFIX = 'lavero_analytics_ga_token_';

    /**
     * Determine whether GA4 Data API credentials are configured.
     *
     * @return bool
     */
    public function isConfigured(): bool
    {
        if ($this->propertyId() === '') {
            return false;
        }

        if ($this->authMode() === 'oauth_refresh') {
            return AnalyticsSetting::getValue('google_client_id', '') !== ''
                && AnalyticsSetting::hasSecret('google_client_secret')
                && AnalyticsSetting::hasSecret('google_refresh_token');
        }

        return $this->parseServiceAccount() !== null;
    }

    /**
     * Extract a numeric GA4 Property ID, stripping an optional `properties/` prefix.
     *
     * @param string $raw Raw property ID or resource path.
     *
     * @return string
     */
    public static function extractPropertyId(string $raw): string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return '';
        }

        $clean = preg_replace('/^properties\//i', '', $clean) ?? $clean;
        if (preg_match('/^\d+$/', $clean) === 1) {
            return $clean;
        }

        if (preg_match('/properties\/(\d+)/i', $clean, $m) === 1) {
            return $m[1];
        }

        return '';
    }

    /**
     * Retrieve the validated numeric GA4 Property ID.
     *
     * @return string
     */
    public function propertyId(): string
    {
        return static::extractPropertyId(AnalyticsSetting::getValue('google_property_id', ''));
    }

    /**
     * Resolve the active Google OAuth authentication mode.
     *
     * @return string
     */
    protected function authMode(): string
    {
        $mode = AnalyticsSetting::getValue('google_auth_mode', 'service_account');

        return in_array($mode, ['service_account', 'oauth_refresh'], true) ? $mode : 'service_account';
    }

    /**
     * Test connectivity and authentication against the configured or overridden GA4 property credentials.
     *
     * @param string|null          $propertyIdOverride  Optional unsaved GA4 Property ID.
     * @param string|null          $authModeOverride    Optional unsaved auth mode (`service_account` or `oauth_refresh`).
     * @param array<string, mixed> $credentialOverrides Optional unsaved credential overrides (`service_account_json`, `client_id`, `client_secret`, `refresh_token`).
     *
     * @return array<string, mixed>
     */
    public function testConnection(
        ?string $propertyIdOverride = null,
        ?string $authModeOverride = null,
        array $credentialOverrides = []
    ): array {
        $propertyId = ($propertyIdOverride !== null && trim($propertyIdOverride) !== '')
            ? static::extractPropertyId($propertyIdOverride)
            : $this->propertyId();

        $authMode = ($authModeOverride !== null && in_array($authModeOverride, ['service_account', 'oauth_refresh'], true))
            ? $authModeOverride
            : $this->authMode();

        $serviceAccount = null;
        $oauth = [];

        if ($authMode === 'oauth_refresh') {
            $clientId = trim((string) ($credentialOverrides['client_id'] ?? ''));
            $clientSecret = trim((string) ($credentialOverrides['client_secret'] ?? ''));
            $refreshToken = trim((string) ($credentialOverrides['refresh_token'] ?? ''));

            $oauth = [
                'client_id'     => $clientId !== '' ? $clientId : AnalyticsSetting::getValue('google_client_id', ''),
                'client_secret' => $clientSecret !== '' ? $clientSecret : AnalyticsSetting::getSecret('google_client_secret'),
                'refresh_token' => $refreshToken !== '' ? $refreshToken : AnalyticsSetting::getSecret('google_refresh_token'),
            ];

            if ($propertyId === '' || $oauth['client_id'] === '' || $oauth['client_secret'] === '' || $oauth['refresh_token'] === '') {
                return [
                    'ok'         => false,
                    'latency_ms' => 0,
                    'error'      => 'GA4 Property ID and OAuth2 Client ID, Client Secret, and Refresh Token are required.',
                ];
            }
        } else {
            $rawJson = trim((string) ($credentialOverrides['service_account_json'] ?? ''));
            $serviceAccount = $rawJson !== ''
                ? $this->parseServiceAccountString($rawJson)
                : $this->parseServiceAccount();

            if ($propertyId === '' || $serviceAccount === null) {
                return [
                    'ok'         => false,
                    'latency_ms' => 0,
                    'error'      => 'GA4 Property ID and valid Service Account JSON are required.',
                ];
            }
        }

        $start = microtime(true);

        try {
            $token = $this->acquireAccessTokenForConfig($authMode, $serviceAccount, $oauth, false, '');
            $response = Http::timeout(15)
                ->withToken($token)
                ->post(self::API_BASE . '/properties/' . $propertyId . ':runReport', [
                    'dateRanges' => [['startDate' => 'yesterday', 'endDate' => 'today']],
                    'metrics'    => [['name' => 'sessions']],
                    'limit'      => 1,
                ]);

            $latency = (int) round((microtime(true) - $start) * 1000);

            if (!$response->successful()) {
                return [
                    'ok'         => false,
                    'latency_ms' => $latency,
                    'error'      => $this->extractError($response->json(), $response->status(), $response->body()),
                ];
            }

            return [
                'ok'         => true,
                'latency_ms' => $latency,
                'error'      => null,
            ];
        } catch (\Throwable $e) {
            return [
                'ok'         => false,
                'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                'error'      => AnalyticsSyncLog::redactSecrets($e->getMessage()),
            ];
        }
    }

    /**
     * Fetch daily aggregate metrics from GA4 Data API.
     *
     * Converts GA4 `bounceRate` fraction (`0..1`) into percentage (`0..100`) to match Yandex Metrika.
     *
     * @param string $dateFrom Start date (`Y-m-d`).
     * @param string $dateTo   End date (`Y-m-d`).
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws \RuntimeException When the API request fails.
     */
    public function fetchDailyMetrics(string $dateFrom, string $dateTo): array
    {
        $payload = $this->runReport([
            'dateRanges' => [['startDate' => $dateFrom, 'endDate' => $dateTo]],
            'dimensions' => [['name' => 'date']],
            'metrics'    => [
                ['name' => 'sessions'],
                ['name' => 'totalUsers'],
                ['name' => 'newUsers'],
                ['name' => 'screenPageViews'],
                ['name' => 'bounceRate'],
                ['name' => 'averageSessionDuration'],
                ['name' => 'screenPageViewsPerSession'],
                ['name' => 'keyEvents'],
                ['name' => 'totalRevenue'],
            ],
            'orderBys'   => [['dimension' => ['dimensionName' => 'date']]],
            'limit'      => 1000,
        ]);

        $rows = [];
        foreach ((array) ($payload['rows'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rawDate = (string) ($row['dimensionValues'][0]['value'] ?? '');
            $date = $this->formatGaDate($rawDate);
            if ($date === null) {
                continue;
            }

            $m = (array) ($row['metricValues'] ?? []);
            $rows[] = [
                'date'         => $date,
                'visits'       => (int) round((float) ($m[0]['value'] ?? 0)),
                'users'        => (int) round((float) ($m[1]['value'] ?? 0)),
                'new_users'    => (int) round((float) ($m[2]['value'] ?? 0)),
                'pageviews'    => (int) round((float) ($m[3]['value'] ?? 0)),
                'bounce_rate'  => $this->normalizeGaBounceRate((float) ($m[4]['value'] ?? 0)),
                'avg_duration' => max(0.0, round((float) ($m[5]['value'] ?? 0), 2)),
                'page_depth'   => max(0.0, round((float) ($m[6]['value'] ?? 0), 2)),
                'conversions'  => (int) round((float) ($m[7]['value'] ?? 0)),
                'revenue'      => max(0.0, round((float) ($m[8]['value'] ?? 0), 2)),
            ];
        }

        return $rows;
    }

    /**
     * Fetch daily per-URL page metrics from GA4 Data API.
     *
     * @param string $dateFrom Start date (`Y-m-d`).
     * @param string $dateTo   End date (`Y-m-d`).
     * @param int    $limit    Maximum rows to retrieve.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws \RuntimeException When the API request fails.
     */
    public function fetchPageMetrics(string $dateFrom, string $dateTo, int $limit = 500): array
    {
        $limit = max(50, min(5000, $limit));

        $payload = $this->runReport([
            'dateRanges' => [['startDate' => $dateFrom, 'endDate' => $dateTo]],
            'dimensions' => [
                ['name' => 'date'],
                ['name' => 'pagePath'],
                ['name' => 'pageTitle'],
            ],
            'metrics'    => [
                ['name' => 'screenPageViews'],
                ['name' => 'sessions'],
                ['name' => 'totalUsers'],
                ['name' => 'bounceRate'],
                ['name' => 'averageSessionDuration'],
                ['name' => 'keyEvents'],
            ],
            'orderBys'   => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]],
            'limit'      => $limit,
        ]);

        $merged = [];
        foreach ((array) ($payload['rows'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $date = $this->formatGaDate((string) ($row['dimensionValues'][0]['value'] ?? ''));
            $rawPath = (string) ($row['dimensionValues'][1]['value'] ?? '');
            $title = trim((string) ($row['dimensionValues'][2]['value'] ?? ''));
            if ($date === null || $rawPath === '') {
                continue;
            }

            $path = AnalyticsPageMetric::normalizePath($rawPath);
            $hash = sha1($path);
            $bucket = $date . '|' . $hash;
            $m = (array) ($row['metricValues'] ?? []);

            $pageviews = (int) round((float) ($m[0]['value'] ?? 0));
            $visits = (int) round((float) ($m[1]['value'] ?? 0));
            $users = (int) round((float) ($m[2]['value'] ?? 0));
            $bounce = $this->normalizeGaBounceRate((float) ($m[3]['value'] ?? 0));
            $duration = max(0.0, round((float) ($m[4]['value'] ?? 0), 2));
            $conversions = (int) round((float) ($m[5]['value'] ?? 0));

            if (!isset($merged[$bucket])) {
                $merged[$bucket] = [
                    'date'         => $date,
                    'path_hash'    => $hash,
                    'path'         => $path,
                    'page_title'   => ($title !== '' && $title !== '(not set)') ? mb_substr($title, 0, 255) : null,
                    'pageviews'    => $pageviews,
                    'visits'       => $visits,
                    'users'        => $users,
                    'entrances'    => $visits,
                    'bounce_rate'  => $bounce,
                    'avg_duration' => $duration,
                    'conversions'  => $conversions,
                ];
                continue;
            }

            $prev = $merged[$bucket]['visits'];
            $total = $prev + $visits;
            if ($total > 0) {
                $merged[$bucket]['bounce_rate'] = round(
                    (($merged[$bucket]['bounce_rate'] * $prev) + ($bounce * $visits)) / $total,
                    2
                );
                $merged[$bucket]['avg_duration'] = round(
                    (($merged[$bucket]['avg_duration'] * $prev) + ($duration * $visits)) / $total,
                    2
                );
            }
            $merged[$bucket]['pageviews'] += $pageviews;
            $merged[$bucket]['visits'] = $total;
            $merged[$bucket]['users'] = max($merged[$bucket]['users'], $users);
            $merged[$bucket]['entrances'] += $visits;
            $merged[$bucket]['conversions'] += $conversions;
            if ($merged[$bucket]['page_title'] === null && $title !== '' && $title !== '(not set)') {
                $merged[$bucket]['page_title'] = mb_substr($title, 0, 255);
            }
        }

        return array_values($merged);
    }

    /**
     * Fetch daily dimension breakdowns for a unified dimension type.
     *
     * @param string $dateFrom      Start date (`Y-m-d`).
     * @param string $dateTo        End date (`Y-m-d`).
     * @param string $dimensionType Unified dimension type constant.
     * @param int    $limit         Maximum rows to retrieve.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws \RuntimeException When the API request fails.
     */
    public function fetchDimensionMetrics(string $dateFrom, string $dateTo, string $dimensionType, int $limit = 200): array
    {
        if ($dimensionType === AnalyticsDimensionMetric::TYPE_GOAL) {
            return $this->fetchGoalEventMetrics($dateFrom, $dateTo, $limit);
        }

        $map = [
            AnalyticsDimensionMetric::TYPE_CHANNEL      => 'sessionDefaultChannelGroup',
            AnalyticsDimensionMetric::TYPE_SOURCE       => 'sessionSourceMedium',
            AnalyticsDimensionMetric::TYPE_UTM_CAMPAIGN => 'sessionCampaignName',
            AnalyticsDimensionMetric::TYPE_DEVICE       => 'deviceCategory',
            AnalyticsDimensionMetric::TYPE_BROWSER      => 'browser',
            AnalyticsDimensionMetric::TYPE_OS           => 'operatingSystem',
            AnalyticsDimensionMetric::TYPE_COUNTRY      => 'country',
            AnalyticsDimensionMetric::TYPE_CITY         => 'city',
        ];

        $gaDimension = $map[$dimensionType] ?? null;
        if ($gaDimension === null) {
            return [];
        }

        $limit = max(20, min(2000, $limit));

        $payload = $this->runReport([
            'dateRanges' => [['startDate' => $dateFrom, 'endDate' => $dateTo]],
            'dimensions' => [
                ['name' => 'date'],
                ['name' => $gaDimension],
            ],
            'metrics'    => [
                ['name' => 'sessions'],
                ['name' => 'totalUsers'],
                ['name' => 'screenPageViews'],
                ['name' => 'bounceRate'],
                ['name' => 'averageSessionDuration'],
                ['name' => 'keyEvents'],
                ['name' => 'totalRevenue'],
            ],
            'orderBys'   => [['metric' => ['metricName' => 'sessions'], 'desc' => true]],
            'limit'      => $limit,
        ]);

        $merged = [];
        foreach ((array) ($payload['rows'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $date = $this->formatGaDate((string) ($row['dimensionValues'][0]['value'] ?? ''));
            $rawName = trim((string) ($row['dimensionValues'][1]['value'] ?? ''));
            if ($date === null || $rawName === '' || $rawName === '(not set)') {
                continue;
            }

            $key = $rawName;
            $label = $rawName;

            if ($dimensionType === AnalyticsDimensionMetric::TYPE_CHANNEL) {
                $key = AnalyticsDimensionMetric::normalizeChannel($rawName);
                $label = ucfirst($key);
            } elseif ($dimensionType === AnalyticsDimensionMetric::TYPE_DEVICE) {
                $key = AnalyticsDimensionMetric::normalizeDevice($rawName);
                $label = ucfirst($key);
            }

            $key = mb_substr($key, 0, 255);
            $label = mb_substr($label, 0, 255);
            $hash = AnalyticsDimensionMetric::dimensionHash($key);
            $bucket = $date . '|' . $hash;
            $m = (array) ($row['metricValues'] ?? []);

            $visits = (int) round((float) ($m[0]['value'] ?? 0));
            $users = (int) round((float) ($m[1]['value'] ?? 0));
            $pageviews = (int) round((float) ($m[2]['value'] ?? 0));
            $bounce = $this->normalizeGaBounceRate((float) ($m[3]['value'] ?? 0));
            $duration = max(0.0, round((float) ($m[4]['value'] ?? 0), 2));
            $conversions = (int) round((float) ($m[5]['value'] ?? 0));
            $revenue = max(0.0, round((float) ($m[6]['value'] ?? 0), 2));

            if (!isset($merged[$bucket])) {
                $merged[$bucket] = [
                    'date'            => $date,
                    'dimension_type'  => $dimensionType,
                    'dimension_hash'  => $hash,
                    'dimension_key'   => $key,
                    'dimension_label' => $label,
                    'visits'          => $visits,
                    'users'           => $users,
                    'pageviews'       => $pageviews,
                    'bounce_rate'     => $bounce,
                    'avg_duration'    => $duration,
                    'conversions'     => $conversions,
                    'revenue'         => $revenue,
                ];
                continue;
            }

            $prev = $merged[$bucket]['visits'];
            $total = $prev + $visits;
            if ($total > 0) {
                $merged[$bucket]['bounce_rate'] = round(
                    (($merged[$bucket]['bounce_rate'] * $prev) + ($bounce * $visits)) / $total,
                    2
                );
                $merged[$bucket]['avg_duration'] = round(
                    (($merged[$bucket]['avg_duration'] * $prev) + ($duration * $visits)) / $total,
                    2
                );
            }
            $merged[$bucket]['visits'] = $total;
            $merged[$bucket]['users'] += $users;
            $merged[$bucket]['pageviews'] += $pageviews;
            $merged[$bucket]['conversions'] += $conversions;
            $merged[$bucket]['revenue'] = round($merged[$bucket]['revenue'] + $revenue, 2);
        }

        return array_values($merged);
    }

    /**
     * Fetch daily event/key-event counts from GA4 for goal matching.
     *
     * @param string $dateFrom Start date (`Y-m-d`).
     * @param string $dateTo   End date (`Y-m-d`).
     * @param int    $limit    Maximum rows to retrieve.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws \RuntimeException When the API request fails.
     */
    protected function fetchGoalEventMetrics(string $dateFrom, string $dateTo, int $limit = 500): array
    {
        $payload = $this->runReport([
            'dateRanges' => [['startDate' => $dateFrom, 'endDate' => $dateTo]],
            'dimensions' => [
                ['name' => 'date'],
                ['name' => 'eventName'],
            ],
            'metrics'    => [
                ['name' => 'keyEvents'],
                ['name' => 'eventCount'],
                ['name' => 'totalRevenue'],
            ],
            'orderBys'   => [['metric' => ['metricName' => 'eventCount'], 'desc' => true]],
            'limit'      => max(50, min(2000, $limit)),
        ]);

        $rows = [];
        foreach ((array) ($payload['rows'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $date = $this->formatGaDate((string) ($row['dimensionValues'][0]['value'] ?? ''));
            $eventName = trim((string) ($row['dimensionValues'][1]['value'] ?? ''));
            if ($date === null || $eventName === '') {
                continue;
            }

            $m = (array) ($row['metricValues'] ?? []);
            $keyEvents = (int) round((float) ($m[0]['value'] ?? 0));
            $eventCount = (int) round((float) ($m[1]['value'] ?? 0));
            $revenue = max(0.0, round((float) ($m[2]['value'] ?? 0), 2));

            $rows[] = [
                'date'            => $date,
                'dimension_type'  => AnalyticsDimensionMetric::TYPE_GOAL,
                'dimension_hash'  => AnalyticsDimensionMetric::dimensionHash($eventName),
                'dimension_key'   => mb_substr($eventName, 0, 255),
                'dimension_label' => mb_substr($eventName, 0, 255),
                'visits'          => 0,
                'users'           => 0,
                'pageviews'       => $eventCount,
                'bounce_rate'     => 0.0,
                'avg_duration'    => 0.0,
                'conversions'     => $keyEvents > 0 ? $keyEvents : $eventCount,
                'revenue'         => $revenue,
            ];
        }

        return $rows;
    }

    /**
     * Fetch GA4 realtime active users and top active pages (cached 60 seconds).
     *
     * @return array<string, mixed>
     */
    public function fetchRealtime(): array
    {
        if (!$this->isConfigured()) {
            return [
                'available'    => false,
                'active_users' => 0,
                'pages'        => [],
                'error'        => null,
            ];
        }

        $cacheKey = 'lavero_analytics_ga_rt_' . $this->propertyId();

        return Cache::remember($cacheKey, 60, function (): array {
            try {
                $token = $this->getAccessToken();
                $response = Http::timeout(10)
                    ->withToken($token)
                    ->post(self::API_BASE . '/properties/' . $this->propertyId() . ':runRealtimeReport', [
                        'dimensions' => [['name' => 'unifiedScreenName']],
                        'metrics'    => [['name' => 'activeUsers']],
                        'limit'      => 10,
                    ]);

                if (!$response->successful()) {
                    return [
                        'available'    => false,
                        'active_users' => 0,
                        'pages'        => [],
                        'error'        => $this->extractError($response->json(), $response->status(), $response->body()),
                    ];
                }

                $total = 0;
                $pages = [];
                foreach ((array) ($response->json('rows') ?? []) as $row) {
                    $name = (string) ($row['dimensionValues'][0]['value'] ?? '/');
                    $users = (int) round((float) ($row['metricValues'][0]['value'] ?? 0));
                    $total += $users;
                    $pages[] = ['title' => $name, 'active_users' => $users];
                }

                return [
                    'available'    => true,
                    'active_users' => $total,
                    'pages'        => $pages,
                    'error'        => null,
                ];
            } catch (\Throwable $e) {
                return [
                    'available'    => false,
                    'active_users' => 0,
                    'pages'        => [],
                    'error'        => AnalyticsSyncLog::redactSecrets($e->getMessage()),
                ];
            }
        });
    }

    /**
     * Acquire and cache an OAuth2 bearer access token using Service Account JWT or Refresh Token.
     *
     * @param bool $forceRefresh Skip cached access token when true.
     *
     * @return string
     *
     * @throws \RuntimeException When credentials are invalid or token exchange fails.
     */
    public function getAccessToken(bool $forceRefresh = false): string
    {
        $authMode = $this->authMode();
        $cacheKey = self::TOKEN_CACHE_PREFIX . md5($this->propertyId() . '|' . $authMode);

        if ($authMode === 'oauth_refresh') {
            return $this->acquireAccessTokenForConfig($authMode, null, [
                'client_id'     => AnalyticsSetting::getValue('google_client_id', ''),
                'client_secret' => AnalyticsSetting::getSecret('google_client_secret'),
                'refresh_token' => AnalyticsSetting::getSecret('google_refresh_token'),
            ], !$forceRefresh, $cacheKey);
        }

        return $this->acquireAccessTokenForConfig($authMode, $this->parseServiceAccount(), [], !$forceRefresh, $cacheKey);
    }

    /**
     * Exchange Service Account JWT or OAuth2 refresh credentials for a bearer access token.
     *
     * @param string                    $authMode       Authentication mode (`service_account` or `oauth_refresh`).
     * @param array<string, string>|null $serviceAccount Parsed service account payload.
     * @param array<string, string>     $oauth          OAuth2 refresh credentials map.
     * @param bool                      $useCache       Whether to read and write token cache.
     * @param string                    $cacheKey       Cache key when caching is enabled.
     *
     * @return string
     *
     * @throws \RuntimeException When credentials are invalid or token exchange fails.
     */
    protected function acquireAccessTokenForConfig(
        string $authMode,
        ?array $serviceAccount,
        array $oauth,
        bool $useCache,
        string $cacheKey
    ): string {
        if ($useCache && $cacheKey !== '') {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        if ($authMode === 'oauth_refresh') {
            $response = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'client_id'     => (string) ($oauth['client_id'] ?? ''),
                'client_secret' => (string) ($oauth['client_secret'] ?? ''),
                'refresh_token' => (string) ($oauth['refresh_token'] ?? ''),
                'grant_type'    => 'refresh_token',
            ]);
        } else {
            if ($serviceAccount === null) {
                throw new \RuntimeException('Invalid Google Service Account JSON.');
            }

            $tokenUri = (string) ($serviceAccount['token_uri'] ?? 'https://oauth2.googleapis.com/token');
            $jwt = $this->buildSignedJwt($serviceAccount['client_email'], $serviceAccount['private_key'], $tokenUri);

            $response = Http::asForm()->timeout(15)->post($tokenUri, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ]);
        }

        if (!$response->successful()) {
            throw new \RuntimeException(
                $this->extractError($response->json(), $response->status(), $response->body())
            );
        }

        $token = (string) ($response->json('access_token') ?? '');
        if ($token === '') {
            throw new \RuntimeException('Google OAuth2 response did not contain an access token.');
        }

        if ($useCache && $cacheKey !== '') {
            $ttl = max(60, ((int) ($response->json('expires_in') ?? 3600)) - 120);
            Cache::put($cacheKey, $token, $ttl);
        }

        return $token;
    }

    /**
     * Sign an RS256 JWT assertion using PHP OpenSSL extension.
     *
     * @param string $clientEmail Service account email address.
     * @param string $privateKey  PEM-encoded RSA private key.
     * @param string $audience    OAuth2 token endpoint URL.
     *
     * @return string
     *
     * @throws \RuntimeException When OpenSSL signing fails.
     */
    protected function buildSignedJwt(string $clientEmail, string $privateKey, string $audience): string
    {
        $now = time();
        $header = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claim = $this->base64UrlEncode((string) json_encode([
            'iss'   => $clientEmail,
            'scope' => self::SCOPE,
            'aud'   => $audience,
            'exp'   => $now + 3600,
            'iat'   => $now,
        ]));

        $signingInput = $header . '.' . $claim;
        $signature = '';
        $ok = openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        if (!$ok) {
            throw new \RuntimeException('Failed to sign Google OAuth2 JWT with OpenSSL.');
        }

        return $signingInput . '.' . $this->base64UrlEncode($signature);
    }

    /**
     * Decode and validate the stored Google Service Account JSON payload.
     *
     * @return array<string, string>|null
     */
    protected function parseServiceAccount(): ?array
    {
        return $this->parseServiceAccountString(AnalyticsSetting::getSecret('google_service_account_json'));
    }

    /**
     * Decode and validate a raw Google Service Account JSON string.
     *
     * @param string $raw Raw JSON string.
     *
     * @return array<string, string>|null
     */
    protected function parseServiceAccountString(string $raw): ?array
    {
        if (trim($raw) === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }

        $email = trim((string) ($decoded['client_email'] ?? ''));
        $key = (string) ($decoded['private_key'] ?? '');
        $tokenUri = trim((string) ($decoded['token_uri'] ?? 'https://oauth2.googleapis.com/token'));

        if ($email === '' || !str_contains($key, 'PRIVATE KEY')) {
            return null;
        }

        return [
            'client_email' => $email,
            'private_key'  => $key,
            'token_uri'    => str_starts_with($tokenUri, 'https://') ? $tokenUri : 'https://oauth2.googleapis.com/token',
        ];
    }

    /**
     * Execute a POST request against the GA4 `runReport` endpoint.
     *
     * @param array<string, mixed> $body Request payload.
     *
     * @return array<string, mixed>
     *
     * @throws \RuntimeException When the API request fails.
     */
    protected function runReport(array $body): array
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Google Analytics 4 is not configured.');
        }

        $response = Http::timeout(25)
            ->retry(1, 300, null, false)
            ->withToken($this->getAccessToken())
            ->post(self::API_BASE . '/properties/' . $this->propertyId() . ':runReport', $body);

        if (!$response->successful()) {
            throw new \RuntimeException(
                $this->extractError($response->json(), $response->status(), $response->body())
            );
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    /**
     * Convert GA4 date (`YYYYMMDD`) into ISO date (`YYYY-MM-DD`).
     *
     * @param string $raw Raw GA4 date string.
     *
     * @return string|null
     */
    protected function formatGaDate(string $raw): ?string
    {
        $clean = trim($raw);
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $clean, $m) === 1) {
            return $m[1] . '-' . $m[2] . '-' . $m[3];
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean) === 1) {
            return $clean;
        }

        return null;
    }

    /**
     * Normalize GA4 bounceRate (`0..1` fraction) into percentage (`0..100`).
     *
     * @param float $raw Raw GA4 bounce rate.
     *
     * @return float
     */
    public function normalizeGaBounceRate(float $raw): float
    {
        $pct = $raw <= 1.0 ? ($raw * 100.0) : $raw;

        return round(max(0.0, min(100.0, $pct)), 2);
    }

    /**
     * Encode binary string using URL-safe Base64 without padding.
     *
     * @param string $data Input data.
     *
     * @return string
     */
    protected function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Extract a safe, readable error message from a Google API response.
     *
     * @param mixed  $json   Decoded JSON payload.
     * @param int    $status HTTP status code.
     * @param string $body   Raw response body.
     *
     * @return string
     */
    protected function extractError(mixed $json, int $status, string $body): string
    {
        if (is_array($json)) {
            $message = $json['error']['message'] ?? $json['error_description'] ?? $json['error'] ?? null;
            if (is_string($message) && $message !== '') {
                return AnalyticsSyncLog::redactSecrets("Google API ({$status}): " . $message);
            }
        }

        return AnalyticsSyncLog::redactSecrets("Google API ({$status}): " . mb_substr($body, 0, 300));
    }
}
