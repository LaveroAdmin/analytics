<?php

namespace LaveroAdmin\Admin\Analytics\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Schema;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsDailyMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsDimensionMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsPageMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSyncLog;
use LaveroAdmin\Admin\Analytics\Services\AnalyticsManager;
use LaveroAdmin\Admin\Analytics\Services\AnalyticsSyncService;
use LaveroAdmin\Admin\Analytics\Services\GoogleAnalyticsClient;
use LaveroAdmin\Admin\Analytics\Services\YandexMetrikaClient;
use LaveroAdmin\Admin\Facades\Admin;
use LaveroAdmin\Admin\Layout\Content;

/**
 * Settings, encrypted credentials, connection diagnostics, and sync log controller.
 */
class SettingsController extends Controller
{
    /**
     * Render the Analytics settings and synchronization screen.
     *
     * @param YandexMetrikaClient   $yandex Yandex Metrika client.
     * @param GoogleAnalyticsClient $google Google Analytics 4 client.
     *
     * @return Content
     */
    public function index(YandexMetrikaClient $yandex, GoogleAnalyticsClient $google): Content
    {
        $settings = AnalyticsSetting::allCached();
        $secrets = [];
        foreach (AnalyticsSetting::ENCRYPTED_KEYS as $key) {
            $secrets[$key] = [
                'present' => AnalyticsSetting::hasSecret($key),
                'masked'  => AnalyticsSetting::maskedSecret($key),
            ];
        }

        $ymHasScript = ($settings['yandex_enabled'] ?? '0') === '1'
            && YandexMetrikaClient::extractCounterId((string) ($settings['yandex_counter_id'] ?? '')) !== '';
        $ymStatus = ($settings['yandex_enabled'] ?? '0') !== '1'
            ? ($yandex->isConfigured() ? 'disabled' : 'none')
            : ($yandex->isConfigured() ? 'full' : ($ymHasScript ? 'script' : 'none'));

        $gaHasScript = ($settings['google_enabled'] ?? '0') === '1'
            && (
                preg_match('/^G-[A-Z0-9]+$/i', trim((string) ($settings['google_measurement_id'] ?? ''))) === 1
                || preg_match('/^GTM-[A-Z0-9]+$/i', trim((string) ($settings['google_gtm_id'] ?? ''))) === 1
            );
        $gaStatus = ($settings['google_enabled'] ?? '0') !== '1'
            ? ($google->isConfigured() ? 'disabled' : 'none')
            : ($google->isConfigured() ? 'full' : ($gaHasScript ? 'script' : 'none'));
        $ymActive = AnalyticsSetting::isProviderEnabled('yandex');
        $gaActive = AnalyticsSetting::isProviderEnabled('google');
        $bothEnabled = AnalyticsSetting::hasBothProviders();
        $gaServiceEmail = AnalyticsSetting::googleServiceAccountEmail();

        $logs = collect();
        $lastSync = null;
        $conn = config('admin.database.connection') ?: config('database.default');
        $dbStats = [
            'daily'        => 0,
            'pages'        => 0,
            'linked_pages' => 0,
            'dimensions'   => 0,
            'min_date'     => null,
            'max_date'     => null,
        ];

        try {
            if (Schema::connection($conn)->hasTable((new AnalyticsSyncLog())->getTable())) {
                $logs = AnalyticsSyncLog::query()->orderByDesc('id')->limit(20)->get();
                $lastSync = $logs->first();
            }
            if (Schema::connection($conn)->hasTable((new AnalyticsDailyMetric())->getTable())) {
                $dbStats['daily'] = AnalyticsDailyMetric::count();
                $dbStats['min_date'] = AnalyticsDailyMetric::min('date');
                $dbStats['max_date'] = AnalyticsDailyMetric::max('date');
            }
            if (Schema::connection($conn)->hasTable((new AnalyticsPageMetric())->getTable())) {
                $dbStats['pages'] = AnalyticsPageMetric::count();
                $dbStats['linked_pages'] = AnalyticsPageMetric::whereNotNull('model_type')->where('model_type', '!=', '')->count();
            }
            if (Schema::connection($conn)->hasTable((new AnalyticsDimensionMetric())->getTable())) {
                $dbStats['dimensions'] = AnalyticsDimensionMetric::count();
            }
        } catch (\Throwable) {
        }

        /** @var AnalyticsManager $manager */
        $manager = app('lavero.analytics');
        $scriptHeadPreview = $manager->renderPreview('head');
        $scriptBodyPreview = $manager->renderPreview('body');
        $cookieConsentAvailable = $manager->isCookieConsentAvailable();
        $cookieConsentActive = $manager->isCookieConsentActive();
        $cookieConsentUrl = admin_url('auth/cookie-consent');

        return Admin::content(static function (Content $content) use (
            $settings,
            $secrets,
            $logs,
            $ymStatus,
            $gaStatus,
            $ymActive,
            $gaActive,
            $bothEnabled,
            $gaServiceEmail,
            $lastSync,
            $dbStats,
            $scriptHeadPreview,
            $scriptBodyPreview,
            $cookieConsentAvailable,
            $cookieConsentActive,
            $cookieConsentUrl
        ): void {
            $content->header(trans('lavero-admin-analytics::analytics.settings_title'));
            $content->description(trans('lavero-admin-analytics::analytics.settings_desc'));
            $content->body(view('lavero-admin-analytics::settings', [
                'settings'               => $settings,
                'secrets'                => $secrets,
                'logs'                   => $logs,
                'ymStatus'               => $ymStatus,
                'gaStatus'               => $gaStatus,
                'ymActive'               => $ymActive,
                'gaActive'               => $gaActive,
                'bothEnabled'            => $bothEnabled,
                'gaServiceEmail'         => $gaServiceEmail,
                'lastSync'               => $lastSync,
                'dbStats'                => $dbStats,
                'scriptHeadPreview'      => $scriptHeadPreview,
                'scriptBodyPreview'      => $scriptBodyPreview,
                'cookieConsentAvailable' => $cookieConsentAvailable,
                'cookieConsentActive'    => $cookieConsentActive,
                'cookieConsentUrl'       => $cookieConsentUrl,
            ])->render());
        });
    }

