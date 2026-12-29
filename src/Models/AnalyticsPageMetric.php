<?php

namespace LaveroAdmin\Admin\Analytics\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Daily per-URL metrics stored per provider with optional Eloquent content link.
 */
class AnalyticsPageMetric extends Model
{
    /**
     * Mass-assignable attributes.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'date',
        'provider',
        'path_hash',
        'path',
        'page_title',
        'model_type',
        'model_id',
        'pageviews',
        'visits',
        'users',
        'entrances',
        'bounce_rate',
        'avg_duration',
        'conversions',
    ];

    /**
     * Attribute type casts.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'date'         => 'date:Y-m-d',
        'pageviews'    => 'integer',
        'visits'       => 'integer',
        'users'        => 'integer',
        'entrances'    => 'integer',
        'bounce_rate'  => 'float',
        'avg_duration' => 'float',
        'conversions'  => 'integer',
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
        $this->setTable(config('admin.extensions.analytics.pages_table', 'analytics_page_metrics'));
    }

    /**
     * Compute a fixed-length SHA-1 hash for a normalized URL path.
     *
     * @param string $path Raw or normalized URL path.
     *
     * @return string
     */
    public static function pathHash(string $path): string
    {
        return sha1(static::normalizePath($path));
    }

    /**
     * Normalize a URL or path into a canonical relative path for cross-provider matching.
     *
     * Strips scheme, host, query string, and fragment; decodes percent-encoding safely;
     * collapses duplicate slashes; trims trailing slashes (except root `/`).
     *
     * @param string $rawUrl Raw URL or relative path.
     *
     * @return string
     */
    public static function normalizePath(string $rawUrl): string
    {
        $raw = trim($rawUrl);
        if ($raw === '' || $raw === '/') {
            return '/';
        }

        $path = $raw;
        if (str_contains($raw, '://') || str_starts_with($raw, '//')) {
            $parsed = parse_url($raw);
            $path = is_array($parsed) ? (string) ($parsed['path'] ?? '/') : '/';
        } else {
            $qPos = strpos($path, '?');
            if ($qPos !== false) {
                $path = substr($path, 0, $qPos);
            }
            $hPos = strpos($path, '#');
            if ($hPos !== false) {
                $path = substr($path, 0, $hPos);
            }
        }

        $decoded = rawurldecode($path);
        if (mb_check_encoding($decoded, 'UTF-8')) {
            $path = $decoded;
        }

        $path = str_replace('\\', '/', $path);
        $path = preg_replace('#/+#', '/', $path) ?? '/';

        if (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }

        if (strlen($path) > 1) {
            $path = rtrim($path, '/');
        }

        if ($path === '') {
            return '/';
        }

        return mb_substr($path, 0, 500);
    }

    /**
     * Filter records to an inclusive date range.
     *
     * @param Builder $query Query builder instance.
     * @param string  $from  Start date (`Y-m-d`).
     * @param string  $to    End date (`Y-m-d`).
     *
     * @return Builder
     */
    public function scopeForPeriod(Builder $query, string $from, string $to): Builder
    {
        return $query->whereBetween('date', [$from, $to]);
    }

    /**
     * Filter records by provider code.
     *
     * @param Builder $query    Query builder instance.
     * @param string  $provider Provider identifier.
     *
     * @return Builder
     */
    public function scopeForProvider(Builder $query, string $provider): Builder
    {
        return $query->where('provider', $provider);
    }
}
