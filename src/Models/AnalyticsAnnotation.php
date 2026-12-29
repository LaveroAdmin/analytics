<?php

namespace LaveroAdmin\Admin\Analytics\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Chart annotation representing a site release, SEO change, campaign, or incident.
 */
class AnalyticsAnnotation extends Model
{
    /**
     * Supported annotation categories mapped to default hex colors.
     *
     * @var array<string, string>
     */
    public const CATEGORY_COLORS = [
        'release'  => '#3b82f6',
        'seo'      => '#10b981',
        'campaign' => '#f59e0b',
        'content'  => '#8b5cf6',
        'incident' => '#ef4444',
        'other'    => '#64748b',
    ];

    /**
     * Mass-assignable attributes.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'event_date',
        'title',
        'category',
        'color',
        'notes',
        'url_path',
        'created_by',
    ];

    /**
     * Attribute type casts.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'event_date' => 'date:Y-m-d',
        'created_by' => 'integer',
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
        $this->setTable(config('admin.extensions.analytics.annotations_table', 'analytics_annotations'));
    }

    /**
     * Resolve default hex color for a given category code.
     *
     * @param string $category Category slug.
     *
     * @return string
     */
    public static function colorForCategory(string $category): string
    {
        return self::CATEGORY_COLORS[$category] ?? self::CATEGORY_COLORS['other'];
    }
}
