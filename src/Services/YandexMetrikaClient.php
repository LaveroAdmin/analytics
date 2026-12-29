<?php

namespace LaveroAdmin\Admin\Analytics\Services;

use Illuminate\Support\Facades\Http;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsDimensionMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsPageMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSyncLog;

/**
 * Pure-HTTP client for Yandex Metrika Management and Reporting API v1.
 */
class YandexMetrikaClient
{
    /**
     * Base URL for Yandex Metrika API v1.
     *
     * @var string
     */
    protected const API_BASE = 'https://api-metrika.yandex.net';

    /**
     * Determine whether Yandex Metrika API credentials are configured.
     *
     * @return bool
     */
    public function isConfigured(): bool
    {
        return $this->counterId() !== '' && $this->oauthToken() !== '';
    }

    /**
     * Retrieve the validated numeric Yandex Metrika counter ID.
     *
     * @return string
     */
    public function counterId(): string
    {
        $raw = trim(AnalyticsSetting::getValue('yandex_counter_id', ''));

        return preg_match('/^\d+$/', $raw) === 1 ? $raw : '';
    }

    /**
     * Retrieve the decrypted Yandex OAuth token.
     *
     * @return string
     */
    protected function oauthToken(): string
    {
        return trim(AnalyticsSetting::getSecret('yandex_oauth_token'));
    }