    /**
     * Persist analytics settings and encrypted secrets, optionally running immediate sync.
     *
     * @param Request              $request     Current HTTP request.
     * @param AnalyticsSyncService $syncService Synchronization service.
     *
     * @return RedirectResponse
     */
    public function save(Request $request, AnalyticsSyncService $syncService): RedirectResponse
    {
        $booleans = [
            'yandex_enabled',
            'yandex_webvisor',
            'yandex_clickmap',
            'yandex_track_links',
            'yandex_accurate_track_bounce',
            'yandex_ecommerce',
            'yandex_hash_tracking',
            'google_enabled',
            'google_consent_mode',
            'google_anonymize_ip',
            'google_debug_mode',
            'auto_inject_scripts',
            'exclude_admins',
            'respect_dnt',
            'respect_cookie_consent',
            'sync_auto_match_content',
        ];

        $texts = [
            'yandex_counter_id',
            'yandex_ecommerce_object',
            'yandex_custom_init_json',
            'google_measurement_id',
            'google_gtm_id',
            'google_property_id',
            'google_auth_mode',
            'google_client_id',
            'exclude_paths',
            'exclude_ips',
            'currency',
            'default_period',
            'discrepancy_threshold',
            'high_bounce_threshold',
            'combined_strategy',
            'primary_provider',
            'sync_days_default',
            'sync_page_limit',
            'sync_dimension_limit',
            'retention_days',
        ];

        $values = [];
        foreach ($booleans as $key) {
            $values[$key] = $request->has($key) ? '1' : '0';
        }
        foreach ($texts as $key) {
            if ($request->has($key)) {
                $values[$key] = trim((string) $request->input($key, ''));
            }
        }

        // Smart-normalize pasted IDs, snippets, or prefixed resource names before validation.
        if (!empty($values['yandex_counter_id'])) {
            $extractedYm = YandexMetrikaClient::extractCounterId($values['yandex_counter_id']);
            if ($extractedYm === '') {
                admin_toastr(trans('lavero-admin-analytics::analytics.invalid_yandex_id'), 'error');

                return redirect()->route('analytics.settings');
            }
            $values['yandex_counter_id'] = $extractedYm;
        }
        if (!empty($values['google_measurement_id'])) {
            if (preg_match('/G-[A-Z0-9]+/i', $values['google_measurement_id'], $m) === 1) {
                $values['google_measurement_id'] = strtoupper($m[0]);
            } else {
                admin_toastr(trans('lavero-admin-analytics::analytics.invalid_ga_id'), 'error');

                return redirect()->route('analytics.settings');
            }
        }
        if (!empty($values['google_gtm_id'])) {
            if (preg_match('/GTM-[A-Z0-9]+/i', $values['google_gtm_id'], $m) === 1) {
                $values['google_gtm_id'] = strtoupper($m[0]);
            } else {
                admin_toastr(trans('lavero-admin-analytics::analytics.invalid_gtm_id'), 'error');

                return redirect()->route('analytics.settings');
            }
        }
        if (!empty($values['google_property_id'])) {
            $extractedProp = GoogleAnalyticsClient::extractPropertyId($values['google_property_id']);
            if ($extractedProp !== '') {
                $values['google_property_id'] = $extractedProp;
            }
        }

        // Handle uploaded or pasted Google Service Account JSON.
        if ($request->hasFile('google_service_account_file') && $request->file('google_service_account_file')->isValid()) {
            $content = (string) file_get_contents($request->file('google_service_account_file')->getRealPath());
            if ($this->isValidServiceAccountJson($content)) {
                $values['google_service_account_json'] = $content;
            } else {
                admin_toastr(trans('lavero-admin-analytics::analytics.invalid_service_account_json'), 'error');

                return redirect()->route('analytics.settings');
            }
        } elseif (trim((string) $request->input('google_service_account_json', '')) !== '') {
            $rawJson = trim((string) $request->input('google_service_account_json'));
            if ($this->isValidServiceAccountJson($rawJson)) {
                $values['google_service_account_json'] = $rawJson;
            } else {
                admin_toastr(trans('lavero-admin-analytics::analytics.invalid_service_account_json'), 'error');

                return redirect()->route('analytics.settings');
            }
        }

        foreach (['yandex_oauth_token', 'google_client_secret', 'google_refresh_token'] as $secretKey) {
            $inputVal = trim((string) $request->input($secretKey, ''));
            if ($inputVal !== '') {
                $values[$secretKey] = $inputVal;
            }
        }

        if (isset($values['default_period']) && !in_array((int) $values['default_period'], [7, 14, 30, 90, 365], true)) {
            $values['default_period'] = '30';
        }
        if (isset($values['discrepancy_threshold'])) {
            $values['discrepancy_threshold'] = (string) max(5, min(100, (int) $values['discrepancy_threshold']));
        }
        if (isset($values['high_bounce_threshold'])) {
            $values['high_bounce_threshold'] = (string) max(20, min(100, (int) $values['high_bounce_threshold']));
        }

        $clearSecrets = array_filter((array) $request->input('clear_secrets', []), 'is_string');
        $googleClient = app(GoogleAnalyticsClient::class);
        $googleClient->clearCache();
        AnalyticsSetting::setMany($values, $clearSecrets);
        \LaveroAdmin\Admin\Analytics\Analytics::syncCompareMenuItem();
        $googleClient->clearCache();

        if ($request->input('after_save') === 'sync') {
            $log = $syncService->sync('all', null, null, 'manual');
            $ok = in_array($log->status, ['success', 'partial'], true);
            $syncMsg = trans('lavero-admin-analytics::analytics.saved_and_synced', [
                'status' => $log->status,
                'rows'   => $log->rows_synced,
            ]);
            admin_toastr($syncMsg, $ok ? 'success' : 'warning');
        } else {
            admin_toastr(trans('lavero-admin-analytics::analytics.settings_saved'), 'success');
        }

        return redirect()->route('analytics.settings');
    }

