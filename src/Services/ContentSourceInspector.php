<?php

namespace LaveroAdmin\Admin\Analytics\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsContentSource;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsPageMetric;

/**
 * Discovers Eloquent models, introspects schemas, infers URL patterns, and previews analytics matches.
 */
class ContentSourceInspector
{
    /**
     * Recursively discover concrete Eloquent models under `app/Models`.
     *
     * @param int $maxDepth Maximum directory recursion depth.
     *
     * @return array<int, array<string, mixed>>
     */
    public function discoverModels(int $maxDepth = 3): array
    {
        $modelsDir = function_exists('app_path') ? app_path('Models') : '';
        if ($modelsDir === '' || !is_dir($modelsDir)) {
            return [];
        }

        $registered = [];
        try {
            foreach (app(ContentCorrelationService::class)->getActiveSources() as $src) {
                $cls = (string) ($src['model_class'] ?? '');
                if ($cls !== '') {
                    $registered[$cls] = true;
                }
            }
        } catch (\Throwable) {
        }

        $found = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($modelsDir, \FilesystemIterator::SKIP_DOTS)
        );
        $iterator->setMaxDepth($maxDepth);

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = ltrim(str_replace(['\\', $modelsDir], ['/', ''], $file->getPathname()), '/');
            $class = 'App\\Models\\' . str_replace('/', '\\', substr($relative, 0, -4));

            if (!class_exists($class)) {
                continue;
            }

