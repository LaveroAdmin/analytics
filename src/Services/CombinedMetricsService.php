<?php

namespace LaveroAdmin\Admin\Analytics\Services;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Schema;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsAnnotation;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsDailyMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsDimensionMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsGoal;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsPageMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSyncLog;

/**
 * Aggregation, comparison, site health scoring, and automated insights engine across YM & GA4.
 */
class CombinedMetricsService
{
    /**
     * Supported combined aggregation strategies.
     *
     * @var array<int, string>
     */
    public const STRATEGIES = ['smart', 'average', 'sum', 'primary_fallback'];

    /**
     * Supported report view modes.
     *
     * @var array<int, string>
     */
    public const MODES = ['combined', 'compare', 'yandex', 'google'];

    /**
     * Resolve current and matching previous date periods from request parameters.
     *
     * @param int|string|null $preset Days preset (`7`, `14`, `30`, `90`, `365`).
     * @param string|null     $from   Optional explicit start date (`Y-m-d`).
     * @param string|null     $to     Optional explicit end date (`Y-m-d`).
     *
     * @return array<string, mixed>
     */
    public function resolvePeriod(int|string|null $preset = 30, ?string $from = null, ?string $to = null): array
    {
        $end = Carbon::today();
        $start = null;

        if ($from !== null && $to !== null && trim($from) !== '' && trim($to) !== '') {
            try {
                $start = Carbon::parse($from)->startOfDay();
                $end = Carbon::parse($to)->startOfDay();
                if ($start->gt($end)) {
                    [$start, $end] = [$end, $start];
                }
            } catch (\Throwable) {
                $start = null;
            }
        }

        if ($start === null) {
            $days = in_array((int) $preset, [7, 14, 30, 90, 365], true) ? (int) $preset : 30;
            $end = Carbon::today();
            $start = Carbon::today()->subDays($days - 1);
            $activePreset = (string) $days;
        } else {
            $days = max(1, (int) $start->diffInDays($end) + 1);
            $activePreset = ($end->isSameDay(Carbon::today()) && in_array($days, [7, 14, 30, 90, 365], true))
                ? (string) $days
                : 'custom';
        }

        $prevEnd = $start->copy()->subDay();
        $prevStart = $prevEnd->copy()->subDays($days - 1);

        return [
            'from'      => $start->format('Y-m-d'),
            'to'        => $end->format('Y-m-d'),
            'prev_from' => $prevStart->format('Y-m-d'),
            'prev_to'   => $prevEnd->format('Y-m-d'),
            'days'      => $days,
            'preset'    => $activePreset,
        ];
    }

    /**
     * Resolve a valid aggregation strategy code.
     *
     * @param string|null $strategy Requested strategy.
     *
     * @return string
     */
    public function resolveStrategy(?string $strategy = null): string
    {
        $candidate = $strategy ?: AnalyticsSetting::getValue('combined_strategy', 'smart');

        return in_array($candidate, self::STRATEGIES, true) ? $candidate : 'smart';
    }

    /**
     * Resolve a valid view mode code.
     *
     * @param string|null $mode Requested mode.
     *
     * @return string
     */
    public function resolveMode(?string $mode = null): string
    {
        $single = AnalyticsSetting::singleEnabledProvider();
        if ($single !== null) {
            return $single;
        }

        return in_array((string) $mode, self::MODES, true) ? (string) $mode : 'combined';
    }

    /**
     * Combine Yandex and Google metrics for a single data point or total bucket.
     *
     * @param array<string, mixed>|null $ym       Yandex metric row or null when absent.
     * @param array<string, mixed>|null $ga       Google metric row or null when absent.
     * @param string                    $strategy Aggregation strategy (`smart`, `average`, `sum`, `primary_fallback`).
     * @param string                    $primary  Primary provider for `primary_fallback` strategy.
     *
     * @return array<string, float|int|string>
     */
    public static function combinePair(
        ?array $ym,
        ?array $ga,
        string $strategy = 'smart',
        string $primary = 'yandex'
    ): array {
        $hasYm = $ym !== null && (
            ((int) ($ym['visits'] ?? 0) > 0)
            || ((int) ($ym['users'] ?? 0) > 0)
            || ((int) ($ym['pageviews'] ?? 0) > 0)
            || ((int) ($ym['conversions'] ?? 0) > 0)
        );
        $hasGa = $ga !== null && (
            ((int) ($ga['visits'] ?? 0) > 0)
            || ((int) ($ga['users'] ?? 0) > 0)
            || ((int) ($ga['pageviews'] ?? 0) > 0)
            || ((int) ($ga['conversions'] ?? 0) > 0)
        );

        if (!$hasYm && !$hasGa) {
            return [
                'visits'          => 0,
                'users'           => 0,
                'new_users'       => 0,
                'pageviews'       => 0,
                'bounce_rate'     => 0.0,
                'avg_duration'    => 0.0,
                'page_depth'      => 0.0,
                'conversions'     => 0,
                'revenue'         => 0.0,
                'conversion_rate' => 0.0,
                'source_used'     => 'none',
            ];
        }

        if ($hasYm && !$hasGa) {
            return self::finalizeBucket($ym, 'yandex');
        }
        if ($hasGa && !$hasYm) {
            return self::finalizeBucket($ga, 'google');
        }

        // Both providers have data.
        if ($strategy === 'primary_fallback') {
            return $primary === 'google'
                ? self::finalizeBucket($ga, 'google')
                : self::finalizeBucket($ym, 'yandex');
        }

        $ymV = (float) ($ym['visits'] ?? 0);
        $gaV = (float) ($ga['visits'] ?? 0);
        $wTotal = $ymV + $gaV;

        $weighted = static function (string $field) use ($ym, $ga, $ymV, $gaV, $wTotal): float {
            $a = (float) ($ym[$field] ?? 0);
            $b = (float) ($ga[$field] ?? 0);
            if ($wTotal <= 0) {
                return ($a + $b) / 2.0;
            }

            return (($a * $ymV) + ($b * $gaV)) / $wTotal;
        };

        $combineVolume = static function (string $field) use ($ym, $ga, $strategy): int {
            $a = (float) ($ym[$field] ?? 0);
            $b = (float) ($ga[$field] ?? 0);

            return match ($strategy) {
                'sum'     => (int) round($a + $b),
                'average' => (int) round(($a + $b) / 2.0),
                default   => (int) round(max($a, $b)), // smart: avoids double-counting the same visitor
            };
        };

        $visits = $combineVolume('visits');
        $users = $combineVolume('users');
        $newUsers = $combineVolume('new_users');
        $pageviews = $combineVolume('pageviews');
        $conversions = $combineVolume('conversions');
        $revenue = match ($strategy) {
            'sum'     => round((float) ($ym['revenue'] ?? 0) + (float) ($ga['revenue'] ?? 0), 2),
            'average' => round(((float) ($ym['revenue'] ?? 0) + (float) ($ga['revenue'] ?? 0)) / 2.0, 2),
            default   => round(max((float) ($ym['revenue'] ?? 0), (float) ($ga['revenue'] ?? 0)), 2),
        };

        $bounceRate = round(max(0.0, min(100.0, $weighted('bounce_rate'))), 2);
        $avgDuration = round(max(0.0, $weighted('avg_duration')), 2);
        $pageDepth = $visits > 0 ? round($pageviews / $visits, 2) : round(max(0.0, $weighted('page_depth')), 2);
        $cr = $visits > 0 ? round(($conversions / $visits) * 100, 2) : 0.0;

        return [
            'visits'          => $visits,
            'users'           => $users,
            'new_users'       => $newUsers,
            'pageviews'       => $pageviews,
            'bounce_rate'     => $bounceRate,
            'avg_duration'    => $avgDuration,
            'page_depth'      => $pageDepth,
            'conversions'     => $conversions,
            'revenue'         => $revenue,
            'conversion_rate' => $cr,
            'source_used'     => 'both',
        ];
    }

