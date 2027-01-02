@include('lavero-admin-analytics::partials.styles')
@include('lavero-admin-analytics::partials.nav', ['active' => 'settings'])

@php
    $ymStatus = $ymStatus ?? 'none';
    $gaStatus = $gaStatus ?? 'none';
    $ymActive = $ymActive ?? \LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting::isProviderEnabled('yandex');
    $gaActive = $gaActive ?? \LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting::isProviderEnabled('google');
    $bothEnabled = $bothEnabled ?? ($ymActive && $gaActive);
    $gaServiceEmail = $gaServiceEmail ?? '';
    $lastSync = $lastSync ?? null;
    $dbStats = $dbStats ?? ['daily' => 0, 'pages' => 0, 'linked_pages' => 0, 'dimensions' => 0, 'min_date' => null, 'max_date' => null];
    $scriptHeadPreview = $scriptHeadPreview ?? '';
    $scriptBodyPreview = $scriptBodyPreview ?? '';

    $statusBadge = static function (string $status): array {
        return match ($status) {
            'full'     => ['cls' => 'anl-badge-up', 'label' => trans('lavero-admin-analytics::analytics.status_full')],
            'script'   => ['cls' => 'anl-badge-warn', 'label' => trans('lavero-admin-analytics::analytics.status_script_only')],
            'disabled' => ['cls' => 'anl-badge-neutral', 'label' => trans('lavero-admin-analytics::analytics.status_off')],
            default    => ['cls' => 'anl-badge-neutral', 'label' => trans('lavero-admin-analytics::analytics.not_configured')],
        };
    };
    $ymBadge = $statusBadge($ymStatus);
    $gaBadge = $statusBadge($gaStatus);

    $syncLabel = static function (string $prefix, ?string $value): string {
        $v = trim((string) $value);
        if ($v === '') {
            return '—';
        }
        $key = 'lavero-admin-analytics::analytics.' . $prefix . '_' . $v;
        $translated = trans($key);

        return $translated !== $key ? $translated : $v;
    };
@endphp

{{-- Top Connection Overview --}}
<div class="row g-3 mb-3">
    <div class="col-12 col-md-6">
        <div class="anl-provider-status-card">
            <div class="d-flex align-items-center gap-3 min-w-0">
                <span class="anl-kpi-icon" style="background:rgba(252,63,29,0.12);color:#FC3F1D;">
                    <i class="icon-chart-bar"></i>
                </span>
                <div class="min-w-0">
                    <div class="fw-semibold">{{ trans('lavero-admin-analytics::analytics.yandex_settings') }}</div>
                    <div class="small text-muted text-truncate">
                        @if(!empty($settings['yandex_counter_id']))
                            ID: <code class="la-code">{{ $settings['yandex_counter_id'] }}</code>
                        @else
                            {{ trans('lavero-admin-analytics::analytics.counter_not_set') }}
                        @endif
                    </div>
                </div>
            </div>
            <span class="badge {{ $ymBadge['cls'] }} text-nowrap">{{ $ymBadge['label'] }}</span>
        </div>
    </div>

    <div class="col-12 col-md-6">
        <div class="anl-provider-status-card">
            <div class="d-flex align-items-center gap-3 min-w-0">
                <span class="anl-kpi-icon" style="background:rgba(66,133,244,0.12);color:#4285F4;">
                    <i class="icon-chart-line"></i>
                </span>
                <div class="min-w-0">
                    <div class="fw-semibold">{{ trans('lavero-admin-analytics::analytics.google_settings') }}</div>
                    <div class="small text-muted text-truncate">
                        @if(!empty($settings['google_measurement_id']) || !empty($settings['google_property_id']))
                            @if(!empty($settings['google_measurement_id']))<code class="la-code">{{ $settings['google_measurement_id'] }}</code>@endif
                            @if(!empty($settings['google_measurement_id']) && !empty($settings['google_property_id'])) · @endif
                            @if(!empty($settings['google_property_id']))<span>Prop:</span> <code class="la-code">{{ $settings['google_property_id'] }}</code>@endif
                        @else
                            {{ trans('lavero-admin-analytics::analytics.counter_not_set') }}
                        @endif
                    </div>
                </div>
            </div>
            <span class="badge {{ $gaBadge['cls'] }} text-nowrap">{{ $gaBadge['label'] }}</span>
        </div>
    </div>
</div>