    /**
     * Extract a numeric Yandex Metrika counter ID from raw digits, a Metrika URL, or embed snippet.
     *
     * @param string $raw Raw counter ID, URL, or JS snippet.
     *
     * @return string
     */
    public static function extractCounterId(string $raw): string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return '';
        }

        if (preg_match('/^\d+$/', $clean) === 1) {
            return $clean;
        }

        if (preg_match('/ym\(\s*(\d{5,12})\s*,/i', $clean, $m) === 1) {
            return $m[1];
        }

        if (preg_match('/mc\.yandex\.ru\/watch\/(\d{5,12})/i', $clean, $m) === 1) {
            return $m[1];
        }

        if (preg_match('/[?&]id=(\d{5,12})\b/i', $clean, $m) === 1) {
            return $m[1];
        }

        return '';
    }

    /**
     * Test connectivity and token validity against the configured or overridden counter credentials.
     *
     * @param string|null $counterIdOverride Optional unsaved counter ID or snippet.
     * @param string|null $tokenOverride     Optional unsaved OAuth token.
     *
     * @return array<string, mixed>
     */
    public function testConnection(?string $counterIdOverride = null, ?string $tokenOverride = null): array
    {
        $counterId = ($counterIdOverride !== null && trim($counterIdOverride) !== '')
            ? static::extractCounterId($counterIdOverride)
            : $this->counterId();

        $token = ($tokenOverride !== null && trim($tokenOverride) !== '')
            ? trim($tokenOverride)
            : $this->oauthToken();

        if ($counterId === '' || $token === '') {
            return [
                'ok'         => false,
                'name'       => null,
                'site'       => null,
                'latency_ms' => 0,
                'error'      => 'Yandex Metrika Counter ID and OAuth token are required.',
            ];
        }

        $start = microtime(true);

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'Authorization' => 'OAuth ' . $token,
                    'Accept'        => 'application/json',
                ])
                ->get(self::API_BASE . '/management/v1/counter/' . $counterId);

            $latency = (int) round((microtime(true) - $start) * 1000);

            if (!$response->successful()) {
                return [
                    'ok'         => false,
                    'name'       => null,
                    'site'       => null,
                    'latency_ms' => $latency,
                    'error'      => $this->extractError($response->json(), $response->status(), $response->body()),
                ];
            }

            $counter = $response->json('counter') ?? [];

            return [
                'ok'         => true,
                'name'       => is_array($counter) ? ($counter['name'] ?? null) : null,
                'site'       => is_array($counter) ? ($counter['site'] ?? null) : null,
                'latency_ms' => $latency,
                'error'      => null,
            ];
        } catch (\Throwable $e) {
            return [
                'ok'         => false,
                'name'       => null,
                'site'       => null,
                'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                'error'      => AnalyticsSyncLog::redactSecrets($e->getMessage()),
            ];
        }
    }

    /**
     * Fetch the list of Yandex Metrika counters available to the OAuth token.
     *
     * @param string|null $tokenOverride Optional unsaved OAuth token.
     *
     * @return array<string, mixed>
     */
    public function fetchCounters(?string $tokenOverride = null): array
    {
        $token = ($tokenOverride !== null && trim($tokenOverride) !== '')
            ? trim($tokenOverride)
            : $this->oauthToken();

        if ($token === '') {
            return [
                'ok'       => false,
                'counters' => [],
                'error'    => $this->t('err_ym_token_required', 'Yandex OAuth token is required.'),
            ];
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'Authorization' => 'OAuth ' . $token,
                    'Accept'        => 'application/json',
                ])
                ->get(self::API_BASE . '/management/v1/counters', [
                    'per_page' => 50,
                ]);

            if (!$response->successful()) {
                return [
                    'ok'       => false,
                    'counters' => [],
                    'error'    => $this->extractError($response->json(), $response->status(), $response->body()),
                ];
            }

            $counters = [];
            foreach ((array) ($response->json('counters') ?? []) as $item) {
                if (!is_array($item) || empty($item['id'])) {
                    continue;
                }
                $counters[] = [
                    'id'     => (string) $item['id'],
                    'name'   => (string) ($item['name'] ?? ('Counter ' . $item['id'])),
                    'site'   => (string) ($item['site'] ?? ''),
                    'status' => (string) ($item['status'] ?? ''),
                ];
            }

            return [
                'ok'       => true,
                'counters' => $counters,
                'error'    => null,
            ];
        } catch (\Throwable $e) {
            return [
                'ok'       => false,
                'counters' => [],
                'error'    => AnalyticsSyncLog::redactSecrets($e->getMessage()),
            ];
        }
    }

    /**
     * Resolve a localized message with safe fallback for standalone CLI usage.
     *
     * @param string $key     Translation key under `lavero-admin-analytics::analytics`.
     * @param string $default English fallback text.
     *
     * @return string
     */
    protected function t(string $key, string $default): string
    {
        if (!function_exists('trans')) {
            return $default;
        }
        $full = 'lavero-admin-analytics::analytics.' . $key;
        $val = trans($full);

        return ($val !== $full && is_string($val)) ? $val : $default;
    }

    /**
     * Fetch goals defined on the Yandex Metrika counter.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws \RuntimeException When the API request fails.
     */
    public function fetchGoals(): array
    {
        $payload = $this->request('/management/v1/counter/' . $this->counterId() . '/goals');
        $goals = $payload['goals'] ?? [];

        if (!is_array($goals)) {
            return [];
        }

        $result = [];
        foreach ($goals as $goal) {
            if (!is_array($goal) || empty($goal['id'])) {
                continue;
            }

            $target = null;
            $conditions = $goal['conditions'] ?? [];
            if (is_array($conditions)) {
                foreach ($conditions as $condition) {
                    if (is_array($condition) && !empty($condition['url'])) {
                        $target = (string) $condition['url'];
                        break;
                    }
                }
            }

            $result[] = [
                'id'     => (string) $goal['id'],
                'name'   => (string) ($goal['name'] ?? ('Goal ' . $goal['id'])),
                'type'   => (string) ($goal['type'] ?? 'custom'),
                'target' => $target,
            ];
        }

        return $result;
    }

    /**
     * Fetch daily aggregate metrics for the requested period.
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
        $params = [
            'ids'        => $this->counterId(),
            'date1'      => $dateFrom,
            'date2'      => $dateTo,
            'dimensions' => 'ym:s:date',
            'metrics'    => 'ym:s:visits,ym:s:users,ym:s:newUsers,ym:s:pageviews,ym:s:bounceRate,ym:s:avgVisitDurationSeconds,ym:s:pageDepth,ym:s:sumGoalReachesAny',
            'sort'       => 'ym:s:date',
            'limit'      => 1000,
            'accuracy'   => 'full',
        ];

        $payload = $this->request('/stat/v1/data', $params);
        $rows = [];

        foreach ((array) ($payload['data'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $date = (string) ($item['dimensions'][0]['name'] ?? '');
            if ($date === '') {
                continue;
            }

            $metrics = (array) ($item['metrics'] ?? []);

            $rows[] = [
                'date'         => $date,
                'visits'       => (int) round((float) ($metrics[0] ?? 0)),
                'users'        => (int) round((float) ($metrics[1] ?? 0)),
                'new_users'    => (int) round((float) ($metrics[2] ?? 0)),
                'pageviews'    => (int) round((float) ($metrics[3] ?? 0)),
                'bounce_rate'  => $this->clampPercent((float) ($metrics[4] ?? 0)),
                'avg_duration' => max(0.0, round((float) ($metrics[5] ?? 0), 2)),
                'page_depth'   => max(0.0, round((float) ($metrics[6] ?? 0), 2)),
                'conversions'  => (int) round((float) ($metrics[7] ?? 0)),
                'revenue'      => 0.0,
            ];
        }

        return $rows;
    }

    /**
     * Fetch daily per-URL page metrics by combining hits (pageviews/users) and sessions (bounce/duration/goals).
     *
     * @param string $dateFrom Start date (`Y-m-d`).
     * @param string $dateTo   End date (`Y-m-d`).
     * @param int    $limit    Maximum rows per query.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws \RuntimeException When the API request fails.
     */
    public function fetchPageMetrics(string $dateFrom, string $dateTo, int $limit = 500): array
    {
        $limit = max(50, min(2000, $limit));
        $merged = [];

        $hitsPayload = $this->request('/stat/v1/data', [
            'ids'        => $this->counterId(),
            'date1'      => $dateFrom,
            'date2'      => $dateTo,
            'dimensions' => 'ym:pv:date,ym:pv:URLPathFull',
            'metrics'    => 'ym:pv:pageviews,ym:pv:users',
            'sort'       => '-ym:pv:pageviews',
            'limit'      => $limit,
            'accuracy'   => 'full',
        ]);

        foreach ((array) ($hitsPayload['data'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $date = (string) ($item['dimensions'][0]['name'] ?? '');
            $rawUrl = (string) ($item['dimensions'][1]['name'] ?? '');
            if ($date === '' || $rawUrl === '') {
                continue;
            }

            $path = AnalyticsPageMetric::normalizePath($rawUrl);
            $hash = sha1($path);
            $key = $date . '|' . $hash;
            $metrics = (array) ($item['metrics'] ?? []);

            if (!isset($merged[$key])) {
                $merged[$key] = [
                    'date'         => $date,
                    'path_hash'    => $hash,
                    'path'         => $path,
                    'page_title'   => null,
                    'pageviews'    => 0,
                    'visits'       => 0,
                    'users'        => 0,
                    'entrances'    => 0,
                    'bounce_rate'  => 0.0,
                    'avg_duration' => 0.0,
                    'conversions'  => 0,
                ];
            }

            $merged[$key]['pageviews'] += (int) round((float) ($metrics[0] ?? 0));
            $merged[$key]['users'] = max($merged[$key]['users'], (int) round((float) ($metrics[1] ?? 0)));
        }

        // Enrich landing pages with session-level bounce rate, duration, and goal reaches.
        $sessionsPayload = $this->request('/stat/v1/data', [
            'ids'        => $this->counterId(),
            'date1'      => $dateFrom,
            'date2'      => $dateTo,
            'dimensions' => 'ym:s:date,ym:s:startURLPathFull',
            'metrics'    => 'ym:s:visits,ym:s:bounceRate,ym:s:avgVisitDurationSeconds,ym:s:sumGoalReachesAny',
            'sort'       => '-ym:s:visits',
            'limit'      => $limit,
            'accuracy'   => 'full',
        ]);

        foreach ((array) ($sessionsPayload['data'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $date = (string) ($item['dimensions'][0]['name'] ?? '');
            $rawUrl = (string) ($item['dimensions'][1]['name'] ?? '');
            if ($date === '' || $rawUrl === '') {
                continue;
            }

            $path = AnalyticsPageMetric::normalizePath($rawUrl);
            $hash = sha1($path);
            $key = $date . '|' . $hash;
            $metrics = (array) ($item['metrics'] ?? []);

            $visits = (int) round((float) ($metrics[0] ?? 0));
            $bounce = $this->clampPercent((float) ($metrics[1] ?? 0));
            $duration = max(0.0, round((float) ($metrics[2] ?? 0), 2));
            $conversions = (int) round((float) ($metrics[3] ?? 0));

            if (!isset($merged[$key])) {
                $merged[$key] = [
                    'date'         => $date,
                    'path_hash'    => $hash,
                    'path'         => $path,
                    'page_title'   => null,
                    'pageviews'    => $visits,
                    'visits'       => $visits,
                    'users'        => 0,
                    'entrances'    => $visits,
                    'bounce_rate'  => $bounce,
                    'avg_duration' => $duration,
                    'conversions'  => $conversions,
                ];
                continue;
            }

            $prevVisits = $merged[$key]['visits'];
            $totalVisits = $prevVisits + $visits;
            if ($totalVisits > 0) {
                $merged[$key]['bounce_rate'] = round(
                    (($merged[$key]['bounce_rate'] * $prevVisits) + ($bounce * $visits)) / $totalVisits,
                    2
                );
                $merged[$key]['avg_duration'] = round(
                    (($merged[$key]['avg_duration'] * $prevVisits) + ($duration * $visits)) / $totalVisits,
                    2
                );
            }
            $merged[$key]['visits'] = $totalVisits;
            $merged[$key]['entrances'] += $visits;
            $merged[$key]['conversions'] += $conversions;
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
            return $this->fetchGoalReachMetrics($dateFrom, $dateTo);
        }

        $map = [
            AnalyticsDimensionMetric::TYPE_CHANNEL       => 'ym:s:lastsignTrafficSource',
            AnalyticsDimensionMetric::TYPE_SOURCE        => 'ym:s:lastsignReferalSource',
            AnalyticsDimensionMetric::TYPE_UTM_CAMPAIGN  => 'ym:s:lastsignUTMCampaign',
            AnalyticsDimensionMetric::TYPE_SEARCH_PHRASE => 'ym:s:lastsignSearchPhrase',
            AnalyticsDimensionMetric::TYPE_DEVICE        => 'ym:s:deviceCategory',
            AnalyticsDimensionMetric::TYPE_BROWSER       => 'ym:s:browser',
            AnalyticsDimensionMetric::TYPE_OS            => 'ym:s:operatingSystemRoot',
            AnalyticsDimensionMetric::TYPE_COUNTRY       => 'ym:s:regionCountry',
            AnalyticsDimensionMetric::TYPE_CITY          => 'ym:s:regionCity',
        ];

        $ymDimension = $map[$dimensionType] ?? null;
        if ($ymDimension === null) {
            return [];
        }

        $limit = max(20, min(1000, $limit));

        $payload = $this->request('/stat/v1/data', [
            'ids'        => $this->counterId(),
            'date1'      => $dateFrom,
            'date2'      => $dateTo,
            'dimensions' => 'ym:s:date,' . $ymDimension,
            'metrics'    => 'ym:s:visits,ym:s:users,ym:s:pageviews,ym:s:bounceRate,ym:s:avgVisitDurationSeconds,ym:s:sumGoalReachesAny',
            'sort'       => '-ym:s:visits',
            'limit'      => $limit,
            'accuracy'   => 'full',
        ]);

        $merged = [];
        foreach ((array) ($payload['data'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $date = (string) ($item['dimensions'][0]['name'] ?? '');
            $dimObj = $item['dimensions'][1] ?? [];
            $rawName = trim((string) (is_array($dimObj) ? ($dimObj['name'] ?? $dimObj['id'] ?? '') : ''));
            if ($date === '' || $rawName === '') {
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
            $metrics = (array) ($item['metrics'] ?? []);

            $visits = (int) round((float) ($metrics[0] ?? 0));
            $users = (int) round((float) ($metrics[1] ?? 0));
            $pageviews = (int) round((float) ($metrics[2] ?? 0));
            $bounce = $this->clampPercent((float) ($metrics[3] ?? 0));
            $duration = max(0.0, round((float) ($metrics[4] ?? 0), 2));
            $conversions = (int) round((float) ($metrics[5] ?? 0));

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
                    'revenue'         => 0.0,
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
        }

        return array_values($merged);
    }

    /**
     * Fetch daily goal reaches for all counter goals (up to 15 active goals per API call).
     *
     * @param string $dateFrom Start date (`Y-m-d`).
     * @param string $dateTo   End date (`Y-m-d`).
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws \RuntimeException When the API request fails.
     */
    protected function fetchGoalReachMetrics(string $dateFrom, string $dateTo): array
    {
        $goals = $this->fetchGoals();
        if (empty($goals)) {
            return [];
        }

        $rows = [];
        foreach (array_chunk($goals, 10) as $chunk) {
            $metricsList = [];
            foreach ($chunk as $goal) {
                $id = preg_replace('/\D/', '', (string) $goal['id']);
                if ($id !== '') {
                    $metricsList[] = 'ym:s:goal' . $id . 'reaches';
                }
            }

            if (empty($metricsList)) {
                continue;
            }

            $payload = $this->request('/stat/v1/data', [
                'ids'        => $this->counterId(),
                'date1'      => $dateFrom,
                'date2'      => $dateTo,
                'dimensions' => 'ym:s:date',
                'metrics'    => implode(',', $metricsList),
                'sort'       => 'ym:s:date',
                'limit'      => 1000,
                'accuracy'   => 'full',
            ]);

            foreach ((array) ($payload['data'] ?? []) as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $date = (string) ($item['dimensions'][0]['name'] ?? '');
                if ($date === '') {
                    continue;
                }

                $metrics = (array) ($item['metrics'] ?? []);
                foreach ($chunk as $idx => $goal) {
                    $reaches = (int) round((float) ($metrics[$idx] ?? 0));
                    if ($reaches <= 0) {
                        continue;
                    }

                    $goalKey = (string) $goal['id'];
                    $rows[] = [
                        'date'            => $date,
                        'dimension_type'  => AnalyticsDimensionMetric::TYPE_GOAL,
                        'dimension_hash'  => AnalyticsDimensionMetric::dimensionHash($goalKey),
                        'dimension_key'   => $goalKey,
                        'dimension_label' => mb_substr((string) $goal['name'], 0, 255),
                        'visits'          => 0,
                        'users'           => 0,
                        'pageviews'       => 0,
                        'bounce_rate'     => 0.0,
                        'avg_duration'    => 0.0,
                        'conversions'     => $reaches,
                        'revenue'         => 0.0,
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * Perform an authenticated GET request against the Yandex Metrika API.
     *
     * @param string               $path   Relative API endpoint path.
     * @param array<string, mixed> $params Query parameters.
     *
     * @return array<string, mixed>
     *
     * @throws \RuntimeException When the HTTP request fails or returns an error status.
     */
    protected function request(string $path, array $params = []): array
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Yandex Metrika is not configured.');
        }

        $response = Http::timeout(25)
            ->retry(1, 300, null, false)
            ->withHeaders([
                'Authorization' => 'OAuth ' . $this->oauthToken(),
                'Accept'        => 'application/json',
            ])
            ->get(self::API_BASE . $path, $params);

        if (!$response->successful()) {
            throw new \RuntimeException(
                $this->extractError($response->json(), $response->status(), $response->body())
            );
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    /**
     * Extract a safe, readable error message from a Yandex API response.
     *
     * @param mixed  $json   Decoded JSON payload.
     * @param int    $status HTTP status code.
     * @param string $body   Raw response body.
     *
     * @return string
     */
    protected function extractError(mixed $json, int $status, string $body): string
    {
        if (is_array($json) && !empty($json['message'])) {
            return AnalyticsSyncLog::redactSecrets("Yandex API ({$status}): " . (string) $json['message']);
        }

        return AnalyticsSyncLog::redactSecrets("Yandex API ({$status}): " . mb_substr($body, 0, 300));
    }

    /**
     * Clamp a percentage value into `[0, 100]`.
     *
     * @param float $value Raw percentage.
     *
     * @return float
     */
    protected function clampPercent(float $value): float
    {
        return round(max(0.0, min(100.0, $value)), 2);
    }
}