    /**
     * Compute percentage discrepancy between Yandex and Google values.
     *
     * @param float|int $ym Yandex value.
     * @param float|int $ga Google value.
     *
     * @return float
     */
    public static function discrepancyPercent(float|int $ym, float|int $ga): float
    {
        $a = (float) $ym;
        $b = (float) $ga;
        $avg = ($a + $b) / 2.0;
        if ($avg <= 0.0) {
            return 0.0;
        }

        return round((abs($a - $b) / $avg) * 100.0, 1);
    }

    /**
     * Compute percentage change between current and previous values.
     *
     * @param float|int $current  Current period value.
     * @param float|int $previous Previous period value.
     *
     * @return array<string, mixed>
     */
    public static function computeDelta(float|int $current, float|int $previous): array
    {
        $cur = (float) $current;
        $prev = (float) $previous;

        if ($prev == 0.0) {
            if ($cur == 0.0) {
                return ['pct' => 0.0, 'direction' => 'flat', 'diff' => 0.0];
            }

            return ['pct' => 100.0, 'direction' => 'up', 'diff' => round($cur, 2)];
        }

        $pct = round((($cur - $prev) / abs($prev)) * 100.0, 1);

        return [
            'pct'       => $pct,
            'direction' => $pct > 0.1 ? 'up' : ($pct < -0.1 ? 'down' : 'flat'),
            'diff'      => round($cur - $prev, 2),
        ];
    }

    /**
     * Compute a composite Site Health Score (0-100) from KPIs, trends, and tracking discrepancy.
     *
     * @param array<string, mixed> $kpis        Current KPI bucket.
     * @param array<string, mixed> $deltas      KPI period deltas.
     * @param float                $discrepancy Provider discrepancy percent on visits.
     * @param bool                 $hasBoth     Whether both YM and GA have data.
     *
     * @return array<string, mixed>
     */
    public static function calculateHealthScore(array $kpis, array $deltas, float $discrepancy, bool $hasBoth): array
    {
        $visits = (int) ($kpis['visits'] ?? 0);
        if ($visits === 0) {
            return ['score' => 0, 'grade' => 'none', 'components' => [], 'max_components' => []];
        }

        $visitPct = (float) ($deltas['visits']['pct'] ?? 0);
        $bounce = (float) ($kpis['bounce_rate'] ?? 50);
        $duration = (float) ($kpis['avg_duration'] ?? 0);
        $depth = (float) ($kpis['page_depth'] ?? 1);
        $cr = (float) ($kpis['conversion_rate'] ?? 0);

        if ($hasBoth) {
            // 1. Traffic trend (0-25)
            $trendScore = max(5, min(25, (int) round(15 + ($visitPct * 0.25))));
            // 2. Engagement / Bounce quality (0-25)
            $bounceScore = max(0, min(25, (int) round((100 - $bounce) * 0.30)));
            // 3. Session depth & duration (0-20)
            $engScore = min(12, (int) round(($duration / 180) * 12)) + min(8, (int) round(($depth / 3.5) * 8));
            // 4. Conversion activity (0-15)
            $convScore = (int) ($kpis['conversions'] ?? 0) > 0
                ? min(15, max(5, (int) round($cr * 3.5)))
                : 4;
            // 5. Tracking consistency between YM & GA (0-15)
            $syncScore = max(3, min(15, (int) round(15 - ($discrepancy * 0.25))));

            $components = [
                'trend'       => $trendScore,
                'bounce'      => $bounceScore,
                'engagement'  => $engScore,
                'conversions' => $convScore,
                'consistency' => $syncScore,
            ];
            $maxComponents = [
                'trend'       => 25,
                'bounce'      => 25,
                'engagement'  => 20,
                'conversions' => 15,
                'consistency' => 15,
            ];
            $total = max(0, min(100, $trendScore + $bounceScore + $engScore + $convScore + $syncScore));
        } else {
            // Single-provider weights summing to 100 without cross-provider consistency.
            $trendScore = max(6, min(30, (int) round(18 + ($visitPct * 0.30))));
            $bounceScore = max(0, min(30, (int) round((100 - $bounce) * 0.36)));
            $engScore = min(15, (int) round(($duration / 180) * 15)) + min(10, (int) round(($depth / 3.5) * 10));
            $convScore = (int) ($kpis['conversions'] ?? 0) > 0
                ? min(15, max(5, (int) round($cr * 3.5)))
                : 4;

            $components = [
                'trend'       => $trendScore,
                'bounce'      => $bounceScore,
                'engagement'  => $engScore,
                'conversions' => $convScore,
            ];
            $maxComponents = [
                'trend'       => 30,
                'bounce'      => 30,
                'engagement'  => 25,
                'conversions' => 15,
            ];
            $total = max(0, min(100, $trendScore + $bounceScore + $engScore + $convScore));
        }

        $grade = match (true) {
            $total >= 80 => 'excellent',
            $total >= 60 => 'good',
            $total >= 40 => 'fair',
            default      => 'poor',
        };

        return [
            'score'          => $total,
            'grade'          => $grade,
            'components'     => $components,
            'max_components' => $maxComponents,
        ];
    }