    /**
     * Test Yandex Metrika API connectivity via AJAX using current form values or stored settings.
     *
     * @param Request             $request Current HTTP request.
     * @param YandexMetrikaClient $yandex  Yandex Metrika client.
     *
     * @return JsonResponse
     */
    public function testYandex(Request $request, YandexMetrikaClient $yandex): JsonResponse
    {
        $counterId = $request->input('yandex_counter_id');
        $token = $request->input('yandex_oauth_token');

        return response()->json($yandex->testConnection(
            is_scalar($counterId) ? (string) $counterId : null,
            is_scalar($token) ? (string) $token : null
        ));
    }

    /**
     * Test Google Analytics 4 API connectivity via AJAX using current form values (including uploaded JSON) or stored settings.
     *
     * @param Request               $request Current HTTP request.
     * @param GoogleAnalyticsClient $google  Google Analytics 4 client.
     *
     * @return JsonResponse
     */
    public function testGoogle(Request $request, GoogleAnalyticsClient $google): JsonResponse
    {
        $propertyId = $request->input('google_property_id');
        $authMode = $request->input('google_auth_mode');
        $overrides = [
            'client_id'     => (string) $request->input('google_client_id', ''),
            'client_secret' => (string) $request->input('google_client_secret', ''),
            'refresh_token' => (string) $request->input('google_refresh_token', ''),
        ];

        if ($request->hasFile('google_service_account_file') && $request->file('google_service_account_file')->isValid()) {
            $overrides['service_account_json'] = (string) file_get_contents($request->file('google_service_account_file')->getRealPath());
        } else {
            $overrides['service_account_json'] = (string) $request->input('google_service_account_json', '');
        }

        return response()->json($google->testConnection(
            is_scalar($propertyId) ? (string) $propertyId : null,
            is_scalar($authMode) ? (string) $authMode : null,
            $overrides
        ));
    }

