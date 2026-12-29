<?php

namespace LaveroAdmin\Admin\Analytics\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Eloquent content source definition mapping site models to public URLs and admin edit links.
 */
class AnalyticsContentSource extends Model
{
    /**
     * Cache key for active content sources.
     *
     * @var string
     */
    public const CACHE_KEY = 'lavero_analytics_content_sources_v1';

    /**
     * Mass-assignable attributes.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'key',
        'label',
        'model_class',
        'url_pattern',
        'title_column',
        'slug_column',
        'date_column',
        'status_column',
        'status_value',
        'admin_edit_pattern',
        'is_active',
    ];

    /**
     * Attribute type casts.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Initialize connection and table name from LaveroAdmin config.
     *
     * @param array<string, mixed> $attributes Initial model attributes.
     */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        $this->setTable(config('admin.extensions.analytics.content_sources_table', 'analytics_content_sources'));
    }

    /**
     * Return all active database content sources from permanent cache.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function allActiveCached(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, function (): array {
                $instance = new static();
                $conn = $instance->getConnectionName();
                if (!Schema::connection($conn)->hasTable($instance->getTable())) {
                    return [];
                }

                return static::query()
                    ->where('is_active', true)
                    ->orderBy('label')
                    ->get()
                    ->map(static fn (self $item): array => $item->toArray())
                    ->all();
            });
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Resolve the normalized public URL path for a given Eloquent model using a URL pattern.
     *
     * @param array<string, mixed> $source Source configuration array.
     * @param Model                $model  Eloquent model instance.
     *
     * @return string|null
     */
    public static function resolveUrlForSource(array $source, Model $model): ?string
    {
        if (isset($source['url_resolver']) && is_callable($source['url_resolver'])) {
            $resolved = ($source['url_resolver'])($model);

            return is_string($resolved) && trim($resolved) !== ''
                ? AnalyticsPageMetric::normalizePath($resolved)
                : null;
        }

        $pattern = trim((string) ($source['url_pattern'] ?? ''));
        if ($pattern === '') {
            return null;
        }

        $url = preg_replace_callback('/\{([a-zA-Z0-9_]+)\}/', static function (array $matches) use ($model): string {
            $attr = $matches[1];
            if ($attr === 'id') {
                return (string) $model->getKey();
            }
            $value = $model->getAttribute($attr);
            if ($value === null || !is_scalar($value)) {
                return '';
            }

            return trim((string) $value);
        }, $pattern);

        if (!is_string($url) || trim($url) === '' || str_contains($url, '//')) {
            if (!is_string($url) || trim($url) === '') {
                return null;
            }
        }

        // Reject unresolved placeholders or empty dynamic segments (e.g. "/blog/").
        if (preg_match('/\{[a-zA-Z0-9_]+\}/', $url) === 1) {
            return null;
        }

        $normalized = AnalyticsPageMetric::normalizePath($url);
        if (str_contains($pattern, '{') && $normalized === '/') {
            return null;
        }

        return $normalized;
    }

    /**
     * Resolve the LaveroAdmin edit URL for a given Eloquent model when configured.
     *
     * @param array<string, mixed> $source Source configuration array.
     * @param Model                $model  Eloquent model instance.
     *
     * @return string|null
     */
    public static function resolveAdminEditUrlForSource(array $source, Model $model): ?string
    {
        $pattern = trim((string) ($source['admin_edit_pattern'] ?? ''));
        if ($pattern === '') {
            return null;
        }

        $path = str_replace('{id}', (string) $model->getKey(), $pattern);
        $path = preg_replace_callback('/\{([a-zA-Z0-9_]+)\}/', static function (array $matches) use ($model): string {
            $val = $model->getAttribute($matches[1]);

            return is_scalar($val) ? (string) $val : '';
        }, $path) ?? $path;

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        if (function_exists('admin_url')) {
            return admin_url(ltrim($path, '/'));
        }

        return '/' . trim((string) config('admin.route.prefix', 'admin'), '/') . '/' . ltrim($path, '/');
    }

    /**
     * Resolve the public URL path for a model using this source record.
     *
     * @param Model $model Eloquent model instance.
     *
     * @return string|null
     */
    public function resolveUrlForModel(Model $model): ?string
    {
        return static::resolveUrlForSource($this->toArray(), $model);
    }

    /**
     * Resolve the admin edit URL for a model using this source record.
     *
     * @param Model $model Eloquent model instance.
     *
     * @return string|null
     */
    public function resolveAdminEditUrl(Model $model): ?string
    {
        return static::resolveAdminEditUrlForSource($this->toArray(), $model);
    }

    /**
     * Flush cached active content sources.
     *
     * @return void
     */
    public static function flushCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable) {
        }
    }

    /**
     * Register model lifecycle hooks.
     *
     * @return void
     */
    protected static function booted(): void
    {
        static::saved(static fn () => static::flushCache());
        static::deleted(static fn () => static::flushCache());
    }
}
