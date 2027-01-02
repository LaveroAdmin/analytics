<?php

namespace LaveroAdmin\Admin\Analytics\Services;

use Carbon\Carbon;
use Illuminate\Support\Str;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsDailyMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsDimensionMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsGoal;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsPageMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSyncLog;

/**
 * Orchestrates periodic and manual synchronization from Yandex Metrika and Google Analytics 4.
 */
class AnalyticsSyncService
{
    /**
     * Yandex Metrika API client.
     *
     * @var YandexMetrikaClient
     */
    protected YandexMetrikaClient $yandex;

    /**
     * Google Analytics 4 API client.
     *
     * @var GoogleAnalyticsClient
     */
    protected GoogleAnalyticsClient $google;

    /**
     * Content correlation service.
     *
     * @var ContentCorrelationService
     */
    protected ContentCorrelationService $content;

    /**
     * Construct the synchronization service.
     *
     * @param YandexMetrikaClient       $yandex  Yandex Metrika client.
     * @param GoogleAnalyticsClient     $google  Google Analytics 4 client.
     * @param ContentCorrelationService $content Content correlation service.
     */
    public function __construct(
        YandexMetrikaClient $yandex,
        GoogleAnalyticsClient $google,
        ContentCorrelationService $content
    ) {
        $this->yandex = $yandex;
        $this->google = $google;
        $this->content = $content;
    }

    /**
     * Synchronize daily, page, and dimension metrics for one or both providers.
     *
     * @param string      $provider Provider filter (`all`, `yandex`, or `google`).
     * @param string|null $dateFrom Start date (`Y-m-d`).
     * @param string|null $dateTo   End date (`Y-m-d`).
     * @param string      $trigger  Execution trigger (`manual` or `cron`).
     *
     * @return AnalyticsSyncLog
     */
    public function sync(string $provider = 'all', ?string $dateFrom = null, ?string $dateTo = null, string $trigger = 'manual'): AnalyticsSyncLog
    {
        $provider = in_array($provider, ['all', 'yandex', 'google'], true) ? $provider : 'all';
        $defaultDays = max(1, min(365, AnalyticsSetting::getInt('sync_days_default', 30)));

        $to = $this->normalizeDate($dateTo) ?? Carbon::today()->format('Y-m-d');
        $from = $this->normalizeDate($dateFrom) ?? Carbon::today()->subDays($defaultDays - 1)->format('Y-m-d');
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $startedAt = now();
        $timerStart = microtime(true);

        $log = AnalyticsSyncLog::create([
            'provider'    => $provider,
            'trigger'     => $trigger,
            'date_from'   => $from,
            'date_to'     => $to,
            'status'      => 'running',
            'rows_synced' => 0,
            'duration_ms' => 0,
            'started_at'  => $startedAt,
        ]);

        $targets = $provider === 'all' ? ['yandex', 'google'] : [$provider];
        $totalRows = 0;
        $details = [];
        $errors = [];
        $anySuccess = false;

        $pageLimit = max(50, min(2000, AnalyticsSetting::getInt('sync_page_limit', 500)));
        $dimensionLimit = max(20, min(1000, AnalyticsSetting::getInt('sync_dimension_limit', 200)));

        foreach ($targets as $target) {
            if (!AnalyticsSetting::isProviderEnabled($target)) {
                $details[$target] = ['status' => 'skipped', 'reason' => 'Disabled'];
                continue;
            }

            $client = $target === 'yandex' ? $this->yandex : $this->google;
            if (!$client->isConfigured()) {
                $details[$target] = ['status' => 'skipped', 'reason' => 'Not configured'];
                continue;
            }

            try {
                $providerRows = $this->syncProvider($target, $client, $from, $to, $pageLimit, $dimensionLimit);
                $totalRows += $providerRows['total'];
                $warnings = (array) ($providerRows['warnings'] ?? []);
                $details[$target] = array_merge(['status' => empty($warnings) ? 'success' : 'partial'], $providerRows);
                $anySuccess = true;
                if (!empty($warnings)) {
                    $parts = [];
                    foreach ($warnings as $step => $warnMsg) {
                        $parts[] = "{$step}: {$warnMsg}";
                    }
                    $errors[] = strtoupper($target) . ' (' . implode('; ', $parts) . ')';
                }
            } catch (\Throwable $e) {
                $msg = AnalyticsSyncLog::redactSecrets($e->getMessage());
                $details[$target] = ['status' => 'error', 'error' => $msg];
                $errors[] = strtoupper($target) . ': ' . $msg;
            }
        }

        if ($anySuccess && AnalyticsSetting::getBool('sync_auto_match_content', true)) {
            try {
                $matchStats = $this->content->matchAll();
                $details['content_match'] = $matchStats;
            } catch (\Throwable $e) {
                $details['content_match'] = ['error' => AnalyticsSyncLog::redactSecrets($e->getMessage())];
            }
        }

        $status = 'success';
        if (!$anySuccess && !empty($errors)) {
            $status = 'failed';
        } elseif (!$anySuccess && empty($errors)) {
            $status = 'skipped';
        } elseif (!empty($errors)) {
            $status = 'partial';
        }

        $log->update([
            'status'      => $status,
            'rows_synced' => $totalRows,
            'duration_ms' => (int) round((microtime(true) - $timerStart) * 1000),
            'message'     => !empty($errors)
                ? implode(' | ', $errors)
                : ($status === 'skipped'
                    ? $this->t('sync_msg_skipped', [], 'No providers configured for synchronization.')
                    : $this->t('sync_msg_ok', ['rows' => $totalRows], "Synced {$totalRows} rows.")),
            'details'     => $details,
            'finished_at' => now(),
        ]);

        return $log;
    }