    /**
     * Build the full dataset for the main Analytics Overview dashboard.
     *
     * @param string      $from     Start date (`Y-m-d`).
     * @param string      $to       End date (`Y-m-d`).
     * @param string      $mode     View mode (`combined`, `compare`, `yandex`, `google`).
     * @param string|null $strategy Combined aggregation strategy.
     *
     * @return array<string, mixed>
     */
    public function getOverviewData(string $from, string $to, string $mode = 'combined', ?string $strategy = null): array
    {
        $strategy = $this->resolveStrategy($strategy);
        $mode = $this->resolveMode($mode);
        $primary = AnalyticsSetting::getValue('primary_provider', 'yandex');
        $period = $this->resolvePeriod(null, $from, $to);

        $currentDaily = $this->loadDailyMap($period['from'], $period['to']);
        $previousDaily = $this->loadDailyMap($period['prev_from'], $period['prev_to']);

        $ymTotals = $this->aggregateDailyMap($currentDaily['yandex']);
        $gaTotals = $this->aggregateDailyMap($currentDaily['google']);
        $ymPrevTotals = $this->aggregateDailyMap($previousDaily['yandex']);
        $gaPrevTotals = $this->aggregateDailyMap($previousDaily['google']);

        $activeCurrent = $this->selectBucket($ymTotals, $gaTotals, $mode, $strategy, $primary);
        $activePrevious = $this->selectBucket($ymPrevTotals, $gaPrevTotals, $mode, $strategy, $primary);

        $deltas = [];
        foreach (['visits', 'users', 'pageviews', 'bounce_rate', 'avg_duration', 'page_depth', 'conversions', 'revenue', 'conversion_rate'] as $metric) {
            $deltas[$metric] = self::computeDelta($activeCurrent[$metric] ?? 0, $activePrevious[$metric] ?? 0);
        }

        // Build synchronized daily chart series.
        $dates = [];
        $prevDates = [];
        foreach (CarbonPeriod::create($period['from'], $period['to']) as $dt) {
            $dates[] = $dt->format('Y-m-d');
        }
        foreach (CarbonPeriod::create($period['prev_from'], $period['prev_to']) as $dt) {
            $prevDates[] = $dt->format('Y-m-d');
        }

        $series = [
            'labels'          => $dates,
            'combined_visits' => [],
            'yandex_visits'   => [],
            'google_visits'   => [],
            'prev_visits'     => [],
            'combined_users'  => [],
            'yandex_users'    => [],
            'google_users'    => [],
            'prev_users'      => [],
            'combined_pv'     => [],
            'yandex_pv'       => [],
            'google_pv'       => [],
            'prev_pv'         => [],
            'combined_conv'   => [],
            'yandex_conv'     => [],
            'google_conv'     => [],
            'prev_conv'       => [],
        ];

        foreach ($dates as $idx => $d) {
            $ymDay = $currentDaily['yandex'][$d] ?? null;
            $gaDay = $currentDaily['google'][$d] ?? null;
            $combDay = self::combinePair($ymDay, $gaDay, $strategy, $primary);
            $activeDay = $this->selectBucket($ymDay, $gaDay, $mode, $strategy, $primary);

            $prevDate = $prevDates[$idx] ?? null;
            $prevDay = $prevDate ? $this->selectBucket(
                $previousDaily['yandex'][$prevDate] ?? null,
                $previousDaily['google'][$prevDate] ?? null,
                $mode,
                $strategy,
                $primary
            ) : null;

            $series['combined_visits'][] = (int) ($activeDay['visits'] ?? 0);
            $series['yandex_visits'][] = (int) ($ymDay['visits'] ?? 0);
            $series['google_visits'][] = (int) ($gaDay['visits'] ?? 0);
            $series['prev_visits'][] = (int) ($prevDay['visits'] ?? 0);

            $series['combined_users'][] = (int) ($activeDay['users'] ?? 0);
            $series['yandex_users'][] = (int) ($ymDay['users'] ?? 0);
            $series['google_users'][] = (int) ($gaDay['users'] ?? 0);
            $series['prev_users'][] = (int) ($prevDay['users'] ?? 0);

            $series['combined_pv'][] = (int) ($activeDay['pageviews'] ?? $combDay['pageviews'] ?? 0);
            $series['yandex_pv'][] = (int) ($ymDay['pageviews'] ?? 0);
            $series['google_pv'][] = (int) ($gaDay['pageviews'] ?? 0);
            $series['prev_pv'][] = (int) ($prevDay['pageviews'] ?? 0);

            $series['combined_conv'][] = (int) ($activeDay['conversions'] ?? 0);
            $series['yandex_conv'][] = (int) ($ymDay['conversions'] ?? 0);
            $series['google_conv'][] = (int) ($gaDay['conversions'] ?? 0);
            $series['prev_conv'][] = (int) ($prevDay['conversions'] ?? 0);
        }

        $totalUsers = max(0, (int) ($activeCurrent['users'] ?? 0));
        $newUsers = max(0, min($totalUsers, (int) ($activeCurrent['new_users'] ?? 0)));
        $returningUsers = max(0, $totalUsers - $newUsers);
        $newPct = $totalUsers > 0 ? round(($newUsers / $totalUsers) * 100, 1) : 0.0;

        $bothEnabled = AnalyticsSetting::hasBothProviders();
        $hasYm = AnalyticsSetting::isProviderEnabled('yandex')
            && (($ymTotals['visits'] ?? 0) > 0 || ($ymTotals['pageviews'] ?? 0) > 0);
        $hasGa = AnalyticsSetting::isProviderEnabled('google')
            && (($gaTotals['visits'] ?? 0) > 0 || ($gaTotals['pageviews'] ?? 0) > 0);
        $discrepancy = ($bothEnabled && $hasYm && $hasGa)
            ? self::discrepancyPercent($ymTotals['visits'] ?? 0, $gaTotals['visits'] ?? 0)
            : 0.0;

        $health = self::calculateHealthScore($activeCurrent, $deltas, $discrepancy, $bothEnabled && $hasYm && $hasGa);

        $discrepancyThreshold = max(5.0, min(100.0, (float) AnalyticsSetting::getInt('discrepancy_threshold', 20)));
        $highBounceThreshold = max(20.0, min(100.0, (float) AnalyticsSetting::getInt('high_bounce_threshold', 65)));

        $topPages = $this->getTopPages($period['from'], $period['to'], $mode, $strategy, 10);
        $channels = $this->getCombinedDimension($period['from'], $period['to'], AnalyticsDimensionMetric::TYPE_CHANNEL, $mode, $strategy, 8);
        $devices = $this->getCombinedDimension($period['from'], $period['to'], AnalyticsDimensionMetric::TYPE_DEVICE, $mode, $strategy, 6);
        $annotations = $this->getAnnotations($period['from'], $period['to']);
        $insights = $this->buildInsights($activeCurrent, $deltas, $ymTotals, $gaTotals, $hasYm, $hasGa, $discrepancy, $topPages, $devices, $discrepancyThreshold, $highBounceThreshold, $bothEnabled);
        $lastSync = $this->getLastSync();

        return [
            'period'                => $period,
            'mode'                  => $mode,
            'strategy'              => $strategy,
            'discrepancy_threshold' => $discrepancyThreshold,
            'high_bounce_threshold' => $highBounceThreshold,
            'has_ym'                => $hasYm,
            'has_ga'                => $hasGa,
            'has_data'              => $hasYm || $hasGa,
            'kpis'                  => $activeCurrent,
            'prev_kpis'             => $activePrevious,
            'deltas'                => $deltas,
            'yandex'                => $ymTotals,
            'google'                => $gaTotals,
            'discrepancy'           => $discrepancy,
            'health'                => $health,
            'new_returning'         => [
                'new'       => $newUsers,
                'returning' => $returningUsers,
                'new_pct'   => $newPct,
            ],
            'series'                => $series,
            'top_pages'             => $topPages,
            'channels'              => $channels,
            'devices'               => $devices,
            'annotations'           => $annotations,
            'insights'              => $insights,
            'last_sync'             => $lastSync,
        ];
    }

