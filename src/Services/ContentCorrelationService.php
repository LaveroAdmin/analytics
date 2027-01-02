<?php

namespace LaveroAdmin\Admin\Analytics\Services;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsContentSource;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsPageMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;

/**
 * Links site Eloquent content models with Yandex Metrika and Google Analytics page metrics.
 */
class ContentCorrelationService
{
    /**
     * Programmatically registered content sources.
     *
     * @var array<string, array<string, mixed>>
     */
    protected static array $registeredSources = [];

    /**
     * Register a content source programmatically (e.g. from AppServiceProvider).
     *
     * @param string               $key        Unique source key.
     * @param array<string, mixed> $definition Source definition array.
     *
     * @return void
     */
    public static function registerSource(string $key, array $definition): void
    {
        $definition['key'] = $key;
        self::$registeredSources[$key] = $definition;
    }

    /**
     * Retrieve all active content sources (programmatic + database).
     *
     * @return array<string, array<string, mixed>>
     */
    public function getActiveSources(): array
    {
        $sources = self::$registeredSources;

        foreach (AnalyticsContentSource::allActiveCached() as $dbSource) {
            $key = (string) ($dbSource['key'] ?? '');
            if ($key !== '') {
                $sources[$key] = $dbSource;
            }
        }

        return $sources;
    }

    /**
     * Find the content source matching a specific Eloquent model class.
     *
     * @param string $modelClass Fully-qualified Eloquent model class name.
     *
     * @return array<string, mixed>|null
     */
    public function findSourceForClass(string $modelClass): ?array
    {
        foreach ($this->getActiveSources() as $source) {
            if (($source['model_class'] ?? '') === $modelClass) {
                return $source;
            }
        }

        return null;
    }

    /**
     * Scan all active content sources and update `model_type`/`model_id` links on page metrics.
     *
     * @return array<string, int>
     */
    public function matchAll(): array
    {
        $stats = ['sources' => 0, 'items_scanned' => 0, 'rows_updated' => 0];
        if (!$this->tableExists((new AnalyticsPageMetric())->getTable())) {
            return $stats;
        }

        foreach ($this->getActiveSources() as $source) {
            $modelClass = (string) ($source['model_class'] ?? '');
            if ($modelClass === '' || !class_exists($modelClass)) {
                continue;
            }

            $stats['sources']++;
            $pathToId = [];

            try {
                $query = $modelClass::query();
                $this->applyStatusFilter($query, $source);
                $query->chunk(200, function ($models) use ($source, &$pathToId, &$stats): void {
                    foreach ($models as $model) {
                        if (!$model instanceof Model) {
                            continue;
                        }
                        $stats['items_scanned']++;
                        $url = AnalyticsContentSource::resolveUrlForSource($source, $model);
                        if ($url !== null) {
                            $pathToId[sha1($url)] = (string) $model->getKey();
                        }
                    }
                });
            } catch (\Throwable) {
                continue;
            }

            if (empty($pathToId)) {
                continue;
            }

            $morphType = (new $modelClass())->getMorphClass();
            foreach (array_chunk($pathToId, 200, true) as $chunk) {
                $hashes = array_keys($chunk);
                $existing = AnalyticsPageMetric::query()
                    ->whereIn('path_hash', $hashes)
                    ->where(static function ($q) use ($morphType): void {
                        $q->whereNull('model_type')->orWhere('model_type', '!=', $morphType);
                    })
                    ->get(['id', 'path_hash']);

                foreach ($existing as $metric) {
                    $modelId = $chunk[$metric->path_hash] ?? null;
                    if ($modelId !== null) {
                        AnalyticsPageMetric::whereKey($metric->id)->update([
                            'model_type' => $morphType,
                            'model_id'   => $modelId,
                        ]);
                        $stats['rows_updated']++;
                    }
                }
            }
        }

        return $stats;
    }

