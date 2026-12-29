<?php

namespace LaveroAdmin\Admin\Analytics\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Daily breakdown metrics by traffic source, technology, geography, or goal/event.
 */
class AnalyticsDimensionMetric extends Model
{
    /**
     * Dimension type for unified traffic channels.
     *
     * @var string
     */
    public const TYPE_CHANNEL = 'channel';

    /**
     * Dimension type for traffic sources / mediums.
     *
     * @var string
     */
    public const TYPE_SOURCE = 'source';

    /**
     * Dimension type for UTM campaigns.
     *
     * @var string
     */
    public const TYPE_UTM_CAMPAIGN = 'utm_campaign';

    /**
     * Dimension type for organic search phrases.
     *
     * @var string
     */
    public const TYPE_SEARCH_PHRASE = 'search_phrase';

    /**
     * Dimension type for device categories.
     *
     * @var string
     */
    public const TYPE_DEVICE = 'device';

    /**
     * Dimension type for browsers.
     *
     * @var string
     */
    public const TYPE_BROWSER = 'browser';

    /**
     * Dimension type for operating systems.
     *
     * @var string
     */
    public const TYPE_OS = 'os';

    /**
     * Dimension type for countries.
     *
     * @var string
     */
    public const TYPE_COUNTRY = 'country';

    /**
     * Dimension type for cities.
     *
     * @var string
     */
    public const TYPE_CITY = 'city';

    /**
     * Dimension type for goals and conversion events.
     *
     * @var string
     */
    public const TYPE_GOAL = 'goal';

    /**
     * All supported dimension types.
     *
     * @var array<int, string>
     */
    public const ALL_TYPES = [
        self::TYPE_CHANNEL,
        self::TYPE_SOURCE,
        self::TYPE_UTM_CAMPAIGN,
        self::TYPE_SEARCH_PHRASE,
        self::TYPE_DEVICE,
        self::TYPE_BROWSER,
        self::TYPE_OS,
        self::TYPE_COUNTRY,
        self::TYPE_CITY,
        self::TYPE_GOAL,
    ];

    /**
     * Mass-assignable attributes.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'date',
        'provider',
        'dimension_type',
        'dimension_hash',
        'dimension_key',
        'dimension_label',
        'visits',
        'users',
        'pageviews',
        'bounce_rate',
        'avg_duration',
        'conversions',
        'revenue',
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
        'pageviews'    => 'integer',
        'bounce_rate'  => 'float',
        'avg_duration' => 'float',
        'conversions'  => 'integer',
        'revenue'      => 'float',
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
        $this->setTable(config('admin.extensions.analytics.dimensions_table', 'analytics_dimension_metrics'));
    }

    /**
     * Compute a fixed-length SHA-1 hash for a dimension key.
     *
     * @param string $key Raw dimension key.
     *
     * @return string
     */
    public static function dimensionHash(string $key): string
    {
        return sha1(mb_strtolower(trim($key)));
    }

    /**
     * Normalize a Yandex Metrika or GA4 traffic channel into the unified taxonomy.
     *
     * @param string $raw Raw channel name from provider API.
     *
     * @return string
     */
    public static function normalizeChannel(string $raw): string
    {
        $val = mb_strtolower(trim($raw));
        if ($val === '' || $val === '(none)' || $val === '(not set)') {
            return 'direct';
        }

        if (str_contains($val, 'paid') || str_contains($val, 'cpc') || str_contains($val, 'ppc') || str_contains($val, 'display') || str_contains($val, 'реклам') || preg_match('/\bads?\b/', $val) === 1) {
            return 'paid';
        }
        if (str_contains($val, 'organic search') || str_contains($val, 'organic') || str_contains($val, 'поисков') || str_contains($val, 'search')) {
            return 'organic';
        }
        if (str_contains($val, 'social') || str_contains($val, 'социальн')) {
            return 'social';
        }
        if (str_contains($val, 'messenger') || str_contains($val, 'мессенджер') || str_contains($val, 'telegram') || str_contains($val, 'whatsapp')) {
            return 'messenger';
        }
        if (str_contains($val, 'email') || str_contains($val, 'mail') || str_contains($val, 'почт') || str_contains($val, 'рассыл')) {
            return 'email';
        }
        if (str_contains($val, 'referral') || str_contains($val, 'переход') || str_contains($val, 'ссылк') || str_contains($val, 'link')) {
            return 'referral';
        }
        if (str_contains($val, 'direct') || str_contains($val, 'прям')) {
            return 'direct';
        }
        if (str_contains($val, 'internal') || str_contains($val, 'внутрен')) {
            return 'internal';
        }

        return 'other';
    }