    /**
     * Build detailed Yandex Metrika vs Google Analytics comparison dataset.
     *
     * @param string      $from     Start date (`Y-m-d`).
     * @param string      $to       End date (`Y-m-d`).
     * @param string|null $strategy Combined aggregation strategy.
     *
     * @return array<string, mixed>
     */
    public function getComparisonData(string $from, string $to, ?string $strategy = null): array
    {
        $strategy = $this->resolveStrategy($strategy);
        $primary = AnalyticsSetting::getValue('primary_provider', 'yandex');
        $period = $this->resolvePeriod(null, $from, $to);

        $daily = $this->loadDailyMap($period['from'], $period['to']);
        $ymTotals = $this->aggregateDailyMap($daily['yandex']);
        $gaTotals = $this->aggregateDailyMap($daily['google']);
        $combinedTotals = self::combinePair($ymTotals, $gaTotals, $strategy, $primary);

        $metricsMatrix = [];
        $metricDefs = [
            ['key' => 'visits', 'format' => 'int'],
            ['key' => 'users', 'format' => 'int'],
            ['key' => 'new_users', 'format' => 'int'],
            ['key' => 'pageviews', 'format' => 'int'],
            ['key' => 'bounce_rate', 'format' => 'percent'],
            ['key' => 'avg_duration', 'format' => 'duration'],
            ['key' => 'page_depth', 'format' => 'float'],
            ['key' => 'conversions', 'format' => 'int'],
            ['key' => 'revenue', 'format' => 'currency'],
        ];

        foreach ($metricDefs as $def) {
            $k = $def['key'];
            $ymVal = (float) ($ymTotals[$k] ?? 0);
            $gaVal = (float) ($gaTotals[$k] ?? 0);
            $combVal = (float) ($combinedTotals[$k] ?? 0);
            $metricsMatrix[] = [
                'metric'      => $k,
                'format'      => $def['format'],
                'yandex'      => $ymVal,
                'google'      => $gaVal,
                'combined'    => $combVal,
                'diff'        => round($ymVal - $gaVal, 2),
                'discrepancy' => self::discrepancyPercent($ymVal, $gaVal),
            ];
        }

        // Daily series for overlay chart
        $dates = [];
        $ymSeries = [];
        $gaSeries = [];
        $combSeries = [];
        $ymUsers = [];
        $gaUsers = [];
        $combUsers = [];
        $ymPv = [];
        $gaPv = [];
        $combPv = [];
        foreach (CarbonPeriod::create($period['from'], $period['to']) as $dt) {
            $d = $dt->format('Y-m-d');
            $dates[] = $d;
            $ymDay = $daily['yandex'][$d] ?? null;
            $gaDay = $daily['google'][$d] ?? null;
            $combinedDay = self::combinePair($ymDay, $gaDay, $strategy, $primary);

            $ymSeries[] = (int) ($ymDay['visits'] ?? 0);
            $gaSeries[] = (int) ($gaDay['visits'] ?? 0);
            $combSeries[] = (int) ($combinedDay['visits'] ?? 0);

            $ymUsers[] = (int) ($ymDay['users'] ?? 0);
            $gaUsers[] = (int) ($gaDay['users'] ?? 0);
            $combUsers[] = (int) ($combinedDay['users'] ?? 0);

            $ymPv[] = (int) ($ymDay['pageviews'] ?? 0);
            $gaPv[] = (int) ($gaDay['pageviews'] ?? 0);
            $combPv[] = (int) ($combinedDay['pageviews'] ?? 0);
        }

        // Page-level comparison and discrepancy detection
        $pageRows = $this->getTopPages($period['from'], $period['to'], 'compare', $strategy, 100);
        $onlyYm = 0;
        $onlyGa = 0;
        $inBoth = 0;
        foreach ($pageRows as $row) {
            $hasY = ($row['ym_pageviews'] ?? 0) > 0;
            $hasG = ($row['ga_pageviews'] ?? 0) > 0;
            if ($hasY && $hasG) {
                $inBoth++;
            } elseif ($hasY) {
                $onlyYm++;
            } elseif ($hasG) {
                $onlyGa++;
            }
        }

        usort($pageRows, static fn (array $a, array $b): int => $b['discrepancy'] <=> $a['discrepancy']);

        return [
            'period'          => $period,
            'strategy'        => $strategy,
            'matrix'          => $metricsMatrix,
            'yandex'          => $ymTotals,
            'google'          => $gaTotals,
            'combined'        => $combinedTotals,
            'series'          => [
                'labels'         => $dates,
                'yandex'         => $ymSeries,
                'google'         => $gaSeries,
                'combined'       => $combSeries,
                'yandex_users'   => $ymUsers,
                'google_users'   => $gaUsers,
                'combined_users' => $combUsers,
                'yandex_pv'      => $ymPv,
                'google_pv'      => $gaPv,
                'combined_pv'    => $combPv,
            ],
            'channels'        => $this->getCombinedDimension($period['from'], $period['to'], AnalyticsDimensionMetric::TYPE_CHANNEL, 'compare', $strategy, 12),
            'devices'         => $this->getCombinedDimension($period['from'], $period['to'], AnalyticsDimensionMetric::TYPE_DEVICE, 'compare', $strategy, 6),
            'page_discrepancy'=> array_slice($pageRows, 0, 25),
            'coverage'        => [
                'both'        => $inBoth,
                'only_yandex' => $onlyYm,
                'only_google' => $onlyGa,
            ],
            'annotations'     => $this->getAnnotations($period['from'], $period['to']),
        ];
    }