    /**
     * Fetch and upsert all metric tables for a single provider.
     *
     * @param string                                    $provider       Provider code (`yandex` or `google`).
     * @param YandexMetrikaClient|GoogleAnalyticsClient $client         API client instance.
     * @param string                                    $dateFrom       Start date (`Y-m-d`).
     * @param string                                    $dateTo         End date (`Y-m-d`).
     * @param int                                       $pageLimit      Max page rows.
     * @param int                                       $dimensionLimit Max dimension rows.
     *
     * @return array<string, mixed>
     *
     * @throws \RuntimeException When every sub-report fails for the provider.
     */
    protected function syncProvider(
        string $provider,
        YandexMetrikaClient|GoogleAnalyticsClient $client,
        string $dateFrom,
        string $dateTo,
        int $pageLimit,
        int $dimensionLimit
    ): array {
        $now = now()->toDateTimeString();
        $dailyRows = [];
        $pageRows = [];
        $dimCount = 0;
        $succeededSteps = 0;
        $warnings = [];

        // 1. Daily metrics
        try {
            $daily = $client->fetchDailyMetrics($dateFrom, $dateTo);
            foreach ($daily as $row) {
                $dailyRows[] = [
                    'date'         => $row['date'],
                    'provider'     => $provider,
                    'visits'       => (int) $row['visits'],
                    'users'        => (int) $row['users'],
                    'new_users'    => (int) $row['new_users'],
                    'pageviews'    => (int) $row['pageviews'],
                    'bounce_rate'  => (float) $row['bounce_rate'],
                    'avg_duration' => (float) $row['avg_duration'],
                    'page_depth'   => (float) $row['page_depth'],
                    'conversions'  => (int) $row['conversions'],
                    'revenue'      => (float) $row['revenue'],
                    'extra'        => null,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ];
            }

            foreach (array_chunk($dailyRows, 250) as $chunk) {
                AnalyticsDailyMetric::upsert(
                    $chunk,
                    ['date', 'provider'],
                    ['visits', 'users', 'new_users', 'pageviews', 'bounce_rate', 'avg_duration', 'page_depth', 'conversions', 'revenue', 'updated_at']
                );
            }
            $succeededSteps++;
        } catch (\Throwable $e) {
            $warnings['daily'] = AnalyticsSyncLog::redactSecrets($e->getMessage());
        }

        // 2. Page metrics
        try {
            $pages = $client->fetchPageMetrics($dateFrom, $dateTo, $pageLimit);
            foreach ($pages as $row) {
                $pageRows[] = [
                    'date'         => $row['date'],
                    'provider'     => $provider,
                    'path_hash'    => $row['path_hash'],
                    'path'         => $row['path'],
                    'page_title'   => $row['page_title'],
                    'pageviews'    => (int) $row['pageviews'],
                    'visits'       => (int) $row['visits'],
                    'users'        => (int) $row['users'],
                    'entrances'    => (int) $row['entrances'],
                    'bounce_rate'  => (float) $row['bounce_rate'],
                    'avg_duration' => (float) $row['avg_duration'],
                    'conversions'  => (int) $row['conversions'],
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ];
            }

            foreach (array_chunk($pageRows, 250) as $chunk) {
                AnalyticsPageMetric::upsert(
                    $chunk,
                    ['date', 'provider', 'path_hash'],
                    ['path', 'page_title', 'pageviews', 'visits', 'users', 'entrances', 'bounce_rate', 'avg_duration', 'conversions', 'updated_at']
                );
            }
            $succeededSteps++;
        } catch (\Throwable $e) {
            $warnings['pages'] = AnalyticsSyncLog::redactSecrets($e->getMessage());
        }

        // 3. Dimension metrics
        foreach (AnalyticsDimensionMetric::ALL_TYPES as $type) {
            if ($provider === 'google' && $type === AnalyticsDimensionMetric::TYPE_SEARCH_PHRASE) {
                continue;
            }

            try {
                $dims = $client->fetchDimensionMetrics($dateFrom, $dateTo, $type, $dimensionLimit);
                $dimRows = [];
                foreach ($dims as $row) {
                    $dimRows[] = [
                        'date'            => $row['date'],
                        'provider'        => $provider,
                        'dimension_type'  => $row['dimension_type'],
                        'dimension_hash'  => $row['dimension_hash'],
                        'dimension_key'   => $row['dimension_key'],
                        'dimension_label' => $row['dimension_label'],
                        'visits'          => (int) $row['visits'],
                        'users'           => (int) $row['users'],
                        'pageviews'       => (int) $row['pageviews'],
                        'bounce_rate'     => (float) $row['bounce_rate'],
                        'avg_duration'    => (float) $row['avg_duration'],
                        'conversions'     => (int) $row['conversions'],
                        'revenue'         => (float) $row['revenue'],
                        'created_at'      => $now,
                        'updated_at'      => $now,
                    ];
                }

                foreach (array_chunk($dimRows, 250) as $chunk) {
                    AnalyticsDimensionMetric::upsert(
                        $chunk,
                        ['date', 'provider', 'dimension_type', 'dimension_hash'],
                        ['dimension_key', 'dimension_label', 'visits', 'users', 'pageviews', 'bounce_rate', 'avg_duration', 'conversions', 'revenue', 'updated_at']
                    );
                }

                $dimCount += count($dimRows);
                $succeededSteps++;
            } catch (\Throwable $e) {
                $warnings['dim:' . $type] = AnalyticsSyncLog::redactSecrets($e->getMessage());
            }
        }

        if ($succeededSteps === 0 && !empty($warnings)) {
            $firstError = reset($warnings);
            throw new \RuntimeException(is_string($firstError) ? $firstError : 'All provider reports failed.');
        }

        return [
            'daily'      => count($dailyRows),
            'pages'      => count($pageRows),
            'dimensions' => $dimCount,
            'total'      => count($dailyRows) + count($pageRows) + $dimCount,
            'warnings'   => $warnings,
        ];
    }