{{-- Main Settings Card with Tabs --}}
<div class="card anl-card anl-settings-card">
    <div class="card-header">
        <ul class="nav nav-tabs card-header-tabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#anl-tab-connect" type="button" role="tab">
                    <i class="icon-plug"></i>{{ trans('lavero-admin-analytics::analytics.tab_connect') }}
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#anl-tab-privacy" type="button" role="tab">
                    <i class="icon-shield-alt"></i>{{ trans('lavero-admin-analytics::analytics.tab_privacy') }}
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#anl-tab-sync" type="button" role="tab">
                    <i class="icon-sliders-h"></i>{{ trans($bothEnabled ? 'lavero-admin-analytics::analytics.tab_sync' : 'lavero-admin-analytics::analytics.tab_sync_single') }}
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#anl-tab-logs" type="button" role="tab">
                    <i class="icon-history"></i>{{ trans('lavero-admin-analytics::analytics.tab_logs') }}
                    @if($logs->isNotEmpty())
                        <span class="la-badge la-badge--neutral la-tabular">{{ $logs->count() }}</span>
                    @endif
                </button>
            </li>
        </ul>
    </div>

    <div class="card-body">
        <form id="anl-settings-form" method="POST" action="{{ route('analytics.settings.save') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="after_save" id="anl-after-save" value="">

            <div class="tab-content">
                {{-- TAB 1: Connect Providers --}}
                <div class="tab-pane fade show active" id="anl-tab-connect" role="tabpanel">
                    {{-- Smart Quick-Paste Bar --}}
                    <div class="anl-quick-paste">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <div>
                                <div class="fw-semibold small">
                                    <i class="icon-magic text-primary me-1"></i>{{ trans('lavero-admin-analytics::analytics.quick_paste_title') }}
                                </div>
                                <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.quick_paste_desc') }}</div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" id="anl-quick-parse-btn">
                                {{ trans('lavero-admin-analytics::analytics.quick_paste_btn') }}
                            </button>
                        </div>
                        <textarea id="anl-quick-paste-input" rows="2" class="form-control form-control-sm font-monospace" placeholder="{{ trans('lavero-admin-analytics::analytics.quick_paste_placeholder') }}"></textarea>
                        <div id="anl-quick-parse-result" class="d-none mt-2 small"></div>
                    </div>

                    <div class="row g-4">
                        {{-- YANDEX METRIKA --}}
                        <div class="col-12 col-xl-6">
                            <div class="anl-provider-panel">
                                <div class="anl-provider-panel-head">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge anl-badge-ym">YM</span>
                                        <h6 class="mb-0 fw-semibold">{{ trans('lavero-admin-analytics::analytics.yandex_settings') }}</h6>
                                    </div>
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" name="yandex_enabled" id="yandex_enabled" value="1" @checked(($settings['yandex_enabled'] ?? '0') === '1')>
                                        <label class="form-check-label small fw-semibold" for="yandex_enabled">{{ trans('lavero-admin-analytics::analytics.enable_provider_short') }}</label>
                                    </div>
                                </div>

                                <div id="anl-ym-status" class="d-none alert py-2 px-3 small mb-0"></div>

                                {{-- Step 1: Counter ID --}}
                                <div class="anl-step-card">
                                    <div class="anl-step-title">
                                        <span class="anl-step-num anl-step-num--ym">1</span>
                                        <span>{{ trans('lavero-admin-analytics::analytics.step_ym_counter') }}</span>
                                    </div>
                                    <label class="form-label small fw-semibold" for="yandex_counter_id">{{ trans('lavero-admin-analytics::analytics.yandex_counter_id') }}</label>
                                    <input type="text" id="yandex_counter_id" name="yandex_counter_id" class="form-control font-monospace" placeholder="12345678" value="{{ $settings['yandex_counter_id'] ?? '' }}">
                                    <div class="form-text">{{ trans('lavero-admin-analytics::analytics.ym_counter_help') }}</div>
                                </div>

                                {{-- Step 2: API OAuth Token --}}
                                <div class="anl-step-card">
                                    <div class="anl-step-title">
                                        <span class="anl-step-num anl-step-num--ym">2</span>
                                        <span>{{ trans('lavero-admin-analytics::analytics.step_ym_api') }}</span>
                                    </div>
                                    <label class="form-label small fw-semibold" for="yandex_oauth_token">{{ trans('lavero-admin-analytics::analytics.yandex_oauth_token') }}</label>
                                    <div class="input-group">
                                        <input type="password" id="yandex_oauth_token" name="yandex_oauth_token" class="form-control font-monospace" autocomplete="new-password" placeholder="{{ $secrets['yandex_oauth_token']['present'] ? $secrets['yandex_oauth_token']['masked'] : 'y0_AgAAAAA...' }}">
                                        <button type="button" class="btn btn-outline-secondary" data-anl-toggle-pwd="#yandex_oauth_token" title="{{ trans('lavero-admin-analytics::analytics.show_hide_secret') }}">
                                            <i class="icon-eye"></i>
                                        </button>
                                    </div>
                                    @if($secrets['yandex_oauth_token']['present'])
                                        <div class="anl-secret-row">
                                            <span class="text-success"><i class="icon-lock me-1"></i>{{ trans('lavero-admin-analytics::analytics.secret_stored') }}: <code class="la-code">{{ $secrets['yandex_oauth_token']['masked'] }}</code></span>
                                            <label class="text-danger mb-0"><input type="checkbox" name="clear_secrets[]" value="yandex_oauth_token" class="me-1">{{ trans('lavero-admin-analytics::analytics.clear_secret') }}</label>
                                        </div>
                                    @endif

                                    <div class="d-flex flex-wrap gap-2 mt-3">
                                        <button type="button" class="btn btn-sm btn-outline-success text-nowrap" id="anl-test-ym">
                                            <i class="icon-check-circle me-1"></i>{{ trans('lavero-admin-analytics::analytics.test_connection') }}
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" id="anl-load-ym-counters">
                                            <i class="icon-list me-1"></i>{{ trans('lavero-admin-analytics::analytics.load_ym_counters_btn') }}
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" id="anl-import-ym-goals">
                                            <i class="icon-download me-1"></i>{{ trans('lavero-admin-analytics::analytics.import_ym_goals_btn') }}
                                        </button>
                                    </div>
                                    <div id="anl-ym-counters-box" class="d-none mt-2 d-flex flex-column gap-2"></div>

                                    {{-- Step-by-step YM OAuth helper --}}
                                    <details class="anl-details mt-3">
                                        <summary><i class="icon-question-circle me-2 text-muted"></i>{{ trans('lavero-admin-analytics::analytics.ym_guide_title') }}</summary>
                                        <div class="anl-details-body small">
                                            <ol class="anl-guide-list">
                                                <li>
                                                    {{ trans('lavero-admin-analytics::analytics.ym_guide_step1') }}
                                                    <a href="https://oauth.yandex.ru/client/new" target="_blank" rel="noopener noreferrer" class="fw-semibold">oauth.yandex.ru/client/new &nearr;</a>
                                                </li>
                                                <li>{{ trans('lavero-admin-analytics::analytics.ym_guide_step2') }}</li>
                                                <li>{{ trans('lavero-admin-analytics::analytics.ym_guide_step3') }}</li>
                                            </ol>
                                            <label class="form-label small fw-semibold mb-1" for="anl-ym-client-id">{{ trans('lavero-admin-analytics::analytics.ym_oauth_helper_label') }}</label>
                                            <div class="input-group input-group-sm">
                                                <input type="text" id="anl-ym-client-id" class="form-control font-monospace" placeholder="{{ trans('lavero-admin-analytics::analytics.ym_client_id_placeholder') }}">
                                                <a href="#" id="anl-ym-oauth-link" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary disabled" aria-disabled="true">
                                                    {{ trans('lavero-admin-analytics::analytics.ym_get_token_btn') }} &nearr;
                                                </a>
                                            </div>
                                        </div>
                                    </details>
                                </div>

                                {{-- Collapsible Advanced YM Options --}}
                                <details class="anl-details">
                                    <summary><i class="icon-cog me-2 text-muted"></i>{{ trans('lavero-admin-analytics::analytics.advanced_options') }}</summary>
                                    <div class="anl-details-body">
                                        <div class="row g-2 mb-3">
                                            <div class="col-6">
                                                <div class="form-check"><input class="form-check-input" type="checkbox" name="yandex_webvisor" id="ym_webvisor" value="1" @checked(($settings['yandex_webvisor'] ?? '1') === '1')><label class="form-check-label small" for="ym_webvisor">Webvisor 2.0</label></div>
                                            </div>
                                            <div class="col-6">
                                                <div class="form-check"><input class="form-check-input" type="checkbox" name="yandex_clickmap" id="ym_clickmap" value="1" @checked(($settings['yandex_clickmap'] ?? '1') === '1')><label class="form-check-label small" for="ym_clickmap">Clickmap</label></div>
                                            </div>
                                            <div class="col-6">
                                                <div class="form-check"><input class="form-check-input" type="checkbox" name="yandex_track_links" id="ym_links" value="1" @checked(($settings['yandex_track_links'] ?? '1') === '1')><label class="form-check-label small" for="ym_links">Track Links</label></div>
                                            </div>
                                            <div class="col-6">
                                                <div class="form-check"><input class="form-check-input" type="checkbox" name="yandex_accurate_track_bounce" id="ym_bounce" value="1" @checked(($settings['yandex_accurate_track_bounce'] ?? '1') === '1')><label class="form-check-label small" for="ym_bounce">Accurate Bounce</label></div>
                                            </div>
                                            <div class="col-6">
                                                <div class="form-check"><input class="form-check-input" type="checkbox" name="yandex_ecommerce" id="ym_ecom" value="1" @checked(($settings['yandex_ecommerce'] ?? '1') === '1')><label class="form-check-label small" for="ym_ecom">Ecommerce</label></div>
                                            </div>
                                            <div class="col-6">
                                                <div class="form-check"><input class="form-check-input" type="checkbox" name="yandex_hash_tracking" id="ym_hash" value="1" @checked(($settings['yandex_hash_tracking'] ?? '0') === '1')><label class="form-check-label small" for="ym_hash">SPA Hash Tracking</label></div>
                                            </div>
                                        </div>
                                        <div class="row g-2">
                                            <div class="col-12 col-sm-5">
                                                <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.ecommerce_object') }}</label>
                                                <input type="text" name="yandex_ecommerce_object" class="form-control form-control-sm" value="{{ $settings['yandex_ecommerce_object'] ?? 'dataLayer' }}">
                                            </div>
                                            <div class="col-12 col-sm-7">
                                                <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.custom_init_json') }}</label>
                                                <input type="text" name="yandex_custom_init_json" class="form-control form-control-sm font-monospace" placeholder='{"defer":true}' value="{{ $settings['yandex_custom_init_json'] ?? '' }}">
                                            </div>
                                        </div>
                                    </div>
                                </details>
                            </div>
                        </div>

                        {{-- GOOGLE ANALYTICS 4 & GTM --}}
                        <div class="col-12 col-xl-6">
                            <div class="anl-provider-panel">
                                <div class="anl-provider-panel-head">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge anl-badge-ga">GA4</span>
                                        <h6 class="mb-0 fw-semibold">{{ trans('lavero-admin-analytics::analytics.google_settings') }}</h6>
                                    </div>
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" name="google_enabled" id="google_enabled" value="1" @checked(($settings['google_enabled'] ?? '0') === '1')>
                                        <label class="form-check-label small fw-semibold" for="google_enabled">{{ trans('lavero-admin-analytics::analytics.enable_provider_short') }}</label>
                                    </div>
                                </div>

                                <div id="anl-ga-status" class="d-none alert py-2 px-3 small mb-0"></div>

                                {{-- Step 1: Measurement ID & optional GTM --}}
                                <div class="anl-step-card">
                                    <div class="anl-step-title">
                                        <span class="anl-step-num anl-step-num--ga">1</span>
                                        <span>{{ trans('lavero-admin-analytics::analytics.step_ga_counter') }}</span>
                                    </div>
                                    <div class="row g-2">
                                        <div class="col-12 col-sm-6">
                                            <label class="form-label small fw-semibold" for="google_measurement_id">Measurement ID</label>
                                            <input type="text" id="google_measurement_id" name="google_measurement_id" class="form-control font-monospace" placeholder="G-XXXXXXXXXX" value="{{ $settings['google_measurement_id'] ?? '' }}">
                                        </div>
                                        <div class="col-12 col-sm-6">
                                            <label class="form-label small fw-semibold" for="google_gtm_id">GTM ID <span class="text-muted fw-normal">({{ trans('lavero-admin-analytics::analytics.optional') }})</span></label>
                                            <input type="text" id="google_gtm_id" name="google_gtm_id" class="form-control font-monospace" placeholder="GTM-XXXXXXX" value="{{ $settings['google_gtm_id'] ?? '' }}">
                                        </div>
                                    </div>
                                </div>

                                {{-- Step 2: Property ID + Service Account JSON Dropzone --}}
                                <div class="anl-step-card">
                                    <div class="anl-step-title">
                                        <span class="anl-step-num anl-step-num--ga">2</span>
                                        <span>{{ trans('lavero-admin-analytics::analytics.step_ga_api') }}</span>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label small fw-semibold" for="google_property_id">GA4 Property ID</label>
                                        <input type="text" id="google_property_id" name="google_property_id" class="form-control font-monospace" placeholder="123456789" value="{{ $settings['google_property_id'] ?? '' }}">
                                        <div class="form-text">{{ trans('lavero-admin-analytics::analytics.ga_property_help') }}</div>
                                    </div>

                                    <div id="anl-ga-sa-box">
                                        <label class="form-label small fw-semibold">{{ trans('lavero-admin-analytics::analytics.service_account_json') }}</label>
                                        <div class="anl-dropzone" id="anl-ga-dropzone">
                                            <input type="file" id="google_service_account_file" name="google_service_account_file" accept=".json,application/json">
                                            <i class="icon-cloud-upload-alt fs-4 text-primary d-block mb-1"></i>
                                            <div class="small fw-medium" id="anl-ga-dropzone-text">{{ trans('lavero-admin-analytics::analytics.dropzone_prompt') }}</div>
                                            <div class="text-muted" style="font-size:0.75rem;">{{ trans('lavero-admin-analytics::analytics.dropzone_hint') }}</div>
                                        </div>

                                        <div id="anl-ga-email-box" class="{{ $gaServiceEmail !== '' ? '' : 'd-none' }} mt-2 p-2 rounded border small" style="background:var(--card-bg,#fff);">
                                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                                <div class="min-w-0">
                                                    <div class="text-muted" style="font-size:0.75rem;">{{ trans('lavero-admin-analytics::analytics.ga_grant_viewer_hint') }}</div>
                                                    <code id="anl-ga-email-value" class="la-code text-break">{{ $gaServiceEmail }}</code>
                                                </div>
                                                <button type="button" class="btn btn-xs btn-outline-secondary text-nowrap" data-anl-copy="#anl-ga-email-value">
                                                    <i class="icon-copy me-1"></i>{{ trans('lavero-admin-analytics::analytics.copy') }}
                                                </button>
                                            </div>
                                        </div>

                                        @if($secrets['google_service_account_json']['present'])
                                            <div class="anl-secret-row">
                                                <span class="text-success"><i class="icon-lock me-1"></i>{{ trans('lavero-admin-analytics::analytics.secret_stored') }}</span>
                                                <label class="text-danger mb-0"><input type="checkbox" name="clear_secrets[]" value="google_service_account_json" class="me-1">{{ trans('lavero-admin-analytics::analytics.clear_secret') }}</label>
                                            </div>
                                        @endif

                                        <details class="anl-details mt-2">
                                            <summary>{{ trans('lavero-admin-analytics::analytics.paste_json_fallback') }}</summary>
                                            <div class="anl-details-body">
                                                <textarea id="google_service_account_json" name="google_service_account_json" rows="3" class="form-control form-control-sm font-monospace" placeholder='{"type":"service_account","client_email":"...","private_key":"..."}'></textarea>
                                            </div>
                                        </details>
                                    </div>

                                    <div id="anl-ga-oauth-box" class="d-none">
                                        <div class="row g-2">
                                            <div class="col-12">
                                                <label class="form-label small mb-1">OAuth Client ID</label>
                                                <input type="text" id="google_client_id" name="google_client_id" class="form-control form-control-sm font-monospace" value="{{ $settings['google_client_id'] ?? '' }}">
                                            </div>
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label small mb-1">Client Secret</label>
                                                <input type="password" id="google_client_secret" name="google_client_secret" class="form-control form-control-sm font-monospace" autocomplete="new-password" placeholder="{{ $secrets['google_client_secret']['present'] ? $secrets['google_client_secret']['masked'] : 'Client Secret' }}">
                                            </div>
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label small mb-1">Refresh Token</label>
                                                <input type="password" id="google_refresh_token" name="google_refresh_token" class="form-control form-control-sm font-monospace" autocomplete="new-password" placeholder="{{ $secrets['google_refresh_token']['present'] ? $secrets['google_refresh_token']['masked'] : 'Refresh Token' }}">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="d-flex flex-wrap gap-2 mt-3">
                                        <button type="button" class="btn btn-sm btn-outline-success text-nowrap" id="anl-test-ga">
                                            <i class="icon-check-circle me-1"></i>{{ trans('lavero-admin-analytics::analytics.test_connection') }}
                                        </button>
                                    </div>

                                    <details class="anl-details mt-3">
                                        <summary><i class="icon-question-circle me-2 text-muted"></i>{{ trans('lavero-admin-analytics::analytics.ga_guide_title') }}</summary>
                                        <div class="anl-details-body small">
                                            <ol class="anl-guide-list mb-0">
                                                <li>
                                                    {{ trans('lavero-admin-analytics::analytics.ga_guide_step1') }}
                                                    <a href="https://console.cloud.google.com/apis/library/analyticsdata.googleapis.com" target="_blank" rel="noopener noreferrer" class="fw-semibold">Google Analytics Data API &nearr;</a>
                                                </li>
                                                <li>{{ trans('lavero-admin-analytics::analytics.ga_guide_step2') }}</li>
                                                <li>{{ trans('lavero-admin-analytics::analytics.ga_guide_step3') }}</li>
                                                <li>{{ trans('lavero-admin-analytics::analytics.ga_guide_step4') }}</li>
                                            </ol>
                                        </div>
                                    </details>
                                </div>

                                {{-- Collapsible Advanced GA4 Options --}}
                                <details class="anl-details">
                                    <summary><i class="icon-cog me-2 text-muted"></i>{{ trans('lavero-admin-analytics::analytics.advanced_options') }}</summary>
                                    <div class="anl-details-body">
                                        <div class="mb-3">
                                            <label class="form-label small fw-semibold">{{ trans('lavero-admin-analytics::analytics.google_auth_mode') }}</label>
                                            <select name="google_auth_mode" id="anl-ga-auth-mode" class="form-select form-select-sm">
                                                <option value="service_account" @selected(($settings['google_auth_mode'] ?? 'service_account') === 'service_account')>Service Account JSON (RS256 JWT)</option>
                                                <option value="oauth_refresh" @selected(($settings['google_auth_mode'] ?? '') === 'oauth_refresh')>OAuth2 Refresh Token</option>
                                            </select>
                                        </div>
                                        <div class="d-flex flex-wrap gap-3">
                                            <div class="form-check"><input class="form-check-input" type="checkbox" name="google_consent_mode" id="ga_consent" value="1" @checked(($settings['google_consent_mode'] ?? '0') === '1')><label class="form-check-label small" for="ga_consent">Consent Mode v2</label></div>
                                            <div class="form-check"><input class="form-check-input" type="checkbox" name="google_anonymize_ip" id="ga_anon" value="1" @checked(($settings['google_anonymize_ip'] ?? '1') === '1')><label class="form-check-label small" for="ga_anon">Anonymize IP</label></div>
                                            <div class="form-check"><input class="form-check-input" type="checkbox" name="google_debug_mode" id="ga_debug" value="1" @checked(($settings['google_debug_mode'] ?? '0') === '1')><label class="form-check-label small" for="ga_debug">Debug Mode</label></div>
                                        </div>
                                    </div>
                                </details>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- TAB 2: Scripts & Privacy --}}
                <div class="tab-pane fade" id="anl-tab-privacy" role="tabpanel">
                    <div class="row g-3">
                        <div class="col-12">
                            <div class="anl-hint-box d-flex flex-column gap-2">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" name="auto_inject_scripts" id="auto_inject_scripts" value="1" @checked(($settings['auto_inject_scripts'] ?? '1') === '1')>
                                    <label class="form-check-label fw-semibold" for="auto_inject_scripts">{{ trans('lavero-admin-analytics::analytics.auto_inject_scripts') }}</label>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" name="exclude_admins" id="exclude_admins" value="1" @checked(($settings['exclude_admins'] ?? '1') === '1')>
                                    <label class="form-check-label" for="exclude_admins">{{ trans('lavero-admin-analytics::analytics.exclude_admins') }}</label>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" name="respect_dnt" id="respect_dnt" value="1" @checked(($settings['respect_dnt'] ?? '1') === '1')>
                                    <label class="form-check-label" for="respect_dnt">{{ trans('lavero-admin-analytics::analytics.respect_dnt') }}</label>
                                </div>
                                <hr class="my-1 opacity-25">
                                <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                                    <div>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input" type="checkbox" name="respect_cookie_consent" id="respect_cookie_consent" value="1" @checked(($settings['respect_cookie_consent'] ?? '1') === '1')>
                                            <label class="form-check-label fw-semibold" for="respect_cookie_consent">{{ trans('lavero-admin-analytics::analytics.respect_cookie_consent') }}</label>
                                        </div>
                                        <div class="form-text ms-4">{{ trans('lavero-admin-analytics::analytics.respect_cookie_consent_help') }}</div>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        @if(!$cookieConsentAvailable)
                                            <span class="badge anl-badge-neutral">{{ trans('lavero-admin-analytics::analytics.cookie_consent_requires_core') }}</span>
                                        @elseif($cookieConsentActive)
                                            <span class="badge anl-badge-up"><i class="icon-check me-1"></i>{{ trans('lavero-admin-analytics::analytics.cookie_consent_active') }}</span>
                                        @else
                                            <span class="badge anl-badge-warn">{{ trans('lavero-admin-analytics::analytics.cookie_consent_disabled') }}</span>
                                        @endif
                                        @if($cookieConsentAvailable)
                                            <a href="{{ $cookieConsentUrl }}" class="btn btn-sm btn-outline-secondary text-nowrap">
                                                <i class="icon-cookie me-1"></i>{{ trans('lavero-admin-analytics::analytics.open_cookie_consent_settings') }}
                                            </a>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold small">{{ trans('lavero-admin-analytics::analytics.exclude_paths') }}</label>
                            <textarea name="exclude_paths" rows="4" class="form-control font-monospace small">{{ $settings['exclude_paths'] ?? '' }}</textarea>
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold small">{{ trans('lavero-admin-analytics::analytics.exclude_ips') }}</label>
                            <textarea name="exclude_ips" rows="4" class="form-control font-monospace small">{{ $settings['exclude_ips'] ?? '' }}</textarea>
                        </div>

                        <div class="col-12">
                            <div class="anl-copy-snippet small">
                                <div>
                                    <span class="text-muted me-2">{{ trans('lavero-admin-analytics::analytics.blade_directives_hint') }}:</span>
                                    <code class="la-code" id="anl-blade-code">@@analyticsScripts</code>
                                    <span class="text-muted mx-1">/</span>
                                    <code class="la-code">@@analyticsBody</code>
                                </div>
                                <button type="button" class="btn btn-xs btn-outline-secondary text-nowrap" data-anl-copy="#anl-blade-code">
                                    <i class="icon-copy me-1"></i>{{ trans('lavero-admin-analytics::analytics.copy') }}
                                </button>
                            </div>
                        </div>

                        <div class="col-12">
                            <details class="anl-details">
                                <summary><i class="icon-code me-2 text-muted"></i>{{ trans('lavero-admin-analytics::analytics.script_preview_title') }}</summary>
                                <div class="anl-details-body d-flex flex-column gap-3">
                                    @if($scriptHeadPreview === '' && $scriptBodyPreview === '')
                                        <div class="small text-muted">{{ trans('lavero-admin-analytics::analytics.script_preview_empty') }}</div>
                                    @else
                                        <div>
                                            <div class="d-flex align-items-center justify-content-between gap-2 mb-1 small">
                                                <strong>&lt;head&gt; (<code class="la-code">@@analyticsScripts</code>)</strong>
                                                <button type="button" class="btn btn-xs btn-outline-secondary" data-anl-copy="#anl-preview-head">{{ trans('lavero-admin-analytics::analytics.copy') }}</button>
                                            </div>
                                            <pre id="anl-preview-head" class="anl-code-preview">{{ $scriptHeadPreview ?: '—' }}</pre>
                                        </div>
                                        <div>
                                            <div class="d-flex align-items-center justify-content-between gap-2 mb-1 small">
                                                <strong>&lt;body&gt; (<code class="la-code">@@analyticsBody</code>)</strong>
                                                <button type="button" class="btn btn-xs btn-outline-secondary" data-anl-copy="#anl-preview-body">{{ trans('lavero-admin-analytics::analytics.copy') }}</button>
                                            </div>
                                            <pre id="anl-preview-body" class="anl-code-preview">{{ $scriptBodyPreview ?: '—' }}</pre>
                                        </div>
                                    @endif
                                </div>
                            </details>
                        </div>
                    </div>
                </div>

                {{-- TAB 3: Combined Metrics & Sync --}}
                <div class="tab-pane fade" id="anl-tab-sync" role="tabpanel">
                    <div class="row g-3">
                        @if($bothEnabled)
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">{{ trans('lavero-admin-analytics::analytics.strategy_label') }}</label>
                                <select name="combined_strategy" class="form-select">
                                    <option value="smart" @selected(($settings['combined_strategy'] ?? 'smart') === 'smart')>{{ trans('lavero-admin-analytics::analytics.strategy_smart') }}</option>
                                    <option value="average" @selected(($settings['combined_strategy'] ?? '') === 'average')>{{ trans('lavero-admin-analytics::analytics.strategy_average') }}</option>
                                    <option value="sum" @selected(($settings['combined_strategy'] ?? '') === 'sum')>{{ trans('lavero-admin-analytics::analytics.strategy_sum') }}</option>
                                    <option value="primary_fallback" @selected(($settings['combined_strategy'] ?? '') === 'primary_fallback')>{{ trans('lavero-admin-analytics::analytics.strategy_primary_fallback') }}</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label fw-semibold small">{{ trans('lavero-admin-analytics::analytics.primary_provider') }}</label>
                                <select name="primary_provider" class="form-select">
                                    <option value="yandex" @selected(($settings['primary_provider'] ?? 'yandex') === 'yandex')>Yandex</option>
                                    <option value="google" @selected(($settings['primary_provider'] ?? '') === 'google')>Google</option>
                                </select>
                            </div>
                        @endif
                        <div class="{{ $bothEnabled ? 'col-6 col-md-3' : 'col-12 col-md-4' }}">
                            <label class="form-label fw-semibold small">{{ trans('lavero-admin-analytics::analytics.currency') }}</label>
                            <input type="text" name="currency" class="form-control" value="{{ $settings['currency'] ?? 'RUB' }}">
                        </div>

                        @if($bothEnabled)
                            <div class="col-12">
                                <div class="anl-hint-box small text-muted">
                                    <div><strong>{{ trans('lavero-admin-analytics::analytics.strategy_smart') }}:</strong> {{ trans('lavero-admin-analytics::analytics.strategy_smart_desc') }}</div>
                                    <div><strong>{{ trans('lavero-admin-analytics::analytics.strategy_average') }}:</strong> {{ trans('lavero-admin-analytics::analytics.strategy_average_desc') }}</div>
                                    <div><strong>{{ trans('lavero-admin-analytics::analytics.strategy_sum') }}:</strong> {{ trans('lavero-admin-analytics::analytics.strategy_sum_desc') }}</div>
                                    <div><strong>{{ trans('lavero-admin-analytics::analytics.strategy_primary_fallback') }}:</strong> {{ trans('lavero-admin-analytics::analytics.strategy_primary_fallback_desc') }}</div>
                                </div>
                            </div>
                        @endif

                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold small">{{ trans('lavero-admin-analytics::analytics.sync_days') }}</label>
                            <input type="number" name="sync_days_default" min="1" max="365" class="form-control" value="{{ $settings['sync_days_default'] ?? '30' }}">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold small">{{ trans('lavero-admin-analytics::analytics.sync_page_limit') }}</label>
                            <input type="number" name="sync_page_limit" min="50" max="2000" class="form-control" value="{{ $settings['sync_page_limit'] ?? '500' }}">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold small">{{ trans('lavero-admin-analytics::analytics.sync_dim_limit') }}</label>
                            <input type="number" name="sync_dimension_limit" min="20" max="1000" class="form-control" value="{{ $settings['sync_dimension_limit'] ?? '200' }}">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold small">{{ trans('lavero-admin-analytics::analytics.retention_days') }}</label>
                            <input type="number" name="retention_days" min="30" max="1825" class="form-control" value="{{ $settings['retention_days'] ?? '400' }}">
                        </div>

                        <div class="{{ $bothEnabled ? 'col-12 col-md-4' : 'col-6 col-md-6' }}">
                            <label class="form-label fw-semibold small">{{ trans('lavero-admin-analytics::analytics.default_period_label') }}</label>
                            <select name="default_period" class="form-select">
                                @foreach([7, 14, 30, 90, 365] as $dp)
                                    <option value="{{ $dp }}" @selected((int) ($settings['default_period'] ?? 30) === $dp)>{{ trans('lavero-admin-analytics::analytics.last_n_days', ['days' => $dp]) }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if($bothEnabled)
                            <div class="col-6 col-md-4">
                                <label class="form-label fw-semibold small">{{ trans('lavero-admin-analytics::analytics.discrepancy_threshold_label') }}</label>
                                <div class="input-group">
                                    <input type="number" name="discrepancy_threshold" min="5" max="100" class="form-control" value="{{ $settings['discrepancy_threshold'] ?? '20' }}">
                                    <span class="input-group-text">%</span>
                                </div>
                            </div>
                        @endif
                        <div class="{{ $bothEnabled ? 'col-6 col-md-4' : 'col-6 col-md-6' }}">
                            <label class="form-label fw-semibold small">{{ trans('lavero-admin-analytics::analytics.high_bounce_threshold_label') }}</label>
                            <div class="input-group">
                                <input type="number" name="high_bounce_threshold" min="20" max="100" class="form-control" value="{{ $settings['high_bounce_threshold'] ?? '65' }}">
                                <span class="input-group-text">%</span>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="sync_auto_match_content" id="sync_auto_match" value="1" @checked(($settings['sync_auto_match_content'] ?? '1') === '1')>
                                <label class="form-check-label" for="sync_auto_match">{{ trans('lavero-admin-analytics::analytics.sync_auto_match_content') }}</label>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="anl-copy-snippet small">
                                <div class="text-break">
                                    <span class="text-muted me-2">Cron (<code class="la-code">routes/console.php</code>):</span>
                                    <code class="la-code" id="anl-cron-code">Schedule::command('analytics:sync')->hourly();</code>
                                </div>
                                <button type="button" class="btn btn-xs btn-outline-secondary text-nowrap" data-anl-copy="#anl-cron-code">
                                    <i class="icon-copy me-1"></i>{{ trans('lavero-admin-analytics::analytics.copy') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- TAB 4: Sync Logs (actions outside form via separate buttons/form below) --}}
                <div class="tab-pane fade" id="anl-tab-logs" role="tabpanel">
                    {{-- DB storage summary --}}
                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-3">
                            <div class="anl-db-stat">
                                <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.db_stat_daily') }}</div>
                                <div class="fw-bold fs-5">{{ number_format((int) $dbStats['daily']) }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="anl-db-stat">
                                <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.db_stat_pages') }}</div>
                                <div class="fw-bold fs-5">{{ number_format((int) $dbStats['pages']) }}</div>
                                <div class="text-muted" style="font-size:0.75rem;">{{ trans('lavero-admin-analytics::analytics.db_stat_linked', ['count' => number_format((int) $dbStats['linked_pages'])]) }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="anl-db-stat">
                                <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.db_stat_dimensions') }}</div>
                                <div class="fw-bold fs-5">{{ number_format((int) $dbStats['dimensions']) }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="anl-db-stat">
                                <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.db_stat_range') }}</div>
                                <div class="fw-semibold small mt-1">
                                    @if($dbStats['min_date'] && $dbStats['max_date'])
                                        {{ substr((string) $dbStats['min_date'], 0, 10) }} – {{ substr((string) $dbStats['max_date'], 0, 10) }}
                                    @else
                                        —
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 p-3 rounded border" style="background:var(--code-bg,#f8fafc);">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            @if($bothEnabled)
                                <select id="anl-manual-sync-provider" class="form-select form-select-sm" style="width:auto;">
                                    <option value="all">{{ trans('lavero-admin-analytics::analytics.all_providers') }}</option>
                                    <option value="yandex">{{ trans('lavero-admin-analytics::analytics.provider_yandex') }}</option>
                                    <option value="google">{{ trans('lavero-admin-analytics::analytics.provider_google') }}</option>
                                </select>
                            @endif
                            <select id="anl-manual-sync-days" class="form-select form-select-sm" style="width:auto;">
                                <option value="7">7{{ trans('lavero-admin-analytics::analytics.days_short') }}</option>
                                <option value="30" selected>30{{ trans('lavero-admin-analytics::analytics.days_short') }}</option>
                                <option value="90">90{{ trans('lavero-admin-analytics::analytics.days_short') }}</option>
                            </select>
                            <button type="button"
                                    class="btn btn-sm btn-primary text-nowrap"
                                    data-anl-sync
                                    data-sync-url="{{ route('analytics.sync') }}"
                                    @if($bothEnabled)
                                        data-provider-target="#anl-manual-sync-provider"
                                    @elseif($ymActive || $gaActive)
                                        data-provider="{{ $ymActive ? 'yandex' : 'google' }}"
                                    @endif
                                    data-days-target="#anl-manual-sync-days">
                                <i class="icon-sync me-1"></i><span>{{ trans('lavero-admin-analytics::analytics.sync_now') }}</span>
                            </button>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <button type="submit" form="anl-prune-form" class="btn btn-sm btn-outline-warning text-nowrap">
                                <i class="icon-broom me-1"></i>{{ trans('lavero-admin-analytics::analytics.prune_old_btn') }}
                            </button>
                            @if($logs->isNotEmpty())
                                <button type="submit" form="anl-clear-logs-form" class="btn btn-sm btn-outline-danger text-nowrap">
                                    <i class="icon-trash-alt me-1"></i>{{ trans('lavero-admin-analytics::analytics.clear_logs') }}
                                </button>
                            @endif
                        </div>
                    </div>

                    <div class="table-responsive border rounded">
                        <table class="table table-hover mb-0 anl-table small">
                            <thead>
                            <tr>
                                <th>ID</th>
                                <th>{{ trans('lavero-admin-analytics::analytics.provider') }}</th>
                                <th>{{ trans('lavero-admin-analytics::analytics.period') }}</th>
                                <th>{{ trans('lavero-admin-analytics::analytics.status') }}</th>
                                <th class="text-end">{{ trans('lavero-admin-analytics::analytics.rows') }}</th>
                                <th class="text-end">{{ trans('lavero-admin-analytics::analytics.duration_ms') }}</th>
                                <th>{{ trans('lavero-admin-analytics::analytics.message') }}</th>
                            </tr>
                            </thead>
                            <tbody>
                            @forelse($logs as $log)
                                @php
                                    $logBadgeCls = match ($log->status) {
                                        'success' => 'anl-badge-up',
                                        'partial' => 'anl-badge-warn',
                                        'failed'  => 'anl-badge-down',
                                        default   => 'anl-badge-neutral',
                                    };
                                @endphp
                                <tr>
                                    <td>{{ $log->id }}</td>
                                    <td class="text-nowrap">
                                        <span class="badge anl-badge-neutral me-1">{{ $syncLabel('provider', $log->provider) }}</span>
                                        <span class="text-muted">{{ $syncLabel('trigger', $log->trigger) }}</span>
                                    </td>
                                    <td class="text-nowrap">{{ $log->date_from?->format('Y-m-d') }} – {{ $log->date_to?->format('Y-m-d') }}</td>
                                    <td>
                                        <span class="badge {{ $logBadgeCls }}">
                                            {{ $syncLabel('sync_status', $log->status) }}
                                        </span>
                                    </td>
                                    <td class="text-end text-nowrap">{{ number_format((int) $log->rows_synced) }}</td>
                                    <td class="text-end text-nowrap">{{ number_format((int) $log->duration_ms) }} {{ trans('lavero-admin-analytics::analytics.ms_short') }}</td>
                                    <td class="text-muted text-break" style="min-width:180px;max-width:340px;">{{ $log->message }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">{{ trans('lavero-admin-analytics::analytics.no_sync_logs') }}</td>
                                </tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2 anl-card-footer-actions">
        <div class="d-flex flex-wrap gap-2">
            <button type="submit" form="anl-settings-form" class="btn btn-primary px-4" onclick="var a=document.getElementById('anl-after-save');if(a)a.value='';">
                <i class="icon-check me-1"></i>{{ trans('lavero-admin-analytics::analytics.save_settings') }}
            </button>
            <button type="submit" form="anl-settings-form" class="btn btn-outline-success px-3" onclick="var a=document.getElementById('anl-after-save');if(a)a.value='sync';">
                <i class="icon-sync me-1"></i>{{ trans('lavero-admin-analytics::analytics.save_and_sync') }}
            </button>
        </div>
        @if($lastSync)
            <div class="small text-muted">
                {{ trans('lavero-admin-analytics::analytics.last_sync') }}:
                <strong>{{ $lastSync->finished_at?->format('Y-m-d H:i') ?: '—' }}</strong>
            </div>
        @endif
    </div>
</div>

{{-- Separate forms for maintenance actions (HTML forbids nested forms) --}}
<form id="anl-prune-form" method="POST" action="{{ route('analytics.settings.prune') }}" class="d-none">
    @csrf
</form>
<form id="anl-clear-logs-form" method="POST" action="{{ route('analytics.settings.clear-logs') }}" class="d-none">
    @csrf
</form>

@include('lavero-admin-analytics::partials.charts-script')

<script data-exec-on-popstate>
(function () {
    'use strict';

    var labels = {
        copied: @json(trans('lavero-admin-analytics::analytics.copied')),
        detected: @json(trans('lavero-admin-analytics::analytics.quick_paste_detected')),
        notDetected: @json(trans('lavero-admin-analytics::analytics.quick_paste_none')),
        jsonValid: @json(trans('lavero-admin-analytics::analytics.json_valid_loaded')),
        jsonInvalid: @json(trans('lavero-admin-analytics::analytics.invalid_service_account_json')),
        testing: @json(trans('lavero-admin-analytics::analytics.testing_connection')),
        importedGoals: @json(trans('lavero-admin-analytics::analytics.js_imported_goals')),
        noCounters: @json(trans('lavero-admin-analytics::analytics.js_no_counters')),
        counterSelected: @json(trans('lavero-admin-analytics::analytics.js_counter_selected')),
        requestFailed: @json(trans('lavero-admin-analytics::analytics.request_failed'))
    };

    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    // Auth mode switcher
    var modeSelect = document.getElementById('anl-ga-auth-mode');
    var saBox = document.getElementById('anl-ga-sa-box');
    var oauthBox = document.getElementById('anl-ga-oauth-box');
    function syncAuthBoxes() {
        if (!modeSelect || !saBox || !oauthBox) return;
        var isOauth = modeSelect.value === 'oauth_refresh';
        saBox.classList.toggle('d-none', isOauth);
        oauthBox.classList.toggle('d-none', !isOauth);
    }
    if (modeSelect && !modeSelect.getAttribute('data-bound')) {
        modeSelect.setAttribute('data-bound', '1');
        modeSelect.addEventListener('change', syncAuthBoxes);
    }
    syncAuthBoxes();

    // Quick-Paste auto-detector for Yandex Metrika & GA4/GTM snippets/URLs
    var pasteInput = document.getElementById('anl-quick-paste-input');
    var pasteBtn = document.getElementById('anl-quick-parse-btn');
    var pasteRes = document.getElementById('anl-quick-parse-result');

    function runQuickParse() {
        if (!pasteInput || !pasteRes) return;
        var txt = pasteInput.value || '';
        if (!txt.trim()) {
            pasteRes.classList.add('d-none');
            return;
        }

        var found = [];
        var ymMatch = txt.match(/ym\(\s*(\d{5,12})\s*,/i)
            || txt.match(/mc\.yandex\.ru\/watch\/(\d{5,12})/i)
            || txt.match(/[?&]id=(\d{5,12})\b/i);
        if (ymMatch) {
            var ymEl = document.getElementById('yandex_counter_id');
            var ymEn = document.getElementById('yandex_enabled');
            if (ymEl) ymEl.value = ymMatch[1];
            if (ymEn) ymEn.checked = true;
            found.push('YM: ' + ymMatch[1]);
        }

        var gaMatch = txt.match(/\b(G-[A-Z0-9]{6,15})\b/i);
        if (gaMatch) {
            var gaEl = document.getElementById('google_measurement_id');
            var gaEn = document.getElementById('google_enabled');
            if (gaEl) gaEl.value = gaMatch[1].toUpperCase();
            if (gaEn) gaEn.checked = true;
            found.push('GA4: ' + gaMatch[1].toUpperCase());
        }

        var gtmMatch = txt.match(/\b(GTM-[A-Z0-9]{5,12})\b/i);
        if (gtmMatch) {
            var gtmEl = document.getElementById('google_gtm_id');
            var gtmEn = document.getElementById('google_enabled');
            if (gtmEl) gtmEl.value = gtmMatch[1].toUpperCase();
            if (gtmEn) gtmEn.checked = true;
            found.push('GTM: ' + gtmMatch[1].toUpperCase());
        }

        var propMatch = txt.match(/properties\/(\d{6,14})/i);
        if (propMatch) {
            var propEl = document.getElementById('google_property_id');
            if (propEl) propEl.value = propMatch[1];
            found.push('Property: ' + propMatch[1]);
        }

        pasteRes.classList.remove('d-none');
        if (found.length) {
            pasteRes.className = 'mt-2 small text-success fw-medium';
            pasteRes.textContent = labels.detected + ': ' + found.join(' · ');
        } else {
            pasteRes.className = 'mt-2 small text-warning';
            pasteRes.textContent = labels.notDetected;
        }
    }

    if (pasteBtn && !pasteBtn.getAttribute('data-bound')) {
        pasteBtn.setAttribute('data-bound', '1');
        pasteBtn.addEventListener('click', runQuickParse);
    }
    if (pasteInput && !pasteInput.getAttribute('data-bound')) {
        pasteInput.setAttribute('data-bound', '1');
        pasteInput.addEventListener('paste', function () {
            setTimeout(runQuickParse, 60);
        });
    }

    // Yandex OAuth authorize link generator
    var ymClientInput = document.getElementById('anl-ym-client-id');
    var ymOauthLink = document.getElementById('anl-ym-oauth-link');
    if (ymClientInput && ymOauthLink && !ymClientInput.getAttribute('data-bound')) {
        ymClientInput.setAttribute('data-bound', '1');
        ymClientInput.addEventListener('input', function () {
            var cid = ymClientInput.value.trim();
            if (cid) {
                ymOauthLink.href = 'https://oauth.yandex.ru/authorize?response_type=token&client_id=' + encodeURIComponent(cid);
                ymOauthLink.classList.remove('disabled');
                ymOauthLink.setAttribute('aria-disabled', 'false');
            } else {
                ymOauthLink.href = '#';
                ymOauthLink.classList.add('disabled');
                ymOauthLink.setAttribute('aria-disabled', 'true');
            }
        });
    }

    // Auto-clean pasted Counter ID / Property ID right inside their inputs
    var ymIdInput = document.getElementById('yandex_counter_id');
    if (ymIdInput && !ymIdInput.getAttribute('data-bound')) {
        ymIdInput.setAttribute('data-bound', '1');
        ymIdInput.addEventListener('blur', function () {
            var v = ymIdInput.value.trim();
            var m = v.match(/ym\(\s*(\d{5,12})\s*,/i) || v.match(/mc\.yandex\.ru\/watch\/(\d{5,12})/i) || v.match(/[?&]id=(\d{5,12})\b/i);
            if (m) ymIdInput.value = m[1];
        });
    }
    var gaPropInput = document.getElementById('google_property_id');
    if (gaPropInput && !gaPropInput.getAttribute('data-bound')) {
        gaPropInput.setAttribute('data-bound', '1');
        gaPropInput.addEventListener('blur', function () {
            var v = gaPropInput.value.trim();
            var m = v.match(/properties\/(\d+)/i);
            if (m) gaPropInput.value = m[1];
        });
    }

    // Drag-and-drop JSON key preview & validation
    var dropzone = document.getElementById('anl-ga-dropzone');
    var fileInput = document.getElementById('google_service_account_file');
    var dropText = document.getElementById('anl-ga-dropzone-text');
    var emailBox = document.getElementById('anl-ga-email-box');
    var emailVal = document.getElementById('anl-ga-email-value');

    function inspectJsonText(text, filename) {
        if (!dropzone || !dropText) return;
        try {
            var parsed = JSON.parse(text);
            if (parsed && parsed.client_email && parsed.private_key && String(parsed.private_key).indexOf('PRIVATE KEY') !== -1) {
                dropzone.classList.remove('is-invalid');
                dropzone.classList.add('is-valid');
                dropText.textContent = (filename ? filename + ' — ' : '') + labels.jsonValid;
                if (emailBox && emailVal) {
                    emailVal.textContent = String(parsed.client_email);
                    emailBox.classList.remove('d-none');
                }
                return;
            }
        } catch (e) {}
        dropzone.classList.remove('is-valid');
        dropzone.classList.add('is-invalid');
        dropText.textContent = labels.jsonInvalid;
    }

    if (dropzone && fileInput && !fileInput.getAttribute('data-bound')) {
        fileInput.setAttribute('data-bound', '1');
        fileInput.addEventListener('change', function () {
            var file = fileInput.files && fileInput.files[0];
            if (!file) return;
            var reader = new FileReader();
            reader.onload = function (ev) {
                inspectJsonText(String(ev.target.result || ''), file.name);
            };
            reader.readAsText(file);
        });
        ['dragenter', 'dragover'].forEach(function (evName) {
            dropzone.addEventListener(evName, function () { dropzone.classList.add('is-dragover'); });
        });
        dropzone.addEventListener('dragleave', function () { dropzone.classList.remove('is-dragover'); });
        dropzone.addEventListener('drop', function () { dropzone.classList.remove('is-dragover'); });
    }

    var jsonTextarea = document.getElementById('google_service_account_json');
    if (jsonTextarea && !jsonTextarea.getAttribute('data-bound')) {
        jsonTextarea.setAttribute('data-bound', '1');
        jsonTextarea.addEventListener('blur', function () {
            if (jsonTextarea.value.trim()) inspectJsonText(jsonTextarea.value.trim(), '');
        });
    }

    // Live connection tests (send current unsaved form inputs!)
    function setStatus(box, cls, text) {
        if (!box) return;
        box.className = 'alert ' + cls + ' py-2 px-3 small mb-0';
        box.textContent = text;
    }

    var testYmBtn = document.getElementById('anl-test-ym');
    var ymStatusBox = document.getElementById('anl-ym-status');
    if (testYmBtn && !testYmBtn.getAttribute('data-bound')) {
        testYmBtn.setAttribute('data-bound', '1');
        testYmBtn.addEventListener('click', function () {
            testYmBtn.disabled = true;
            setStatus(ymStatusBox, 'alert-secondary', labels.testing);
            fetch(@json(route('analytics.settings.test-yandex')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    yandex_counter_id: (document.getElementById('yandex_counter_id')?.value || '').trim(),
                    yandex_oauth_token: (document.getElementById('yandex_oauth_token')?.value || '').trim()
                })
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                testYmBtn.disabled = false;
                if (res.ok) {
                    setStatus(ymStatusBox, 'alert-success', 'OK: ' + (res.name || res.site || '') + ' (' + res.latency_ms + ' ms)');
                } else {
                    setStatus(ymStatusBox, 'alert-danger', res.error || 'Error');
                }
            })
            .catch(function (err) {
                testYmBtn.disabled = false;
                setStatus(ymStatusBox, 'alert-danger', err.message || 'Request failed');
            });
        });
    }

    var loadYmBtn = document.getElementById('anl-load-ym-counters');
    var countersBox = document.getElementById('anl-ym-counters-box');
    if (loadYmBtn && countersBox && !loadYmBtn.getAttribute('data-bound')) {
        loadYmBtn.setAttribute('data-bound', '1');
        loadYmBtn.addEventListener('click', function () {
            loadYmBtn.disabled = true;
            setStatus(ymStatusBox, 'alert-secondary', labels.testing);
            fetch(@json(route('analytics.settings.yandex-counters')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    yandex_oauth_token: (document.getElementById('yandex_oauth_token')?.value || '').trim()
                })
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                loadYmBtn.disabled = false;
                countersBox.innerHTML = '';
                if (!res || !res.ok) {
                    setStatus(ymStatusBox, 'alert-danger', (res && res.error) ? res.error : labels.requestFailed);
                    countersBox.classList.add('d-none');
                    return;
                }
                var list = res.counters || [];
                if (!list.length) {
                    setStatus(ymStatusBox, 'alert-warning', labels.noCounters);
                    countersBox.classList.add('d-none');
                    return;
                }
                ymStatusBox.classList.add('d-none');
                list.forEach(function (c) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'anl-counter-item small';
                    var left = document.createElement('div');
                    var nameEl = document.createElement('div');
                    nameEl.className = 'fw-semibold';
                    nameEl.textContent = c.name || c.site || c.id;
                    var siteEl = document.createElement('div');
                    siteEl.className = 'text-muted';
                    siteEl.textContent = c.site || '';
                    left.appendChild(nameEl);
                    if (c.site) left.appendChild(siteEl);
                    var badge = document.createElement('span');
                    badge.className = 'badge anl-badge-neutral font-monospace';
                    badge.textContent = c.id;
                    btn.appendChild(left);
                    btn.appendChild(badge);
                    btn.addEventListener('click', function () {
                        var idEl = document.getElementById('yandex_counter_id');
                        var enEl = document.getElementById('yandex_enabled');
                        if (idEl) idEl.value = c.id;
                        if (enEl) enEl.checked = true;
                        setStatus(ymStatusBox, 'alert-success', labels.counterSelected.replace(':id', c.id).replace(':name', c.name || c.site || c.id));
                    });
                    countersBox.appendChild(btn);
                });
                countersBox.classList.remove('d-none');
            })
            .catch(function (err) {
                loadYmBtn.disabled = false;
                setStatus(ymStatusBox, 'alert-danger', err.message || labels.requestFailed);
            });
        });
    }

    var importYmBtn = document.getElementById('anl-import-ym-goals');
    if (importYmBtn && !importYmBtn.getAttribute('data-bound')) {
        importYmBtn.setAttribute('data-bound', '1');
        importYmBtn.addEventListener('click', function () {
            importYmBtn.disabled = true;
            setStatus(ymStatusBox, 'alert-secondary', labels.testing);
            fetch(@json(route('analytics.settings.import-yandex-goals')), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                importYmBtn.disabled = false;
                if (res.ok) {
                    setStatus(ymStatusBox, 'alert-success', labels.importedGoals.replace(':imported', String(res.imported)).replace(':total', String(res.total)));
                } else {
                    setStatus(ymStatusBox, 'alert-danger', res.error || labels.requestFailed);
                }
            })
            .catch(function (err) {
                importYmBtn.disabled = false;
                setStatus(ymStatusBox, 'alert-danger', err.message || labels.requestFailed);
            });
        });
    }

    var testGaBtn = document.getElementById('anl-test-ga');
    var gaStatusBox = document.getElementById('anl-ga-status');
    if (testGaBtn && !testGaBtn.getAttribute('data-bound')) {
        testGaBtn.setAttribute('data-bound', '1');
        testGaBtn.addEventListener('click', function () {
            testGaBtn.disabled = true;
            setStatus(gaStatusBox, 'alert-secondary', labels.testing);
            var fd = new FormData();
            fd.append('google_property_id', (document.getElementById('google_property_id')?.value || '').trim());
            fd.append('google_auth_mode', (document.getElementById('anl-ga-auth-mode')?.value || 'service_account'));
            fd.append('google_service_account_json', (document.getElementById('google_service_account_json')?.value || '').trim());
            fd.append('google_client_id', (document.getElementById('google_client_id')?.value || '').trim());
            fd.append('google_client_secret', (document.getElementById('google_client_secret')?.value || '').trim());
            fd.append('google_refresh_token', (document.getElementById('google_refresh_token')?.value || '').trim());
            if (fileInput && fileInput.files && fileInput.files[0]) {
                fd.append('google_service_account_file', fileInput.files[0]);
            }
            fetch(@json(route('analytics.settings.test-google')), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                body: fd
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                testGaBtn.disabled = false;
                if (res.ok) {
                    setStatus(gaStatusBox, 'alert-success', 'OK (' + res.latency_ms + ' ms)');
                } else {
                    setStatus(gaStatusBox, 'alert-danger', res.error || 'Error');
                }
            })
            .catch(function (err) {
                testGaBtn.disabled = false;
                setStatus(gaStatusBox, 'alert-danger', err.message || 'Request failed');
            });
        });
    }

    // Delegated password toggle & copy-to-clipboard (bind once)
    if (!window.__laveroAnalyticsSettingsBound) {
        window.__laveroAnalyticsSettingsBound = true;
        document.addEventListener('click', function (e) {
            var toggleBtn = e.target.closest('[data-anl-toggle-pwd]');
            if (toggleBtn) {
                var target = document.querySelector(toggleBtn.getAttribute('data-anl-toggle-pwd'));
                if (target) {
                    target.type = target.type === 'password' ? 'text' : 'password';
                }
                return;
            }
            var copyBtn = e.target.closest('[data-anl-copy]');
            if (copyBtn) {
                var src = document.querySelector(copyBtn.getAttribute('data-anl-copy'));
                if (!src) return;
                var text = src.textContent || src.value || '';
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text.trim()).then(function () {
                        var old = copyBtn.innerHTML;
                        copyBtn.textContent = labels.copied;
                        setTimeout(function () { copyBtn.innerHTML = old; }, 1500);
                    }).catch(function () {});
                }
            }
        });
    }
})();
</script>