    /**
     * Build Traffic & Audience report dataset across unified dimensions.
     *
     * @param string      $from     Start date (`Y-m-d`).
     * @param string      $to       End date (`Y-m-d`).
     * @param string      $mode     View mode.
     * @param string|null $strategy Aggregation strategy.
     *
     * @return array<string, mixed>
     */
    public function getAudienceData(string $from, string $to, string $mode = 'combined', ?string $strategy = null): array
    {
        $strategy = $this->resolveStrategy($strategy);
        $mode = $this->resolveMode($mode);
        $period = $this->resolvePeriod(null, $from, $to);

        return [
            'period'         => $period,
            'mode'           => $mode,
            'strategy'       => $strategy,
            'channels'       => $this->getCombinedDimension($period['from'], $period['to'], AnalyticsDimensionMetric::TYPE_CHANNEL, $mode, $strategy, 15),
            'sources'        => $this->getCombinedDimension($period['from'], $period['to'], AnalyticsDimensionMetric::TYPE_SOURCE, $mode, $strategy, 25),
            'utm_campaigns'  => $this->getCombinedDimension($period['from'], $period['to'], AnalyticsDimensionMetric::TYPE_UTM_CAMPAIGN, $mode, $strategy, 25),
            'search_phrases' => AnalyticsSetting::isProviderEnabled('yandex')
                ? $this->getCombinedDimension($period['from'], $period['to'], AnalyticsDimensionMetric::TYPE_SEARCH_PHRASE, 'yandex', $strategy, 30)
                : [],
            'devices'        => $this->getCombinedDimension($period['from'], $period['to'], AnalyticsDimensionMetric::TYPE_DEVICE, $mode, $strategy, 10),
            'browsers'       => $this->getCombinedDimension($period['from'], $period['to'], AnalyticsDimensionMetric::TYPE_BROWSER, $mode, $strategy, 15),
            'os'             => $this->getCombinedDimension($period['from'], $period['to'], AnalyticsDimensionMetric::TYPE_OS, $mode, $strategy, 15),
            'countries'      => $this->getCombinedDimension($period['from'], $period['to'], AnalyticsDimensionMetric::TYPE_COUNTRY, $mode, $strategy, 20),
            'cities'         => $this->getCombinedDimension($period['from'], $period['to'], AnalyticsDimensionMetric::TYPE_CITY, $mode, $strategy, 20),
        ];
    }

    /**
     * Build combined Goals & Conversions report matching `analytics_goals` against synced goal/event data.
     *
     * @param string $from Start date (`Y-m-d`).
     * @param string $to   End date (`Y-m-d`).
     * @param string $mode View mode.
     *
     * @return array<string, mixed>
     */
    public function getGoalsReport(string $from, string $to, string $mode = 'combined'): array
    {
        $period = $this->resolvePeriod(null, $from, $to);
        $strategy = $this->resolveStrategy();
        $primary = AnalyticsSetting::getValue('primary_provider', 'yandex');

        $daily = $this->loadDailyMap($period['from'], $period['to']);
        $totalVisits = (int) ($this->selectBucket(
            $this->aggregateDailyMap($daily['yandex']),
            $this->aggregateDailyMap($daily['google']),
            $mode,
            $strategy,
            $primary
        )['visits'] ?? 0);

        $ymGoals = [];
        $gaEvents = [];

        $bothEnabled = AnalyticsSetting::hasBothProviders();
        $enabledProviders = AnalyticsSetting::enabledProviders();

        if (!empty($enabledProviders) && $this->tableExists((new AnalyticsDimensionMetric())->getTable())) {
            $rows = AnalyticsDimensionMetric::query()
                ->ofType(AnalyticsDimensionMetric::TYPE_GOAL)
                ->whereIn('provider', $enabledProviders)
                ->forPeriod($period['from'], $period['to'])
                ->get();

            foreach ($rows as $row) {
                if ($row->provider === 'yandex') {
                    $k = (string) $row->dimension_key;
                    $ymGoals[$k] = ($ymGoals[$k] ?? 0) + (int) $row->conversions;
                } else {
                    $k = (string) $row->dimension_key;
                    $gaEvents[$k] = [
                        'conversions' => ($gaEvents[$k]['conversions'] ?? 0) + (int) $row->conversions,
                        'revenue'     => ($gaEvents[$k]['revenue'] ?? 0.0) + (float) $row->revenue,
                    ];
                }
            }
        }

        $items = [];
        $totalConversions = 0;
        $totalRevenue = 0.0;

        foreach (AnalyticsGoal::allActiveCached() as $goal) {
            $ymCount = !empty($goal['yandex_goal_id']) ? (int) ($ymGoals[(string) $goal['yandex_goal_id']] ?? 0) : 0;
            $gaKey = !empty($goal['ga4_event_name']) ? (string) $goal['ga4_event_name'] : '';
            $gaCount = $gaKey !== '' ? (int) ($gaEvents[$gaKey]['conversions'] ?? 0) : 0;
            $gaRev = $gaKey !== '' ? (float) ($gaEvents[$gaKey]['revenue'] ?? 0.0) : 0.0;

            $comb = match ($mode) {
                'yandex' => $ymCount,
                'google' => $gaCount,
                default  => match ($strategy) {
                    'sum'              => $ymCount + $gaCount,
                    'average'          => ($ymCount > 0 && $gaCount > 0) ? (int) round(($ymCount + $gaCount) / 2) : max($ymCount, $gaCount),
                    'primary_fallback' => $primary === 'google' ? ($gaCount ?: $ymCount) : ($ymCount ?: $gaCount),
                    default            => max($ymCount, $gaCount),
                },
            };

            $estValue = $gaRev > 0 ? $gaRev : ($comb * (float) ($goal['default_value'] ?? 0));
            $totalConversions += $comb;
            $totalRevenue += $estValue;

            $items[] = [
                'name'            => (string) $goal['name'],
                'slug'            => (string) $goal['slug'],
                'category'        => (string) ($goal['category'] ?? ''),
                'yandex_goal_id'  => $goal['yandex_goal_id'] ?? null,
                'ga4_event_name'  => $goal['ga4_event_name'] ?? null,
                'yandex'          => $ymCount,
                'google'          => $gaCount,
                'combined'        => $comb,
                'conversion_rate' => $totalVisits > 0 ? round(($comb / $totalVisits) * 100, 2) : 0.0,
                'revenue'         => round($estValue, 2),
                'discrepancy'     => ($bothEnabled && $ymCount > 0 && $gaCount > 0) ? self::discrepancyPercent($ymCount, $gaCount) : 0.0,
            ];
        }

        usort($items, static fn (array $a, array $b): int => $b['combined'] <=> $a['combined']);

        return [
            'period'            => $period,
            'mode'              => $mode,
            'strategy'          => $strategy,
            'total_visits'      => $totalVisits,
            'total_conversions' => $totalConversions,
            'overall_cr'        => $totalVisits > 0 ? round(($totalConversions / $totalVisits) * 100, 2) : 0.0,
            'total_revenue'     => round($totalRevenue, 2),
            'goals'             => $items,
        ];
    }

