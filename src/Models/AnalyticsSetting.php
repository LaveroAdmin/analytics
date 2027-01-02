<?php

namespace LaveroAdmin\Admin\Analytics\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use LaveroAdmin\Admin\Analytics\Services\GoogleAnalyticsClient;
use LaveroAdmin\Admin\Analytics\Services\YandexMetrikaClient;

/**
 * Key-value settings store for analytics providers, tracking, and sync options.
 */
class AnalyticsSetting extends Model
{
    /**
     * Cache key used for permanently cached settings.
     *
     * @var string
     */
    public const CACHE_KEY = 'lavero_analytics_settings_v1';

    /**
     * Setting keys that must be encrypted at rest and never exposed in plain text.
     *
     * @var array<int, string>
     */
    public const ENCRYPTED_KEYS = [
        'yandex_oauth_token',
        'google_service_account_json',
        'google_client_secret',
        'google_refresh_token',
    ];

    /**
     * Mass-assignable attributes.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'key',
        'value',
        'is_encrypted',
    ];

    /**
     * Attribute type casts.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_encrypted' => 'boolean',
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
        $this->setTable(config('admin.extensions.analytics.settings_table', 'analytics_settings'));
    }

    /**
     * Default settings map.
     *
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        return [
            // Yandex Metrika
            'yandex_enabled'               => '0',
            'yandex_counter_id'            => '',
            'yandex_oauth_token'           => '',
            'yandex_webvisor'              => '1',
            'yandex_clickmap'              => '1',
            'yandex_track_links'           => '1',
            'yandex_accurate_track_bounce' => '1',
            'yandex_ecommerce'             => '1',
            'yandex_ecommerce_object'      => 'dataLayer',
            'yandex_hash_tracking'         => '0',
            'yandex_custom_init_json'      => '',

            // Google Analytics 4 & GTM
            'google_enabled'               => '0',
            'google_measurement_id'        => '',
            'google_gtm_id'                => '',
            'google_property_id'           => '',
            'google_auth_mode'             => 'service_account',
            'google_service_account_json'  => '',
            'google_client_id'             => '',
            'google_client_secret'         => '',
            'google_refresh_token'         => '',
            'google_consent_mode'          => '0',
            'google_anonymize_ip'          => '1',
            'google_debug_mode'            => '0',

            // Tracking & Injection
            'auto_inject_scripts'          => '1',
            'exclude_admins'               => '1',
            'exclude_paths'                => "/admin/*\n/api/*\n/sanctum/*\n/_debugbar/*",
            'exclude_ips'                  => '',
            'respect_dnt'                  => '1',
            'respect_cookie_consent'       => '1',
            'currency'                     => 'RUB',

            // Combined metrics & Sync
            'default_period'               => '30',
            'discrepancy_threshold'        => '20',
            'high_bounce_threshold'        => '65',
            'combined_strategy'            => 'smart',
            'primary_provider'             => 'yandex',
            'sync_days_default'            => '30',
            'sync_auto_match_content'      => '1',
            'sync_page_limit'              => '500',
            'sync_dimension_limit'         => '200',
            'retention_days'               => '400',
        ];
    }

    /**
     * Load all settings merged with defaults from permanent cache.
     *
     * @return array<string, string>
     */
    public static function allCached(): array
    {
        $defaults = static::defaults();

        try {
            $stored = Cache::rememberForever(self::CACHE_KEY, function (): array {
                $instance = new static();
                $conn = $instance->getConnectionName();
                if (!Schema::connection($conn)->hasTable($instance->getTable())) {
                    return [];
                }

                return static::query()
                    ->get(['key', 'value', 'is_encrypted'])
                    ->mapWithKeys(static function (self $row): array {
                        $val = $row->value === null ? '' : (string) $row->value;

                        return [(string) $row->key => $val];
                    })
                    ->all();
            });

            return array_merge($defaults, $stored);
        } catch (\Throwable) {
            return $defaults;
        }
    }

    /**
     * Read a plain (non-encrypted) setting value.
     *
     * @param string      $key      Setting key.
     * @param string|null $fallback Optional fallback when empty.
     *
     * @return string
     */
    public static function getValue(string $key, ?string $fallback = null): string
    {
        $all = static::allCached();

        if (isset($all[$key]) && $all[$key] !== '') {
            return $all[$key];
        }

        return $fallback ?? ($all[$key] ?? '');
    }