    /**
     * Normalize a Yandex Metrika or GA4 device category into the unified taxonomy.
     *
     * @param string $raw Raw device name from provider API.
     *
     * @return string
     */
    public static function normalizeDevice(string $raw): string
    {
        $val = mb_strtolower(trim($raw));
        if (str_contains($val, 'mobile') || str_contains($val, 'smartphone') || str_contains($val, 'смартфон') || str_contains($val, 'phone')) {
            return 'mobile';
        }
        if (str_contains($val, 'tablet') || str_contains($val, 'планшет')) {
            return 'tablet';
        }
        if (str_contains($val, 'desktop') || str_contains($val, 'pc') || str_contains($val, 'пк') || str_contains($val, 'компьютер')) {
            return 'desktop';
        }
        if (str_contains($val, 'tv') || str_contains($val, 'тв')) {
            return 'tv';
        }

        return 'other';
    }

    /**
     * Translate a normalized dimension key or provider sentinel value into the active locale.
     *
     * @param string      $type     Dimension type constant.
     * @param string      $key      Normalized or raw dimension key.
     * @param string|null $fallback Fallback label when no translation applies.
     *
     * @return string
     */
    public static function translateLabel(string $type, string $key, ?string $fallback = null): string
    {
        $cleanKey = mb_strtolower(trim($key));
        $translate = static function (string $langKey, string $default): string {
            if (!function_exists('trans')) {
                return $default;
            }
            $full = 'lavero-admin-analytics::analytics.' . $langKey;
            $val = trans($full);

            return ($val !== $full && is_string($val)) ? $val : $default;
        };

        if ($type === self::TYPE_CHANNEL) {
            $defaults = [
                'organic'   => 'Organic Search',
                'direct'    => 'Direct',
                'referral'  => 'Referral',
                'social'    => 'Social',
                'paid'      => 'Paid Ads',
                'email'     => 'Email',
                'messenger' => 'Messengers',
                'internal'  => 'Internal',
                'other'     => 'Other',
            ];
            if (isset($defaults[$cleanKey])) {
                return $translate('channel_' . $cleanKey, $defaults[$cleanKey]);
            }
        }

        if ($type === self::TYPE_DEVICE) {
            $defaults = [
                'desktop' => 'Desktop',
                'mobile'  => 'Mobile',
                'tablet'  => 'Tablet',
                'tv'      => 'Smart TV',
                'other'   => 'Other',
            ];
            if (isset($defaults[$cleanKey])) {
                return $translate('device_' . $cleanKey, $defaults[$cleanKey]);
            }
        }

        $sentinels = [
            '(direct)'          => ['sentinel_direct', 'Direct'],
            '(direct) / (none)' => ['sentinel_direct', 'Direct'],
            '(none)'            => ['sentinel_none', 'None'],
            '(not set)'         => ['sentinel_not_set', 'Not set'],
            '(other)'           => ['sentinel_other', 'Other'],
            'unknown'           => ['sentinel_not_set', 'Not set'],
            'not set'           => ['sentinel_not_set', 'Not set'],
        ];

        if (isset($sentinels[$cleanKey])) {
            return $translate($sentinels[$cleanKey][0], $sentinels[$cleanKey][1]);
        }

        $result = $fallback !== null && trim($fallback) !== '' ? $fallback : $key;

        return $result !== '' ? $result : $translate('sentinel_not_set', 'Not set');
    }

    /**
     * Translate a Yandex Metrika or custom goal category into the active locale.
     *
     * @param string|null $category Raw goal category slug.
     *
     * @return string
     */
    public static function translateGoalCategory(?string $category): string
    {
        $clean = mb_strtolower(trim((string) $category));
        if ($clean === '') {
            return '—';
        }

        $defaults = [
            'url'            => 'URL Visit',
            'action'         => 'JS Event',
            'number'         => 'Page Views',
            'step'           => 'Multi-step',
            'email'          => 'Email Click',
            'phone'          => 'Phone Click',
            'messenger'      => 'Messenger',
            'file'           => 'File Download',
            'search'         => 'Site Search',
            'social'         => 'Social Click',
            'form'           => 'Form Submit',
            'cart'           => 'Add to Cart',
            'checkout'       => 'Checkout',
            'contact_data'   => 'Contact Data',
            'e_cart'         => 'Add to Cart',
            'e_purchase'     => 'Purchase',
            'payment_system' => 'Payment',
            'custom'         => 'Custom',
        ];

        if (!isset($defaults[$clean])) {
            return ucfirst(str_replace('_', ' ', $clean));
        }

        if (!function_exists('trans')) {
            return $defaults[$clean];
        }

        $full = 'lavero-admin-analytics::analytics.goal_cat_' . $clean;
        $val = trans($full);

        return ($val !== $full && is_string($val)) ? $val : $defaults[$clean];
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
     * Filter records by dimension type.
     *
     * @param Builder $query Query builder instance.
     * @param string  $type  Dimension type constant.
     *
     * @return Builder
     */
    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('dimension_type', $type);
    }
}
