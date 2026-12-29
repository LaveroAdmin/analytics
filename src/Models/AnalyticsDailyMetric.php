<?php

namespace LaveroAdmin\Admin\Analytics\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Daily aggregate site metrics stored per provider (`yandex` or `google`).
 */
class AnalyticsDailyMetric extends Model
{
    /**
     * Provider identifier for Yandex Metrika.
     *
     * @var string
     */
    public const PROVIDER_YANDEX = 'yandex';

    /**
     * Provider identifier for Google Analytics 4.
     *
     * @var string
     */
    public const PROVIDER_GOOGLE = 'google';

    /**
     * Mass-assignable attributes.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'date',
        'provider',
        'visits',
        'users',
        'new_users',
        'pageviews',
        'bounce_rate',
        'avg_duration',
        'page_depth',
        'conversions',
        'revenue',
        'extra',
    ];

    /**
     * Attribute type casts.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'date'         => 'date:Y-m-d',
        'visits'       => 'integer',
        'users'        => 'integer',
        'new_users'    => 'integer',
        'pageviews'    => 'integer',
        'bounce_rate'  => 'float',
        'avg_duration' => 'float',
        'page_depth'   => 'float',
        'conversions'  => 'integer',
        'revenue'      => 'float',
        'extra'        => 'array',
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
        $this->setTable(config('admin.extensions.analytics.daily_table', 'analytics_daily_metrics'));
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