            try {
                $ref = new \ReflectionClass($class);
                if ($ref->isAbstract() || $ref->isInterface() || $ref->isTrait() || !$ref->isSubclassOf(Model::class)) {
                    continue;
                }

                /** @var Model $instance */
                $instance = $ref->newInstanceWithoutConstructor();
                $shortName = $ref->getShortName();

                $found[] = [
                    'class'      => $class,
                    'name'       => $shortName,
                    'label'      => Str::headline(Str::pluralStudly($shortName)),
                    'key'        => Str::snake(Str::pluralStudly($shortName)),
                    'table'      => $instance->getTable(),
                    'registered' => isset($registered[$class]),
                ];
            } catch (\Throwable) {
                continue;
            }
        }

        usort($found, static function (array $a, array $b): int {
            if ($a['registered'] !== $b['registered']) {
                return $a['registered'] ? 1 : -1;
            }

            return strcmp($a['name'], $b['name']);
        });

        return $found;
    }

    /**
     * Inspect an Eloquent model class and propose smart Content Source defaults.
     *
     * @param string $modelClass Fully-qualified Eloquent model class name.
     *
     * @return array<string, mixed>
     */
    public function inspectModel(string $modelClass): array
    {
        $modelClass = ltrim(trim($modelClass), '\\');
        if ($modelClass === '' || !class_exists($modelClass)) {
            return [
                'ok'    => false,
                'error' => trans('lavero-admin-analytics::analytics.source_model_not_found'),
            ];
        }

        try {
            $ref = new \ReflectionClass($modelClass);
            if ($ref->isAbstract() || !$ref->isSubclassOf(Model::class)) {
                return [
                    'ok'    => false,
                    'error' => trans('lavero-admin-analytics::analytics.source_model_invalid'),
                ];
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }

        /** @var Model $instance */
        $instance = new $modelClass();
        $table = $instance->getTable();
        $conn = $instance->getConnectionName();
        $columns = [];
        $totalRecords = 0;

        try {
            $schema = Schema::connection($conn);
            if ($schema->hasTable($table)) {
                $columns = $schema->getColumnListing($table);
                $totalRecords = (int) $modelClass::query()->count();
            }
        } catch (\Throwable) {
        }

        $shortName = $ref->getShortName();
        $kebabPlural = Str::kebab(Str::pluralStudly($shortName));
        $snakePlural = Str::snake(Str::pluralStudly($shortName));

        $titleCol = $this->pickColumn($columns, ['title', 'name', 'heading', 'subject', 'label', 'caption']) ?? 'title';
        $slugCol = $this->pickColumn($columns, ['slug', 'code', 'handle', 'alias', 'uri', 'url']) ?? 'id';
        $dateCol = $this->pickColumn($columns, ['published_at', 'publish_at', 'posted_at', 'created_at', 'date']);

        $statusCol = null;
        $statusVal = null;
        $statusCandidates = [
            'is_published' => '1',
            'published'    => '1',
            'is_active'    => '1',
            'active'       => '1',
            'is_enabled'   => '1',
            'enabled'      => '1',
            'status'       => 'published',
        ];
        foreach ($statusCandidates as $col => $defaultVal) {
            if (in_array($col, $columns, true)) {
                $statusCol = $col;
                $statusVal = $defaultVal;
                break;
            }
        }

        $urlPattern = $this->inferUrlPattern($modelClass, $kebabPlural, $slugCol, $columns);
        $adminEditPattern = $this->inferAdminEditPattern($kebabPlural, $snakePlural);

        $suggestions = [
            'label'              => Str::headline(Str::pluralStudly($shortName)),
            'key'                => $snakePlural,
            'model_class'        => $modelClass,
            'url_pattern'        => $urlPattern,
            'title_column'       => $titleCol,
            'slug_column'        => $slugCol,
            'date_column'        => $dateCol ?? '',
            'status_column'      => $statusCol ?? '',
            'status_value'       => $statusVal ?? '',
            'admin_edit_pattern' => $adminEditPattern ?? '',
        ];

        return [
            'ok'            => true,
            'table'         => $table,
            'columns'       => array_values($columns),
            'total_records' => $totalRecords,
            'suggestions'   => $suggestions,
        ];
    }

    /**
     * Preview resolved public URLs for real records and check how many match synced analytics traffic.
     *
     * @param array<string, mixed> $config Draft or saved content source configuration.
     * @param int                  $limit  Number of sample records to display.
     *
     * @return array<string, mixed>
     */
    public function previewPattern(array $config, int $limit = 6): array
    {
        $modelClass = ltrim(trim((string) ($config['model_class'] ?? '')), '\\');
        $urlPattern = trim((string) ($config['url_pattern'] ?? ''));

        if ($modelClass === '' || !class_exists($modelClass)) {
            return ['ok' => false, 'error' => trans('lavero-admin-analytics::analytics.source_model_not_found')];
        }
        if ($urlPattern === '') {
            return ['ok' => false, 'error' => trans('lavero-admin-analytics::analytics.source_url_required')];
        }

        $source = [
            'model_class'   => $modelClass,
            'url_pattern'   => $urlPattern,
            'title_column'  => (string) ($config['title_column'] ?? 'title'),
            'slug_column'   => (string) ($config['slug_column'] ?? 'slug'),
            'status_column' => (string) ($config['status_column'] ?? ''),
            'status_value'  => (string) ($config['status_value'] ?? ''),
        ];

        $titleCol = $source['title_column'] !== '' ? $source['title_column'] : 'title';
        $samples = [];
        $hashMap = [];

        try {
            $query = $modelClass::query();
            if ($source['status_column'] !== '' && $source['status_value'] !== '') {
                $query->where($source['status_column'], $source['status_value']);
            }
            $models = $query->orderByDesc((new $modelClass())->getKeyName())->limit(max(1, min(15, $limit)))->get();
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }

        foreach ($models as $model) {
            if (!$model instanceof Model) {
                continue;
            }
            $url = AnalyticsContentSource::resolveUrlForSource($source, $model);
            $hash = $url !== null ? sha1($url) : null;
            if ($hash !== null) {
                $hashMap[$hash] = true;
            }
            $samples[] = [
                'id'            => (string) $model->getKey(),
                'title'         => (string) ($model->getAttribute($titleCol) ?? ('#' . $model->getKey())),
                'url'           => $url,
                'hash'          => $hash,
                'matched'       => false,
                'matched_views' => 0,
            ];
        }

        // Probe synced page metrics for sample hashes.
        $viewsByHash = [];
        $conn = config('admin.database.connection') ?: config('database.default');
        $pagesTable = (new AnalyticsPageMetric())->getTable();
        $hasPages = false;
        try {
            $hasPages = Schema::connection($conn)->hasTable($pagesTable);
            if ($hasPages && !empty($hashMap)) {
                $viewsByHash = DB::connection($conn)
                    ->table($pagesTable)
                    ->whereIn('path_hash', array_keys($hashMap))
                    ->select('path_hash', DB::raw('SUM(pageviews) as total_views'))
                    ->groupBy('path_hash')
                    ->pluck('total_views', 'path_hash')
                    ->map(static fn ($v): int => (int) $v)
                    ->all();
            }
        } catch (\Throwable) {
        }

        $matchedSamples = 0;
        foreach ($samples as &$sample) {
            if ($sample['hash'] !== null && isset($viewsByHash[$sample['hash']])) {
                $sample['matched'] = true;
                $sample['matched_views'] = $viewsByHash[$sample['hash']];
                $matchedSamples++;
            }
            unset($sample['hash']);
        }
        unset($sample);

        // Estimate broader match count across up to 500 records.
        $totalSampled = 0;
        $totalMatched = 0;
        if ($hasPages) {
            try {
                $scanHashes = [];
                $scanQuery = $modelClass::query();
                if ($source['status_column'] !== '' && $source['status_value'] !== '') {
                    $scanQuery->where($source['status_column'], $source['status_value']);
                }
                foreach ($scanQuery->limit(500)->get() as $m) {
                    if (!$m instanceof Model) {
                        continue;
                    }
                    $totalSampled++;
                    $u = AnalyticsContentSource::resolveUrlForSource($source, $m);
                    if ($u !== null) {
                        $scanHashes[sha1($u)] = true;
                    }
                }
                foreach (array_chunk(array_keys($scanHashes), 250) as $chunk) {
                    $totalMatched += (int) DB::connection($conn)
                        ->table($pagesTable)
                        ->whereIn('path_hash', $chunk)
                        ->distinct()
                        ->count('path_hash');
                }
            } catch (\Throwable) {
            }
        }

        return [
            'ok'              => true,
            'samples'         => $samples,
            'matched_samples' => $matchedSamples,
            'total_sampled'   => $totalSampled,
            'total_matched'   => $totalMatched,
        ];
    }

    /**
     * Pick the first matching column name from a priority candidate list.
     *
     * @param array<int, string> $columns    Actual table columns.
     * @param array<int, string> $candidates Preferred column names.
     *
     * @return string|null
     */
    protected function pickColumn(array $columns, array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if (in_array($candidate, $columns, true)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Infer the most likely public URL pattern using existing analytics traffic or registered routes.
     *
     * @param string             $modelClass  Model FQCN.
     * @param string             $kebabPlural Pluralized kebab-case resource slug.
     * @param string             $slugCol     Detected slug column.
     * @param array<int, string> $columns     Table columns.
     *
     * @return string
     */
    protected function inferUrlPattern(string $modelClass, string $kebabPlural, string $slugCol, array $columns): string
    {
        $placeholder = in_array($slugCol, $columns, true) ? '{' . $slugCol . '}' : '{id}';

        // 1. Check synced analytics paths against actual model slugs for an exact prefix match.
        try {
            $conn = config('admin.database.connection') ?: config('database.default');
            $pagesTable = (new AnalyticsPageMetric())->getTable();
            if ($slugCol !== 'id' && in_array($slugCol, $columns, true) && Schema::connection($conn)->hasTable($pagesTable)) {
                $sampleValues = $modelClass::query()
                    ->whereNotNull($slugCol)
                    ->where($slugCol, '!=', '')
                    ->limit(5)
                    ->pluck($slugCol)
                    ->map(static fn ($v): string => trim((string) $v))
                    ->filter(static fn (string $v): bool => strlen($v) >= 3)
                    ->all();

                $prefixCounts = [];
                foreach ($sampleValues as $val) {
                    $matches = DB::connection($conn)
                        ->table($pagesTable)
                        ->where('path', 'like', '%/' . $val)
                        ->limit(5)
                        ->pluck('path');
                    foreach ($matches as $path) {
                        $pathStr = (string) $path;
                        $suffix = '/' . $val;
                        if (str_ends_with($pathStr, $suffix)) {
                            $prefix = substr($pathStr, 0, -strlen($suffix));
                            $prefixCounts[$prefix] = ($prefixCounts[$prefix] ?? 0) + 1;
                        }
                    }
                }
                if (!empty($prefixCounts)) {
                    arsort($prefixCounts);
                    $bestPrefix = (string) array_key_first($prefixCounts);

                    return $bestPrefix . '/' . $placeholder;
                }
            }
        } catch (\Throwable) {
        }

        // 2. Check registered public GET routes matching the resource segment.
        try {
            $adminPrefix = trim((string) config('admin.route.prefix', 'admin'), '/');
            $singular = Str::singular($kebabPlural);
            foreach (Route::getRoutes() as $route) {
                $uri = ltrim($route->uri(), '/');
                if ($adminPrefix !== '' && str_starts_with($uri, $adminPrefix . '/')) {
                    continue;
                }
                if (!in_array('GET', $route->methods(), true) || !str_contains($uri, '{')) {
                    continue;
                }
                if (str_starts_with($uri, $kebabPlural . '/') || str_starts_with($uri, $singular . '/')) {
                    $normalized = preg_replace('/\{[^}]+\}/', $placeholder, $uri) ?? $uri;

                    return '/' . ltrim($normalized, '/');
                }
            }
        } catch (\Throwable) {
        }

        // 3. Sensible default fallback.
        return '/' . $kebabPlural . '/' . $placeholder;
    }

    /**
     * Infer a matching LaveroAdmin edit route pattern if registered.
     *
     * @param string $kebabPlural Kebab-case plural resource name.
     * @param string $snakePlural Snake-case plural resource name.
     *
     * @return string|null
     */
    protected function inferAdminEditPattern(string $kebabPlural, string $snakePlural): ?string
    {
        try {
            $adminPrefix = trim((string) config('admin.route.prefix', 'admin'), '/');
            $candidates = array_unique([
                $kebabPlural,
                $snakePlural,
                Str::singular($kebabPlural),
                Str::singular($snakePlural),
            ]);

            foreach (Route::getRoutes() as $route) {
                $uri = ltrim($route->uri(), '/');
                if ($adminPrefix !== '') {
                    if (!str_starts_with($uri, $adminPrefix . '/')) {
                        continue;
                    }
                    $uri = substr($uri, strlen($adminPrefix) + 1);
                }

                if (!str_ends_with($uri, '/edit')) {
                    continue;
                }

                foreach ($candidates as $cand) {
                    if (preg_match('#^' . preg_quote($cand, '#') . '/\{[^}]+\}/edit$#', $uri) === 1) {
                        return $cand . '/{id}/edit';
                    }
                }
            }
        } catch (\Throwable) {
        }

        return null;
    }
}