    /**
     * Import Yandex Metrika counter goals via AJAX.
     *
     * @param AnalyticsSyncService $syncService Sync service.
     *
     * @return JsonResponse
     */
    public function importYandexGoals(AnalyticsSyncService $syncService): JsonResponse
    {
        return response()->json($syncService->importYandexGoals());
    }

    /**
     * Fetch the list of Yandex Metrika counters accessible by the provided or stored OAuth token.
     *
     * @param Request             $request Current HTTP request.
     * @param YandexMetrikaClient $yandex  Yandex Metrika client.
     *
     * @return JsonResponse
     */
    public function fetchYandexCounters(Request $request, YandexMetrikaClient $yandex): JsonResponse
    {
        $token = $request->input('yandex_oauth_token');

        return response()->json($yandex->fetchCounters(is_scalar($token) ? (string) $token : null));
    }

    /**
     * Prune metrics and sync logs older than the configured retention window.
     *
     * @return RedirectResponse
     */
    public function prune(): RedirectResponse
    {
        $days = max(30, AnalyticsSetting::getInt('retention_days', 400));
        $cutoff = Carbon::today()->subDays($days)->format('Y-m-d');

        $deleted = 0;
        $deleted += AnalyticsDailyMetric::where('date', '<', $cutoff)->delete();
        $deleted += AnalyticsPageMetric::where('date', '<', $cutoff)->delete();
        $deleted += AnalyticsDimensionMetric::where('date', '<', $cutoff)->delete();
        $deleted += AnalyticsSyncLog::where('created_at', '<', Carbon::today()->subDays(min(90, $days)))->delete();

        admin_toastr(
            trans('lavero-admin-analytics::analytics.pruned_ok', ['count' => $deleted, 'date' => $cutoff]),
            'success'
        );

        return redirect()->route('analytics.settings');
    }

    /**
     * Truncate stored synchronization audit logs.
     *
     * @return RedirectResponse
     */
    public function clearSyncLogs(): RedirectResponse
    {
        AnalyticsSyncLog::query()->delete();
        admin_toastr(trans('lavero-admin-analytics::analytics.logs_cleared'), 'success');

        return redirect()->route('analytics.settings');
    }

    /**
     * Validate basic structure of a Google Service Account JSON key.
     *
     * @param string $json Raw JSON string.
     *
     * @return bool
     */
    protected function isValidServiceAccountJson(string $json): bool
    {
        $decoded = json_decode($json, true);

        return is_array($decoded)
            && !empty($decoded['client_email'])
            && !empty($decoded['private_key'])
            && str_contains((string) $decoded['private_key'], 'PRIVATE KEY');
    }
}