    /**
     * Load combined top pages for a period with YM/GA split and discrepancy.
     *
     * @param string $from     Start date (`Y-m-d`).
     * @param string $to       End date (`Y-m-d`).
     * @param string $mode     View mode.
     * @param string $strategy Aggregation strategy.
     * @param int    $limit    Maximum pages to return.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTopPages(string $from, string $to, string $mode = 'combined', string $strategy = 'smart', int $limit = 15): array
    {
        $enabledProviders = AnalyticsSetting::enabledProviders();
        if (empty($enabledProviders) || !$this->tableExists((new AnalyticsPageMetric())->getTable())) {
            return [];
        }

        $bothEnabled = AnalyticsSetting::hasBothProviders();
        $primary = AnalyticsSetting::getValue('primary_provider', 'yandex');
        $rows = AnalyticsPageMetric::query()
            ->whereIn('provider', $enabledProviders)
            ->forPeriod($from, $to)
            ->get();

        $byPath = [];
        foreach ($rows as $row) {
            $hash = (string) $row->path_hash;
            $prov = (string) $row->provider;
            if (!isset($byPath[$hash])) {
                $byPath[$hash] = [
                    'path'       => (string) $row->path,
                    'path_hash'  => $hash,
                    'page_title' => null,
                    'model_type' => null,
                    'model_id'   => null,
                    'yandex'     => $this->emptyBucket(),
                    'google'     => $this->emptyBucket(),
                ];
            }

            if ($byPath[$hash]['page_title'] === null && !empty($row->page_title)) {
                $byPath[$hash]['page_title'] = (string) $row->page_title;
            }
            if ($byPath[$hash]['model_type'] === null && !empty($row->model_type)) {
                $byPath[$hash]['model_type'] = (string) $row->model_type;
                $byPath[$hash]['model_id'] = (string) $row->model_id;
            }

            if (isset($byPath[$hash][$prov])) {
                $this->accumulateBucket($byPath[$hash][$prov], [
                    'visits'       => (int) $row->visits,
                    'users'        => (int) $row->users,
                    'pageviews'    => (int) $row->pageviews,
                    'bounce_rate'  => (float) $row->bounce_rate,
                    'avg_duration' => (float) $row->avg_duration,
                    'conversions'  => (int) $row->conversions,
                ]);
            }
        }

        $result = [];
        foreach ($byPath as $entry) {
            $ym = $this->finalizeBucket($entry['yandex'], 'yandex');
            $ga = $this->finalizeBucket($entry['google'], 'google');
            $active = $this->selectBucket($ym, $ga, $mode, $strategy, $primary);

            $result[] = [
                'path'         => $entry['path'],
                'path_hash'    => $entry['path_hash'],
                'page_title'   => $entry['page_title'],
                'model_type'   => $entry['model_type'],
                'model_id'     => $entry['model_id'],
                'pageviews'    => (int) $active['pageviews'],
                'visits'       => (int) $active['visits'],
                'users'        => (int) $active['users'],
                'bounce_rate'  => (float) $active['bounce_rate'],
                'avg_duration' => (float) $active['avg_duration'],
                'conversions'  => (int) $active['conversions'],
                'ym_pageviews' => (int) $ym['pageviews'],
                'ga_pageviews' => (int) $ga['pageviews'],
                'ym_visits'    => (int) $ym['visits'],
                'ga_visits'    => (int) $ga['visits'],
                'discrepancy'  => ($bothEnabled && $ym['pageviews'] > 0 && $ga['pageviews'] > 0)
                    ? self::discrepancyPercent($ym['pageviews'], $ga['pageviews'])
                    : 0.0,
            ];
        }

        usort($result, static fn (array $a, array $b): int => $b['pageviews'] <=> $a['pageviews']);

        return array_slice($result, 0, $limit);
    }

    /**
     * Load combined dimension breakdowns for a given type and period.
     *
     * @param string $from          Start date (`Y-m-d`).
     * @param string $to            End date (`Y-m-d`).
     * @param string $dimensionType Dimension type constant.
     * @param string $mode          View mode.
     * @param string $strategy      Aggregation strategy.
     * @param int    $limit         Maximum rows.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCombinedDimension(
        string $from,
        string $to,
        string $dimensionType,
        string $mode = 'combined',
        string $strategy = 'smart',
        int $limit = 15
    ): array {
        $enabledProviders = AnalyticsSetting::enabledProviders();
        if (empty($enabledProviders) || !$this->tableExists((new AnalyticsDimensionMetric())->getTable())) {
            return [];
        }

        $bothEnabled = AnalyticsSetting::hasBothProviders();
        $primary = AnalyticsSetting::getValue('primary_provider', 'yandex');
        $rows = AnalyticsDimensionMetric::query()
            ->ofType($dimensionType)
            ->whereIn('provider', $enabledProviders)
            ->forPeriod($from, $to)
            ->get();

        $buckets = [];
        foreach ($rows as $row) {
            $hash = (string) $row->dimension_hash;
            $prov = (string) $row->provider;
            if (!isset($buckets[$hash])) {
                $buckets[$hash] = [
                    'key'    => (string) $row->dimension_key,
                    'label'  => (string) ($row->dimension_label ?: $row->dimension_key),
                    'yandex' => $this->emptyBucket(),
                    'google' => $this->emptyBucket(),
                ];
            }

            if (isset($buckets[$hash][$prov])) {
                $this->accumulateBucket($buckets[$hash][$prov], [
                    'visits'       => (int) $row->visits,
                    'users'        => (int) $row->users,
                    'pageviews'    => (int) $row->pageviews,
                    'bounce_rate'  => (float) $row->bounce_rate,
                    'avg_duration' => (float) $row->avg_duration,
                    'conversions'  => (int) $row->conversions,
                    'revenue'      => (float) $row->revenue,
                ]);
            }
        }

        $result = [];
        $totalVisits = 0;

        foreach ($buckets as $item) {
            $ym = $this->finalizeBucket($item['yandex'], 'yandex');
            $ga = $this->finalizeBucket($item['google'], 'google');
            $active = $this->selectBucket($ym, $ga, $mode, $strategy, $primary);

            if ((int) $active['visits'] === 0 && (int) $active['pageviews'] === 0 && (int) $active['conversions'] === 0) {
                continue;
            }

            $totalVisits += (int) $active['visits'];
            $result[] = [
                'key'          => $item['key'],
                'label'        => AnalyticsDimensionMetric::translateLabel($dimensionType, $item['key'], $item['label']),
                'visits'       => (int) $active['visits'],
                'users'        => (int) $active['users'],
                'pageviews'    => (int) $active['pageviews'],
                'bounce_rate'  => (float) $active['bounce_rate'],
                'avg_duration' => (float) $active['avg_duration'],
                'conversions'  => (int) $active['conversions'],
                'revenue'      => (float) $active['revenue'],
                'ym_visits'    => (int) $ym['visits'],
                'ga_visits'    => (int) $ga['visits'],
                'discrepancy'  => ($bothEnabled && $ym['visits'] > 0 && $ga['visits'] > 0)
                    ? self::discrepancyPercent($ym['visits'], $ga['visits'])
                    : 0.0,
            ];
        }

        usort($result, static fn (array $a, array $b): int => $b['visits'] <=> $a['visits']);
        $result = array_slice($result, 0, $limit);

        foreach ($result as &$row) {
            $row['share'] = $totalVisits > 0 ? round(($row['visits'] / $totalVisits) * 100, 1) : 0.0;
        }
        unset($row);

        return $result;
    }

    /**
     * Load annotations within the requested date range.
     *
     * @param string      $from    Start date (`Y-m-d`).
     * @param string      $to      End date (`Y-m-d`).
     * @param string|null $urlPath Optional URL filter.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAnnotations(string $from, string $to, ?string $urlPath = null): array
    {
        if (!$this->tableExists((new AnalyticsAnnotation())->getTable())) {
            return [];
        }

        $query = AnalyticsAnnotation::query()
            ->whereBetween('event_date', [$from, $to])
            ->orderBy('event_date');

        if ($urlPath !== null && $urlPath !== '') {
            $query->where(static function ($q) use ($urlPath): void {
                $q->whereNull('url_path')
                    ->orWhere('url_path', '')
                    ->orWhere('url_path', $urlPath);
            });
        }

        return $query->get()
            ->map(static fn (AnalyticsAnnotation $a): array => [
                'id'       => $a->id,
                'date'     => $a->event_date?->format('Y-m-d') ?? '',
                'title'    => $a->title,
                'category' => $a->category,
                'color'    => $a->color ?: AnalyticsAnnotation::colorForCategory($a->category),
                'notes'    => $a->notes,
                'url_path' => $a->url_path,
            ])
            ->all();
    }

    /**
     * Retrieve the most recent sync log entry.
     *
     * @return array<string, mixed>|null
     */
    public function getLastSync(): ?array
    {
        if (!$this->tableExists((new AnalyticsSyncLog())->getTable())) {
            return null;
        }

        $log = AnalyticsSyncLog::query()->orderByDesc('id')->first();
        if (!$log) {
            return null;
        }

        return [
            'id'          => $log->id,
            'provider'    => $log->provider,
            'status'      => $log->status,
            'rows_synced' => $log->rows_synced,
            'duration_ms' => $log->duration_ms,
            'message'     => $log->message,
            'finished_at' => $log->finished_at?->format('Y-m-d H:i'),
        ];
    }