    /**
     * Read a boolean setting value.
     *
     * @param string $key     Setting key.
     * @param bool   $default Fallback value.
     *
     * @return bool
     */
    public static function getBool(string $key, bool $default = false): bool
    {
        $all = static::allCached();
        if (!array_key_exists($key, $all)) {
            return $default;
        }

        return in_array(strtolower(trim((string) $all[$key])), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Read an integer setting value.
     *
     * @param string $key     Setting key.
     * @param int    $default Fallback value.
     *
     * @return int
     */
    public static function getInt(string $key, int $default = 0): int
    {
        $value = static::getValue($key, '');
        if ($value === '' || !is_numeric($value)) {
            return $default;
        }

        return (int) $value;
    }

    /**
     * Read and decrypt a secret setting value.
     *
     * @param string $key Secret setting key.
     *
     * @return string
     */
    public static function getSecret(string $key): string
    {
        $raw = static::getValue($key, '');
        if ($raw === '') {
            return '';
        }

        try {
            return Crypt::decryptString($raw);
        } catch (\Throwable) {
            return $raw;
        }
    }

    /**
     * Determine whether an encrypted secret is currently stored.
     *
     * @param string $key Secret setting key.
     *
     * @return bool
     */
    public static function hasSecret(string $key): bool
    {
        return static::getValue($key, '') !== '';
    }

    /**
     * Return a masked preview of a secret suitable for UI display.
     *
     * @param string $key Secret setting key.
     *
     * @return string
     */
    public static function maskedSecret(string $key): string
    {
        if (!static::hasSecret($key)) {
            return '';
        }

        if ($key === 'google_service_account_json') {
            $email = static::googleServiceAccountEmail();

            return $email !== '' ? $email : '••••••••.iam.gserviceaccount.com';
        }

        $plain = static::getSecret($key);
        $len = strlen($plain);
        if ($len <= 8) {
            return str_repeat('•', max(4, $len));
        }

        return substr($plain, 0, 4) . '••••••••' . substr($plain, -4);
    }

    /**
     * Extract client_email from stored Google Service Account JSON without exposing the private key.
     *
     * @return string
     */
    public static function googleServiceAccountEmail(): string
    {
        $json = static::getSecret('google_service_account_json');
        if ($json === '') {
            return '';
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return '';
        }

        return is_string($decoded['client_email'] ?? null) ? $decoded['client_email'] : '';
    }

    /**
     * Persist multiple settings atomically, preserving existing encrypted secrets when input is blank.
     *
     * @param array<string, mixed> $values       Setting key/value pairs to persist.
     * @param array<int, string>   $clearSecrets Secret keys explicitly requested to be cleared.
     *
     * @return void
     */
    public static function setMany(array $values, array $clearSecrets = []): void
    {
        $allowed = array_keys(static::defaults());

        foreach ($clearSecrets as $secretKey) {
            if (!in_array($secretKey, self::ENCRYPTED_KEYS, true)) {
                continue;
            }
            static::updateOrCreate(
                ['key' => $secretKey],
                ['value' => '', 'is_encrypted' => true]
            );
        }

        foreach ($values as $key => $val) {
            $key = (string) $key;
            if (!in_array($key, $allowed, true)) {
                continue;
            }

            if (in_array($key, self::ENCRYPTED_KEYS, true)) {
                $str = trim((string) ($val ?? ''));
                if ($str === '') {
                    continue;
                }

                static::updateOrCreate(
                    ['key' => $key],
                    [
                        'value'        => Crypt::encryptString($str),
                        'is_encrypted' => true,
                    ]
                );
                continue;
            }

            static::updateOrCreate(
                ['key' => $key],
                [
                    'value'        => is_bool($val) ? ($val ? '1' : '0') : (string) ($val ?? ''),
                    'is_encrypted' => false,
                ]
            );
        }

        static::flushCache();
    }

    /**
     * Invalidate cached analytics settings.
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
     * Determine whether the specified analytics provider is enabled with a valid identifier.
     *
     * @param string $provider Provider code (`yandex` or `google`).
     *
     * @return bool
     */
    public static function isProviderEnabled(string $provider): bool
    {
        if ($provider === 'yandex') {
            return static::getBool('yandex_enabled', false)
                && YandexMetrikaClient::extractCounterId(static::getValue('yandex_counter_id', '')) !== '';
        }

        if ($provider === 'google') {
            if (!static::getBool('google_enabled', false)) {
                return false;
            }

            $measurementId = trim(static::getValue('google_measurement_id', ''));
            $gtmId = trim(static::getValue('google_gtm_id', ''));
            $propertyId = GoogleAnalyticsClient::extractPropertyId(static::getValue('google_property_id', ''));

            return preg_match('/^G-[A-Z0-9]+$/i', $measurementId) === 1
                || preg_match('/^GTM-[A-Z0-9]+$/i', $gtmId) === 1
                || $propertyId !== '';
        }

        return false;
    }

    /**
     * Return the list of currently enabled provider codes.
     *
     * @return array<int, string>
     */
    public static function enabledProviders(): array
    {
        $enabled = [];

        if (static::isProviderEnabled('yandex')) {
            $enabled[] = 'yandex';
        }

        if (static::isProviderEnabled('google')) {
            $enabled[] = 'google';
        }

        return $enabled;
    }

    /**
     * Determine whether both Yandex Metrika and Google Analytics 4 are enabled.
     *
     * @return bool
     */
    public static function hasBothProviders(): bool
    {
        return static::isProviderEnabled('yandex') && static::isProviderEnabled('google');
    }

    /**
     * Return the sole enabled provider code, or null when zero or both providers are enabled.
     *
     * @return string|null
     */
    public static function singleEnabledProvider(): ?string
    {
        $enabled = static::enabledProviders();

        return count($enabled) === 1 ? $enabled[0] : null;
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