    /**
     * Import Yandex Metrika counter goals into the unified `analytics_goals` table.
     *
     * @return array<string, mixed>
     */
    public function importYandexGoals(): array
    {
        if (!$this->yandex->isConfigured()) {
            return ['ok' => false, 'imported' => 0, 'error' => $this->t('err_ym_not_configured', [], 'Yandex Metrika is not configured.')];
        }

        try {
            $goals = $this->yandex->fetchGoals();
            $imported = 0;

            foreach ($goals as $goal) {
                $goalId = (string) $goal['id'];
                $existing = AnalyticsGoal::where('yandex_goal_id', $goalId)->first();

                if ($existing) {
                    $existing->update([
                        'name'               => $existing->name ?: $goal['name'],
                        'yandex_goal_target' => $existing->yandex_goal_target ?: $goal['target'],
                    ]);
                    continue;
                }

                $baseSlug = Str::slug((string) $goal['name'], '_');
                if ($baseSlug === '') {
                    $baseSlug = 'ym_goal_' . $goalId;
                }
                $slug = mb_substr($baseSlug, 0, 72);
                if (AnalyticsGoal::where('slug', $slug)->exists()) {
                    $slug = mb_substr($slug, 0, 60) . '_' . mb_substr($goalId, -8);
                }

                AnalyticsGoal::create([
                    'name'               => mb_substr((string) $goal['name'], 0, 120),
                    'slug'               => $slug,
                    'yandex_goal_id'     => $goalId,
                    'yandex_goal_target' => $goal['target'] ? mb_substr((string) $goal['target'], 0, 120) : null,
                    'category'           => mb_substr((string) ($goal['type'] ?? 'custom'), 0, 64),
                    'is_active'          => true,
                ]);
                $imported++;
            }

            AnalyticsGoal::flushCache();

            return ['ok' => true, 'imported' => $imported, 'total' => count($goals), 'error' => null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'imported' => 0, 'error' => AnalyticsSyncLog::redactSecrets($e->getMessage())];
        }
    }

    /**
     * Resolve a localized message with safe fallback for standalone CLI contexts.
     *
     * @param string               $key     Translation key suffix.
     * @param array<string, mixed> $replace Placeholder replacements.
     * @param string               $default English fallback string.
     *
     * @return string
     */
    protected function t(string $key, array $replace, string $default): string
    {
        if (!function_exists('trans')) {
            return $default;
        }
        $full = 'lavero-admin-analytics::analytics.' . $key;
        $val = trans($full, $replace);

        return ($val !== $full && is_string($val)) ? $val : $default;
    }

    /**
     * Validate and normalize a date string into `Y-m-d`.
     *
     * @param string|null $date Candidate date string.
     *
     * @return string|null
     */
    protected function normalizeDate(?string $date): ?string
    {
        if ($date === null || trim($date) === '') {
            return null;
        }

        try {
            return Carbon::parse($date)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