    /**
     * Generate localized automated insights and anomaly notices from aggregated metrics.
     *
     * @param array<string, mixed>             $kpis        Active period KPIs.
     * @param array<string, mixed>             $deltas      Period deltas.
     * @param array<string, mixed>             $ym          Yandex totals.
     * @param array<string, mixed>             $ga          Google totals.
     * @param bool                             $hasYm       Whether YM has data.
     * @param bool                             $hasGa       Whether GA has data.
     * @param float                            $discrepancy Visits discrepancy percentage.
     * @param array<int, array<string, mixed>> $topPages    Top pages list.
     * @param array<int, array<string, mixed>> $devices     Devices breakdown.
     *
     * @return array<int, array<string, string>>
     */
    protected function buildInsights(
        array $kpis,
        array $deltas,
        array $ym,
        array $ga,
        bool $hasYm,
        bool $hasGa,
        float $discrepancy,
        array $topPages,
        array $devices,
        float $discrepancyThreshold = 20.0,
        float $highBounceThreshold = 65.0,
        bool $bothEnabled = true
    ): array {
        $insights = [];

        if (!$hasYm && !$hasGa) {
            return $insights;
        }

        if ($bothEnabled && $hasYm && $hasGa && $discrepancy >= $discrepancyThreshold) {
            $insights[] = [
                'type'    => 'warning',
                'icon'    => 'icon-balance-scale',
                'title'   => 'insight_discrepancy_title',
                'message' => 'insight_discrepancy_msg',
                'params'  => [
                    'pct' => (string) $discrepancy,
                    'ym'  => number_format((int) ($ym['visits'] ?? 0)),
                    'ga'  => number_format((int) ($ga['visits'] ?? 0)),
                ],
            ];
        }

        $visitPct = (float) ($deltas['visits']['pct'] ?? 0);
        if ($visitPct >= 15.0) {
            $insights[] = [
                'type'    => 'success',
                'icon'    => 'icon-arrow-up',
                'title'   => 'insight_growth_title',
                'message' => 'insight_growth_msg',
                'params'  => ['pct' => (string) $visitPct],
            ];
        } elseif ($visitPct <= -15.0 && (int) ($kpis['visits'] ?? 0) > 0) {
            $insights[] = [
                'type'    => 'danger',
                'icon'    => 'icon-arrow-down',
                'title'   => 'insight_drop_title',
                'message' => 'insight_drop_msg',
                'params'  => ['pct' => (string) abs($visitPct)],
            ];
        }

        foreach ($topPages as $page) {
            if ((int) ($page['pageviews'] ?? 0) >= 20 && (float) ($page['bounce_rate'] ?? 0) >= $highBounceThreshold) {
                $insights[] = [
                    'type'    => 'warning',
                    'icon'    => 'icon-exclamation-triangle',
                    'title'   => 'insight_high_bounce_title',
                    'message' => 'insight_high_bounce_msg',
                    'params'  => [
                        'path'   => (string) $page['path'],
                        'bounce' => (string) $page['bounce_rate'],
                    ],
                ];
                break;
            }
        }

        $desktopBounce = null;
        $mobileBounce = null;
        foreach ($devices as $dev) {
            if (($dev['key'] ?? '') === 'desktop') {
                $desktopBounce = (float) $dev['bounce_rate'];
            } elseif (($dev['key'] ?? '') === 'mobile') {
                $mobileBounce = (float) $dev['bounce_rate'];
            }
        }
        if ($desktopBounce !== null && $mobileBounce !== null && ($mobileBounce - $desktopBounce) >= 12.0) {
            $insights[] = [
                'type'    => 'info',
                'icon'    => 'icon-mobile-alt',
                'title'   => 'insight_mobile_gap_title',
                'message' => 'insight_mobile_gap_msg',
                'params'  => [
                    'mobile'  => (string) $mobileBounce,
                    'desktop' => (string) $desktopBounce,
                ],
            ];
        }

        if ($bothEnabled && ($hasYm xor $hasGa)) {
            $insights[] = [
                'type'    => 'info',
                'icon'    => 'icon-plug',
                'title'   => 'insight_single_provider_title',
                'message' => 'insight_single_provider_msg',
                'params'  => [
                    'missing' => $hasYm ? 'Google Analytics 4' : 'Yandex Metrika',
                ],
            ];
        }

        return array_slice($insights, 0, 5);
    }