    /**
     * Build the full Content Analytics report combining Eloquent models, YM/GA metrics, and SEO badges.
     *
     * @param string               $from    Start date (`Y-m-d`).
     * @param string               $to      End date (`Y-m-d`).
     * @param array<string, mixed> $filters Optional filters (`source`, `view`, `mode`, `strategy`, `q`).
     *
     * @return array<string, mixed>
     */
    public function getContentReport(string $from, string $to, array $filters = []): array
    {
        $combinedService = new CombinedMetricsService();
        $period = $combinedService->resolvePeriod(null, $from, $to);
        $mode = $combinedService->resolveMode($filters['mode'] ?? 'combined');
        $strategy = $combinedService->resolveStrategy($filters['strategy'] ?? null);
        $primary = AnalyticsSetting::getValue('primary_provider', 'yandex');
        $view = in_array((string) ($filters['view'] ?? 'ranked'), ['ranked', 'attention', 'zero_traffic', 'unmatched'], true)
            ? (string) ($filters['view'] ?? 'ranked')
            : 'ranked';
        $sourceFilter = trim((string) ($filters['source'] ?? ''));
        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));

        $sources = $this->getActiveSources();
        $currentPages = $this->aggregatePagesByHash($period['from'], $period['to']);
        $prevPages = $this->aggregatePagesByHash($period['prev_from'], $period['prev_to']);

        $matchedHashes = [];
        $contentRows = [];
        $zeroTrafficRows = [];
        $totalPublished = 0;
        $totalTracked = 0;
        $totalViews = 0;
        $totalConversions = 0;

        $seoMetaMap = $this->loadSeoMetaMap();

        foreach ($sources as $key => $source) {
            if ($sourceFilter !== '' && $sourceFilter !== $key) {
                continue;
            }
            $modelClass = (string) ($source['model_class'] ?? '');
            if ($modelClass === '' || !class_exists($modelClass)) {
                continue;
            }

            $titleCol = (string) ($source['title_column'] ?? 'title');
            $dateCol = !empty($source['date_column']) ? (string) $source['date_column'] : null;
            $label = (string) ($source['label'] ?? class_basename($modelClass));

            try {
                $query = $modelClass::query();
                $this->applyStatusFilter($query, $source);
                $morphType = (new $modelClass())->getMorphClass();

                $query->chunk(200, function ($models) use (
                    $source,
                    $key,
                    $label,
                    $titleCol,
                    $dateCol,
                    $morphType,
                    $currentPages,
                    $prevPages,
                    $mode,
                    $strategy,
                    $primary,
                    $seoMetaMap,
                    $search,
                    &$matchedHashes,
                    &$contentRows,
                    &$zeroTrafficRows,
                    &$totalPublished,
                    &$totalTracked,
                    &$totalViews,
                    &$totalConversions
                ): void {
                    foreach ($models as $model) {
                        if (!$model instanceof Model) {
                            continue;
                        }
                        $totalPublished++;
                        $url = AnalyticsContentSource::resolveUrlForSource($source, $model);
                        if ($url === null) {
                            continue;
                        }

                        $hash = sha1($url);
                        $matchedHashes[$hash] = true;
                        $title = (string) ($model->getAttribute($titleCol) ?? ('#' . $model->getKey()));
                        if ($search !== '' && !str_contains(mb_strtolower($title), $search) && !str_contains(mb_strtolower($url), $search)) {
                            continue;
                        }

                        $curEntry = $currentPages[$hash] ?? null;
                        $prevEntry = $prevPages[$hash] ?? null;
                        $ym = $curEntry['yandex'] ?? null;
                        $ga = $curEntry['google'] ?? null;
                        $active = $this->selectBucket($ym, $ga, $mode, $strategy, $primary);
                        $prevActive = $this->selectBucket($prevEntry['yandex'] ?? null, $prevEntry['google'] ?? null, $mode, $strategy, $primary);

                        $publishedAt = null;
                        if ($dateCol !== null && $model->getAttribute($dateCol)) {
                            try {
                                $publishedAt = Carbon::parse($model->getAttribute($dateCol))->format('Y-m-d');
                            } catch (\Throwable) {
                                $publishedAt = null;
                            }
                        }

                        $seoKey = $morphType . '|' . (string) $model->getKey();
                        $row = [
                            'source_key'   => $key,
                            'source_label' => $label,
                            'model_type'   => $morphType,
                            'model_id'     => (string) $model->getKey(),
                            'title'        => $title,
                            'path'         => $url,
                            'edit_url'     => AnalyticsContentSource::resolveAdminEditUrlForSource($source, $model),
                            'published_at' => $publishedAt,
                            'pageviews'    => (int) $active['pageviews'],
                            'visits'       => (int) $active['visits'],
                            'users'        => (int) $active['users'],
                            'bounce_rate'  => (float) $active['bounce_rate'],
                            'avg_duration' => (float) $active['avg_duration'],
                            'conversions'  => (int) $active['conversions'],
                            'ym_pageviews' => (int) ($ym['pageviews'] ?? 0),
                            'ga_pageviews' => (int) ($ga['pageviews'] ?? 0),
                            'trend'        => CombinedMetricsService::computeDelta($active['pageviews'], $prevActive['pageviews']),
                            'seo'          => $seoMetaMap[$seoKey] ?? null,
                        ];

                        if ($row['pageviews'] > 0 || $row['visits'] > 0) {
                            $totalTracked++;
                            $totalViews += $row['pageviews'];
                            $totalConversions += $row['conversions'];
                            $contentRows[] = $row;
                        } else {
                            $zeroTrafficRows[] = $row;
                        }
                    }
                });
            } catch (\Throwable) {
                continue;
            }
        }

        // Unmatched URLs that receive traffic but don't link to any content source.
        $unmatchedRows = [];
        foreach ($currentPages as $hash => $entry) {
            if (isset($matchedHashes[$hash])) {
                continue;
            }
            $path = (string) $entry['path'];
            $title = (string) ($entry['page_title'] ?? '');
            if ($search !== '' && !str_contains(mb_strtolower($path), $search) && !str_contains(mb_strtolower($title), $search)) {
                continue;
            }
            $ym = $entry['yandex'] ?? null;
            $ga = $entry['google'] ?? null;
            $active = $this->selectBucket($ym, $ga, $mode, $strategy, $primary);
            $prevActive = $this->selectBucket($prevPages[$hash]['yandex'] ?? null, $prevPages[$hash]['google'] ?? null, $mode, $strategy, $primary);

            $unmatchedRows[] = [
                'source_key'   => '',
                'source_label' => '',
                'model_type'   => null,
                'model_id'     => null,
                'title'        => $title !== '' ? $title : $path,
                'path'         => $path,
                'edit_url'     => null,
                'published_at' => null,
                'pageviews'    => (int) $active['pageviews'],
                'visits'       => (int) $active['visits'],
                'users'        => (int) $active['users'],
                'bounce_rate'  => (float) $active['bounce_rate'],
                'avg_duration' => (float) $active['avg_duration'],
                'conversions'  => (int) $active['conversions'],
                'ym_pageviews' => (int) ($ym['pageviews'] ?? 0),
                'ga_pageviews' => (int) ($ga['pageviews'] ?? 0),
                'trend'        => CombinedMetricsService::computeDelta($active['pageviews'], $prevActive['pageviews']),
                'seo'          => null,
            ];
        }

        // Build attention-needed subset (high views with high bounce or very low duration).
        $attentionRows = array_values(array_filter(
            array_merge($contentRows, $unmatchedRows),
            static fn (array $r): bool => $r['pageviews'] >= 10 && ($r['bounce_rate'] >= 60.0 || ($r['avg_duration'] > 0 && $r['avg_duration'] < 25.0))
        ));
        usort($attentionRows, static fn (array $a, array $b): int => $b['pageviews'] <=> $a['pageviews']);
        usort($contentRows, static fn (array $a, array $b): int => $b['pageviews'] <=> $a['pageviews']);
        usort($unmatchedRows, static fn (array $a, array $b): int => $b['pageviews'] <=> $a['pageviews']);
        usort($zeroTrafficRows, static fn (array $a, array $b): int => strcmp((string) ($b['published_at'] ?? ''), (string) ($a['published_at'] ?? '')));

        $activeRows = match ($view) {
            'attention'    => $attentionRows,
            'zero_traffic' => $zeroTrafficRows,
            'unmatched'    => $unmatchedRows,
            default        => !empty($sources) ? $contentRows : $unmatchedRows,
        };

        return [
            'period'   => $period,
            'mode'     => $mode,
            'strategy' => $strategy,
            'view'     => $view,
            'sources'  => $sources,
            'summary'  => [
                'published'   => $totalPublished,
                'tracked'     => $totalTracked,
                'zero'        => count($zeroTrafficRows),
                'attention'   => count($attentionRows),
                'unmatched'   => count($unmatchedRows),
                'total_views' => $totalViews,
                'avg_views'   => $totalTracked > 0 ? (int) round($totalViews / $totalTracked) : 0,
                'conversions' => $totalConversions,
            ],
            'rows'     => array_slice($activeRows, 0, 200),
            'has_seo'  => $this->seoTableExists(),
        ];
    }

    /**
     * Build a detailed per-URL analytics report including daily YM vs GA trend and linked content metadata.
     *
     * @param string      $path     Raw or normalized URL path.
     * @param string      $from     Start date (`Y-m-d`).
     * @param string      $to       End date (`Y-m-d`).
     * @param string|null $strategy Aggregation strategy.
     *
     * @return array<string, mixed>
     */
    public function getPageDetail(string $path, string $from, string $to, ?string $strategy = null): array
    {
        $normalized = AnalyticsPageMetric::normalizePath($path);
        $hash = sha1($normalized);
        $combinedService = new CombinedMetricsService();
        $period = $combinedService->resolvePeriod(null, $from, $to);
        $strategy = $combinedService->resolveStrategy($strategy);
        $primary = AnalyticsSetting::getValue('primary_provider', 'yandex');

        $current = ['yandex' => [], 'google' => []];
        $title = null;
        $modelType = null;
        $modelId = null;

        $enabledProviders = AnalyticsSetting::enabledProviders();
        if (!empty($enabledProviders) && $this->tableExists((new AnalyticsPageMetric())->getTable())) {
            $rows = AnalyticsPageMetric::query()
                ->where('path_hash', $hash)
                ->whereIn('provider', $enabledProviders)
                ->forPeriod($period['from'], $period['to'])
                ->orderBy('date')
                ->get();

            foreach ($rows as $row) {
                $d = $row->date?->format('Y-m-d') ?? '';
                if ($d === '' || !isset($current[$row->provider])) {
                    continue;
                }
                $current[$row->provider][$d] = [
                    'pageviews'    => (int) $row->pageviews,
                    'visits'       => (int) $row->visits,
                    'users'        => (int) $row->users,
                    'bounce_rate'  => (float) $row->bounce_rate,
                    'avg_duration' => (float) $row->avg_duration,
                    'conversions'  => (int) $row->conversions,
                ];
                if ($title === null && !empty($row->page_title)) {
                    $title = (string) $row->page_title;
                }
                if ($modelType === null && !empty($row->model_type)) {
                    $modelType = (string) $row->model_type;
                    $modelId = (string) $row->model_id;
                }
            }
        }

        $ymTotal = $this->sumDailyBuckets($current['yandex']);
        $gaTotal = $this->sumDailyBuckets($current['google']);
        $combTotal = CombinedMetricsService::combinePair($ymTotal, $gaTotal, $strategy, $primary);

        $dates = [];
        $ymPv = [];
        $gaPv = [];
        $combPv = [];
        foreach (CarbonPeriod::create($period['from'], $period['to']) as $dt) {
            $d = $dt->format('Y-m-d');
            $dates[] = $d;
            $yd = $current['yandex'][$d] ?? null;
            $gd = $current['google'][$d] ?? null;
            $ymPv[] = (int) ($yd['pageviews'] ?? 0);
            $gaPv[] = (int) ($gd['pageviews'] ?? 0);
            $combPv[] = (int) (CombinedMetricsService::combinePair($yd, $gd, $strategy, $primary)['pageviews'] ?? 0);
        }

        return [
            'path'        => $normalized,
            'title'       => $title,
            'model_type'  => $modelType,
            'model_id'    => $modelId,
            'period'      => $period,
            'strategy'    => $strategy,
            'combined'    => $combTotal,
            'yandex'      => $ymTotal,
            'google'      => $gaTotal,
            'discrepancy' => (AnalyticsSetting::hasBothProviders() && $ymTotal['pageviews'] > 0 && $gaTotal['pageviews'] > 0)
                ? CombinedMetricsService::discrepancyPercent($ymTotal['pageviews'], $gaTotal['pageviews'])
                : 0.0,
            'series'      => [
                'labels'   => $dates,
                'yandex'   => $ymPv,
                'google'   => $gaPv,
                'combined' => $combPv,
            ],
            'annotations' => $combinedService->getAnnotations($period['from'], $period['to'], $normalized),
        ];
    }

    /**
     * Resolve combined metrics for a single Eloquent model over the last N days.
     *
     * @param Model $model Eloquent model instance.
     * @param int   $days  Lookback window in days.
     *
     * @return array<string, mixed>
     */
    public function getStatsForModel(Model $model, int $days = 30): array
    {
        $url = $this->resolveUrlForModel($model);
        if ($url === null || !$this->tableExists((new AnalyticsPageMetric())->getTable())) {
            return $this->emptyModelStats($url, $days);
        }

        $from = Carbon::today()->subDays(max(1, $days) - 1)->format('Y-m-d');
        $to = Carbon::today()->format('Y-m-d');
        $detail = $this->getPageDetail($url, $from, $to);

        return [
            'path'         => $url,
            'days'         => $days,
            'pageviews'    => (int) ($detail['combined']['pageviews'] ?? 0),
            'visits'       => (int) ($detail['combined']['visits'] ?? 0),
            'users'        => (int) ($detail['combined']['users'] ?? 0),
            'bounce_rate'  => (float) ($detail['combined']['bounce_rate'] ?? 0),
            'avg_duration' => (float) ($detail['combined']['avg_duration'] ?? 0),
            'conversions'  => (int) ($detail['combined']['conversions'] ?? 0),
            'ym_pageviews' => (int) ($detail['yandex']['pageviews'] ?? 0),
            'ga_pageviews' => (int) ($detail['google']['pageviews'] ?? 0),
            'series'       => $detail['series']['combined'] ?? [],
            'labels'       => $detail['series']['labels'] ?? [],
        ];
    }

    /**
     * Batch-preload analytics metrics for a collection of Eloquent models to avoid N+1 queries in Grids.
     *
     * @param iterable<Model> $models Models iterable.
     * @param int             $days   Lookback window in days.
     *
     * @return array<string, array<string, mixed>>
     */
    public function preloadStatsForModels(iterable $models, int $days = 30): array
    {
        $stats = [];
        $enabledProviders = AnalyticsSetting::enabledProviders();
        if (empty($enabledProviders) || !$this->tableExists((new AnalyticsPageMetric())->getTable())) {
            return $stats;
        }

        $hashToKey = [];
        foreach ($models as $model) {
            if (!$model instanceof Model) {
                continue;
            }
            $url = $this->resolveUrlForModel($model);
            if ($url !== null) {
                $hashToKey[sha1($url)][] = ['id' => (string) $model->getKey(), 'path' => $url];
            }
        }

        if (empty($hashToKey)) {
            return $stats;
        }

        $from = Carbon::today()->subDays(max(1, $days) - 1)->format('Y-m-d');
        $to = Carbon::today()->format('Y-m-d');
        $strategy = AnalyticsSetting::getValue('combined_strategy', 'smart');
        $primary = AnalyticsSetting::getValue('primary_provider', 'yandex');

        $rows = AnalyticsPageMetric::query()
            ->whereIn('path_hash', array_keys($hashToKey))
            ->whereIn('provider', $enabledProviders)
            ->forPeriod($from, $to)
            ->get();

        $byHash = [];
        foreach ($rows as $row) {
            $h = (string) $row->path_hash;
            $p = (string) $row->provider;
            if (!isset($byHash[$h])) {
                $byHash[$h] = ['yandex' => [], 'google' => []];
            }
            if (isset($byHash[$h][$p])) {
                $byHash[$h][$p][] = [
                    'pageviews'    => (int) $row->pageviews,
                    'visits'       => (int) $row->visits,
                    'users'        => (int) $row->users,
                    'bounce_rate'  => (float) $row->bounce_rate,
                    'avg_duration' => (float) $row->avg_duration,
                    'conversions'  => (int) $row->conversions,
                ];
            }
        }

        foreach ($hashToKey as $hash => $entries) {
            $ym = isset($byHash[$hash]['yandex']) ? $this->sumDailyBuckets($byHash[$hash]['yandex']) : null;
            $ga = isset($byHash[$hash]['google']) ? $this->sumDailyBuckets($byHash[$hash]['google']) : null;
            $comb = CombinedMetricsService::combinePair($ym, $ga, $strategy, $primary);

            foreach ($entries as $entry) {
                $stats[$entry['id']] = [
                    'path'         => $entry['path'],
                    'days'         => $days,
                    'pageviews'    => (int) $comb['pageviews'],
                    'visits'       => (int) $comb['visits'],
                    'bounce_rate'  => (float) $comb['bounce_rate'],
                    'avg_duration' => (float) $comb['avg_duration'],
                    'conversions'  => (int) $comb['conversions'],
                    'ym_pageviews' => (int) ($ym['pageviews'] ?? 0),
                    'ga_pageviews' => (int) ($ga['pageviews'] ?? 0),
                ];
            }
        }

        return $stats;
    }

    /**
     * Resolve the normalized public URL for an Eloquent model via its method or registered source.
     *
     * @param Model $model Eloquent model instance.
     *
     * @return string|null
     */
    public function resolveUrlForModel(Model $model): ?string
    {
        if (method_exists($model, 'getAnalyticsUrl')) {
            $url = $model->getAnalyticsUrl();
            if (is_string($url) && trim($url) !== '') {
                return AnalyticsPageMetric::normalizePath($url);
            }
        }

        $source = $this->findSourceForClass(get_class($model));
        if ($source !== null) {
            return AnalyticsContentSource::resolveUrlForSource($source, $model);
        }

        return null;
    }

    /**
     * Aggregate page metrics indexed by `path_hash` and provider.
     *
     * @param string $from Start date (`Y-m-d`).
     * @param string $to   End date (`Y-m-d`).
     *
     * @return array<string, array<string, mixed>>
     */
    protected function aggregatePagesByHash(string $from, string $to): array
    {
        $enabledProviders = AnalyticsSetting::enabledProviders();
        if (empty($enabledProviders) || !$this->tableExists((new AnalyticsPageMetric())->getTable())) {
            return [];
        }

        $rows = AnalyticsPageMetric::query()
            ->whereIn('provider', $enabledProviders)
            ->forPeriod($from, $to)
            ->get();
        $result = [];

        foreach ($rows as $row) {
            $h = (string) $row->path_hash;
            $p = (string) $row->provider;
            if (!isset($result[$h])) {
                $result[$h] = [
                    'path'       => (string) $row->path,
                    'page_title' => null,
                    'yandex'     => [],
                    'google'     => [],
                ];
            }
            if ($result[$h]['page_title'] === null && !empty($row->page_title)) {
                $result[$h]['page_title'] = (string) $row->page_title;
            }
            if (isset($result[$h][$p])) {
                $result[$h][$p][] = [
                    'pageviews'    => (int) $row->pageviews,
                    'visits'       => (int) $row->visits,
                    'users'        => (int) $row->users,
                    'bounce_rate'  => (float) $row->bounce_rate,
                    'avg_duration' => (float) $row->avg_duration,
                    'conversions'  => (int) $row->conversions,
                ];
            }
        }

        foreach ($result as &$entry) {
            $entry['yandex'] = $this->sumDailyBuckets($entry['yandex']);
            $entry['google'] = $this->sumDailyBuckets($entry['google']);
        }
        unset($entry);

        return $result;
    }

    /**
     * Sum an array of daily page buckets using visit-weighted averages for rates.
     *
     * @param array<int|string, array<string, mixed>> $rows Daily buckets.
     *
     * @return array<string, float|int>
     */
    protected function sumDailyBuckets(array $rows): array
    {
        $pv = 0;
        $visits = 0;
        $users = 0;
        $conv = 0;
        $bounceW = 0.0;
        $durW = 0.0;
        $wTotal = 0.0;

        foreach ($rows as $row) {
            $v = (int) ($row['visits'] ?? 0);
            $p = (int) ($row['pageviews'] ?? 0);
            $w = $v > 0 ? (float) $v : (float) $p;

            $pv += $p;
            $visits += $v;
            $users += (int) ($row['users'] ?? 0);
            $conv += (int) ($row['conversions'] ?? 0);
            if ($w > 0) {
                $bounceW += ((float) ($row['bounce_rate'] ?? 0)) * $w;
                $durW += ((float) ($row['avg_duration'] ?? 0)) * $w;
                $wTotal += $w;
            }
        }

        return [
            'pageviews'    => $pv,
            'visits'       => $visits,
            'users'        => $users,
            'new_users'    => 0,
            'bounce_rate'  => $wTotal > 0 ? round($bounceW / $wTotal, 2) : 0.0,
            'avg_duration' => $wTotal > 0 ? round($durW / $wTotal, 2) : 0.0,
            'page_depth'   => $visits > 0 ? round($pv / $visits, 2) : 1.0,
            'conversions'  => $conv,
            'revenue'      => 0.0,
        ];
    }

    /**
     * Select active bucket according to mode/strategy.
     *
     * @param array<string, mixed>|null $ym       Yandex totals.
     * @param array<string, mixed>|null $ga       Google totals.
     * @param string                    $mode     View mode.
     * @param string                    $strategy Aggregation strategy.
     * @param string                    $primary  Primary provider.
     *
     * @return array<string, float|int|string>
     */
    protected function selectBucket(?array $ym, ?array $ga, string $mode, string $strategy, string $primary): array
    {
        if ($mode === 'yandex') {
            return CombinedMetricsService::combinePair($ym, null, 'primary_fallback', 'yandex');
        }
        if ($mode === 'google') {
            return CombinedMetricsService::combinePair(null, $ga, 'primary_fallback', 'google');
        }

        return CombinedMetricsService::combinePair($ym, $ga, $strategy, $primary);
    }

    /**
     * Apply optional published/status filter defined on a content source.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query  Eloquent builder.
     * @param array<string, mixed>                  $source Source definition.
     *
     * @return void
     */
    protected function applyStatusFilter($query, array $source): void
    {
        $col = trim((string) ($source['status_column'] ?? ''));
        $val = (string) ($source['status_value'] ?? '');
        if ($col !== '' && $val !== '') {
            $query->where($col, $val);
        }
    }

    /**
     * Optionally read SEO metadata flags if `laveroadmin/seo` is installed.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function loadSeoMetaMap(): array
    {
        if (!$this->seoTableExists()) {
            return [];
        }

        $map = [];
        try {
            $conn = config('admin.database.connection') ?: config('database.default');
            $table = config('admin.extensions.seo.model_meta_table', 'seo_model_meta');
            $rows = DB::connection($conn)->table($table)->get(['seoable_type', 'seoable_id', 'title', 'robots']);
            foreach ($rows as $row) {
                $key = $row->seoable_type . '|' . $row->seoable_id;
                $map[$key] = [
                    'has_title' => trim((string) ($row->title ?? '')) !== '',
                    'title_len' => mb_strlen(trim((string) ($row->title ?? ''))),
                    'noindex'   => str_contains(strtolower((string) ($row->robots ?? '')), 'noindex'),
                ];
            }
        } catch (\Throwable) {
            return [];
        }

        return $map;
    }

    /**
     * Return empty model stats payload.
     *
     * @param string|null $url  Resolved URL path.
     * @param int         $days Lookback days.
     *
     * @return array<string, mixed>
     */
    protected function emptyModelStats(?string $url, int $days): array
    {
        return [
            'path'         => $url,
            'days'         => $days,
            'pageviews'    => 0,
            'visits'       => 0,
            'users'        => 0,
            'bounce_rate'  => 0.0,
            'avg_duration' => 0.0,
            'conversions'  => 0,
            'ym_pageviews' => 0,
            'ga_pageviews' => 0,
            'series'       => [],
            'labels'       => [],
        ];
    }

    /**
     * Check whether the optional `seo_model_meta` table exists.
     *
     * @return bool
     */
    protected function seoTableExists(): bool
    {
        return $this->tableExists(config('admin.extensions.seo.model_meta_table', 'seo_model_meta'));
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
