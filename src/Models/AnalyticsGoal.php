<?php

namespace LaveroAdmin\Admin\Analytics\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Unified conversion goal mapping Yandex Metrika goal IDs/targets and GA4 event names.
 */
class AnalyticsGoal extends Model
{
    /**
     * Cache key for active goals.
     *
     * @var string
     */
    public const CACHE_KEY = 'lavero_analytics_goals_v1';

    /**
     * Mass-assignable attributes.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'slug',
        'yandex_goal_id',
        'yandex_goal_target',
        'ga4_event_name',
        'default_value',
        'category',
        'description',
        'is_active',
    ];

    /**
     * Attribute type casts.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'default_value' => 'float',
        'is_active'     => 'boolean',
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
        $this->setTable(config('admin.extensions.analytics.goals_table', 'analytics_goals'));
    }

    /**
     * Return all active goals from permanent cache.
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
                    ->orderBy('name')
                    ->get()
                    ->map(static fn (self $goal): array => $goal->toArray())
                    ->all();
            });
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Build a compact map keyed by slug for the frontend JS event bridge.
     *
     * @return array<string, array<string, string|null>>
     */
    public static function frontendMap(): array
    {
        $map = [];
        foreach (static::allActiveCached() as $goal) {
            $slug = (string) ($goal['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            $map[$slug] = [
                'yandex' => !empty($goal['yandex_goal_target']) ? (string) $goal['yandex_goal_target'] : null,
                'ga4'    => !empty($goal['ga4_event_name']) ? (string) $goal['ga4_event_name'] : null,
            ];
        }

        return $map;
    }

    /**
     * Flush cached active goals.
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