    /**
     * Load daily metric rows keyed by provider and date.
     *
     * @param string $from Start date (`Y-m-d`).
     * @param string $to   End date (`Y-m-d`).
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    protected function loadDailyMap(string $from, string $to): array
    {
        $map = ['yandex' => [], 'google' => []];
        $enabledProviders = AnalyticsSetting::enabledProviders();
        if (empty($enabledProviders) || !$this->tableExists((new AnalyticsDailyMetric())->getTable())) {
            return $map;
        }

        $rows = AnalyticsDailyMetric::query()
            ->whereIn('provider', $enabledProviders)
            ->forPeriod($from, $to)
            ->orderBy('date')
            ->get();

        foreach ($rows as $row) {
            $prov = (string) $row->provider;
            $date = $row->date?->format('Y-m-d') ?? '';
            if (!isset($map[$prov]) || $date === '') {
                continue;
            }

            $map[$prov][$date] = [
                'visits'       => (int) $row->visits,
                'users'        => (int) $row->users,
                'new_users'    => (int) $row->new_users,
                'pageviews'    => (int) $row->pageviews,
                'bounce_rate'  => (float) $row->bounce_rate,
                'avg_duration' => (float) $row->avg_duration,
                'page_depth'   => (float) $row->page_depth,
                'conversions'  => (int) $row->conversions,
                'revenue'      => (float) $row->revenue,
            ];
        }

        return $map;
    }

    /**
     * Aggregate a map of daily rows for one provider into period totals.
     *
     * @param array<string, array<string, mixed>> $dailyMap Date-indexed rows.
     *
     * @return array<string, float|int|string>
     */
    protected function aggregateDailyMap(array $dailyMap): array
    {
        $bucket = $this->emptyBucket();
        foreach ($dailyMap as $row) {
            $this->accumulateBucket($bucket, $row);
        }

        return $this->finalizeBucket($bucket, 'single');
    }

    /**
     * Select active metric bucket based on the requested view mode.
     *
     * @param array<string, mixed>|null $ym       Yandex bucket.
     * @param array<string, mixed>|null $ga       Google bucket.
     * @param string                    $mode     View mode.
     * @param string                    $strategy Combined strategy.
     * @param string                    $primary  Primary provider.
     *
     * @return array<string, float|int|string>
     */
    protected function selectBucket(?array $ym, ?array $ga, string $mode, string $strategy, string $primary): array
    {
        if ($mode === 'yandex') {
            return $ym !== null ? self::finalizeBucket($ym, 'yandex') : self::combinePair(null, null);
        }
        if ($mode === 'google') {
            return $ga !== null ? self::finalizeBucket($ga, 'google') : self::combinePair(null, null);
        }

        return self::combinePair($ym, $ga, $strategy, $primary);
    }

    /**
     * Create an empty accumulator bucket.
     *
     * @return array<string, float|int>
     */
    protected function emptyBucket(): array
    {
        return [
            'visits'             => 0,
            'users'              => 0,
            'new_users'          => 0,
            'pageviews'          => 0,
            'conversions'        => 0,
            'revenue'            => 0.0,
            '_bounce_weighted'   => 0.0,
            '_duration_weighted' => 0.0,
            '_depth_weighted'    => 0.0,
            '_weight'            => 0.0,
            'bounce_rate'        => 0.0,
            'avg_duration'       => 0.0,
            'page_depth'         => 0.0,
        ];
    }

    /**
     * Accumulate a row into a weighted bucket.
     *
     * @param array<string, float|int> $bucket Target accumulator.
     * @param array<string, mixed>     $row    Metric row.
     *
     * @return void
     */
    protected function accumulateBucket(array &$bucket, array $row): void
    {
        $visits = (int) ($row['visits'] ?? 0);
        $weight = $visits > 0 ? (float) $visits : (float) max(0, (int) ($row['pageviews'] ?? 0));

        $bucket['visits'] += $visits;
        $bucket['users'] += (int) ($row['users'] ?? 0);
        $bucket['new_users'] += (int) ($row['new_users'] ?? 0);
        $bucket['pageviews'] += (int) ($row['pageviews'] ?? 0);
        $bucket['conversions'] += (int) ($row['conversions'] ?? 0);
        $bucket['revenue'] += (float) ($row['revenue'] ?? 0);

        if ($weight > 0) {
            $bucket['_bounce_weighted'] += ((float) ($row['bounce_rate'] ?? 0)) * $weight;
            $bucket['_duration_weighted'] += ((float) ($row['avg_duration'] ?? 0)) * $weight;
            $bucket['_depth_weighted'] += ((float) ($row['page_depth'] ?? 0)) * $weight;
            $bucket['_weight'] += $weight;
        }
    }

    /**
     * Finalize a raw or accumulated bucket into clean KPI scalars.
     *
     * @param array<string, mixed> $bucket Raw or accumulated bucket.
     * @param string               $source Source label.
     *
     * @return array<string, float|int|string>
     */
    protected static function finalizeBucket(array $bucket, string $source): array
    {
        $visits = (int) ($bucket['visits'] ?? 0);
        $pageviews = (int) ($bucket['pageviews'] ?? 0);
        $conversions = (int) ($bucket['conversions'] ?? 0);
        $weight = (float) ($bucket['_weight'] ?? 0);

        $bounce = $weight > 0
            ? round(((float) ($bucket['_bounce_weighted'] ?? 0)) / $weight, 2)
            : round((float) ($bucket['bounce_rate'] ?? 0), 2);
        $duration = $weight > 0
            ? round(((float) ($bucket['_duration_weighted'] ?? 0)) / $weight, 2)
            : round((float) ($bucket['avg_duration'] ?? 0), 2);
        $depth = $visits > 0
            ? round($pageviews / $visits, 2)
            : ($weight > 0 ? round(((float) ($bucket['_depth_weighted'] ?? 0)) / $weight, 2) : round((float) ($bucket['page_depth'] ?? 0), 2));

        return [
            'visits'          => $visits,
            'users'           => (int) ($bucket['users'] ?? 0),
            'new_users'       => (int) ($bucket['new_users'] ?? 0),
            'pageviews'       => $pageviews,
            'bounce_rate'     => max(0.0, min(100.0, $bounce)),
            'avg_duration'    => max(0.0, $duration),
            'page_depth'      => max(0.0, $depth),
            'conversions'     => $conversions,
            'revenue'         => round((float) ($bucket['revenue'] ?? 0), 2),
            'conversion_rate' => $visits > 0 ? round(($conversions / $visits) * 100, 2) : 0.0,
            'source_used'     => $source,
        ];
    }

    /**
     * Check whether a table exists on the configured LaveroAdmin connection.
     *
     * @param string $table Table name.
     *
     * @return bool
     */
    protected function tableExists(string $table): bool
    {
        try {
            $conn = config('admin.database.connection') ?: config('database.default');

            return Schema::connection($conn)->hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }
}
