@include('lavero-admin-analytics::partials.styles')

<form method="POST" action="{{ route('analytics.settings.save') }}" enctype="multipart/form-data">
    @csrf

    <div class="row g-3 mb-3">
        {{-- Yandex Metrika --}}
        <div class="col-12 col-xl-6">
            <div class="card anl-card h-100">
                <div class="card-header">
                    <h5 class="card-title"><span class="badge anl-badge-ym me-2">YM</span>{{ trans('lavero-admin-analytics::analytics.yandex_settings') }}</h5>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-xs btn-outline-secondary" id="anl-test-ym">{{ trans('lavero-admin-analytics::analytics.test_connection') }}</button>
                        <button type="button" class="btn btn-xs btn-outline-primary" id="anl-import-ym-goals">{{ trans('lavero-admin-analytics::analytics.import_ym_goals_btn') }}</button>
                    </div>
                </div>
                <div class="card-body">
                    <div id="anl-ym-status" class="d-none alert py-2 px-3 small mb-3"></div>

                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="yandex_enabled" id="yandex_enabled" value="1" @checked(($settings['yandex_enabled'] ?? '0') === '1')>
                        <label class="form-check-label fw-semibold" for="yandex_enabled">{{ trans('lavero-admin-analytics::analytics.enable_yandex_script') }}</label>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">{{ trans('lavero-admin-analytics::analytics.yandex_counter_id') }}</label>
                        <input type="text" name="yandex_counter_id" class="form-control" placeholder="12345678" value="{{ $settings['yandex_counter_id'] ?? '' }}">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">{{ trans('lavero-admin-analytics::analytics.yandex_oauth_token') }}</label>
                        <input type="password" name="yandex_oauth_token" class="form-control" autocomplete="new-password" placeholder="{{ $secrets['yandex_oauth_token']['present'] ? $secrets['yandex_oauth_token']['masked'] : 'y0_AgAAAAA...' }}">
                        @if($secrets['yandex_oauth_token']['present'])
                            <div class="d-flex align-items-center justify-content-between mt-1 small">
                                <span class="text-success"><i class="icon-lock me-1"></i>{{ trans('lavero-admin-analytics::analytics.secret_stored') }}: <code>{{ $secrets['yandex_oauth_token']['masked'] }}</code></span>
                                <label class="text-danger mb-0"><input type="checkbox" name="clear_secrets[]" value="yandex_oauth_token" class="me-1">{{ trans('lavero-admin-analytics::analytics.clear_secret') }}</label>
                            </div>
                        @endif
                    </div>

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
                        <div class="col-md-5">
                            <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.ecommerce_object') }}</label>
                            <input type="text" name="yandex_ecommerce_object" class="form-control form-control-sm" value="{{ $settings['yandex_ecommerce_object'] ?? 'dataLayer' }}">
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.custom_init_json') }}</label>
                            <input type="text" name="yandex_custom_init_json" class="form-control form-control-sm" placeholder='{"defer":true}' value="{{ $settings['yandex_custom_init_json'] ?? '' }}">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Google Analytics 4 & GTM --}}
        <div class="col-12 col-xl-6">
            <div class="card anl-card h-100">
                <div class="card-header">
                    <h5 class="card-title"><span class="badge anl-badge-ga me-2">GA4</span>{{ trans('lavero-admin-analytics::analytics.google_settings') }}</h5>
                    <button type="button" class="btn btn-xs btn-outline-secondary" id="anl-test-ga">{{ trans('lavero-admin-analytics::analytics.test_connection') }}</button>
                </div>
                <div class="card-body">
                    <div id="anl-ga-status" class="d-none alert py-2 px-3 small mb-3"></div>

                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="google_enabled" id="google_enabled" value="1" @checked(($settings['google_enabled'] ?? '0') === '1')>
                        <label class="form-check-label fw-semibold" for="google_enabled">{{ trans('lavero-admin-analytics::analytics.enable_google_script') }}</label>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-4">
                            <label class="form-label small">Measurement ID</label>
                            <input type="text" name="google_measurement_id" class="form-control" placeholder="G-XXXXXXXXXX" value="{{ $settings['google_measurement_id'] ?? '' }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">GTM ID</label>
                            <input type="text" name="google_gtm_id" class="form-control" placeholder="GTM-XXXXXXX" value="{{ $settings['google_gtm_id'] ?? '' }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">GA4 Property ID</label>
                            <input type="text" name="google_property_id" class="form-control" placeholder="123456789" value="{{ $settings['google_property_id'] ?? '' }}">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.google_auth_mode') }}</label>
                        <select name="google_auth_mode" id="anl-ga-auth-mode" class="form-select form-select-sm">
                            <option value="service_account" @selected(($settings['google_auth_mode'] ?? 'service_account') === 'service_account')>Service Account JSON (RS256 JWT)</option>
                            <option value="oauth_refresh" @selected(($settings['google_auth_mode'] ?? '') === 'oauth_refresh')>OAuth2 Refresh Token</option>
                        </select>
                    </div>

                    <div id="anl-ga-sa-box" class="mb-3">
                        <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.service_account_json') }}</label>
                        <input type="file" name="google_service_account_file" accept=".json,application/json" class="form-control form-control-sm mb-2">
                        <textarea name="google_service_account_json" rows="2" class="form-control form-control-sm font-monospace" placeholder='{"type":"service_account","client_email":"...","private_key":"..."}'></textarea>
                        @if($secrets['google_service_account_json']['present'])
                            <div class="d-flex align-items-center justify-content-between mt-1 small">
                                <span class="text-success"><i class="icon-lock me-1"></i>{{ trans('lavero-admin-analytics::analytics.secret_stored') }}: <code>{{ $secrets['google_service_account_json']['masked'] }}</code></span>
                                <label class="text-danger mb-0"><input type="checkbox" name="clear_secrets[]" value="google_service_account_json" class="me-1">{{ trans('lavero-admin-analytics::analytics.clear_secret') }}</label>
                            </div>
                        @endif
                    </div>

                    <div id="anl-ga-oauth-box" class="mb-3 d-none">
                        <div class="row g-2">
                            <div class="col-12">
                                <input type="text" name="google_client_id" class="form-control form-control-sm" placeholder="OAuth Client ID" value="{{ $settings['google_client_id'] ?? '' }}">
                            </div>
                            <div class="col-6">
                                <input type="password" name="google_client_secret" class="form-control form-control-sm" autocomplete="new-password" placeholder="{{ $secrets['google_client_secret']['present'] ? $secrets['google_client_secret']['masked'] : 'Client Secret' }}">
                            </div>
                            <div class="col-6">
                                <input type="password" name="google_refresh_token" class="form-control form-control-sm" autocomplete="new-password" placeholder="{{ $secrets['google_refresh_token']['present'] ? $secrets['google_refresh_token']['masked'] : 'Refresh Token' }}">
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-3">
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="google_consent_mode" id="ga_consent" value="1" @checked(($settings['google_consent_mode'] ?? '0') === '1')><label class="form-check-label small" for="ga_consent">Consent Mode v2</label></div>
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="google_anonymize_ip" id="ga_anon" value="1" @checked(($settings['google_anonymize_ip'] ?? '1') === '1')><label class="form-check-label small" for="ga_anon">Anonymize IP</label></div>
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="google_debug_mode" id="ga_debug" value="1" @checked(($settings['google_debug_mode'] ?? '0') === '1')><label class="form-check-label small" for="ga_debug">Debug Mode</label></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        {{-- Script Injection & Privacy --}}
        <div class="col-12 col-lg-6">
            <div class="card anl-card h-100">
                <div class="card-header">
                    <h5 class="card-title"><i class="icon-shield-alt me-2 text-primary"></i>{{ trans('lavero-admin-analytics::analytics.tracking_privacy') }}</h5>
                </div>
                <div class="card-body">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="auto_inject_scripts" id="auto_inject_scripts" value="1" @checked(($settings['auto_inject_scripts'] ?? '1') === '1')>
                        <label class="form-check-label" for="auto_inject_scripts">{{ trans('lavero-admin-analytics::analytics.auto_inject_scripts') }}</label>
                    </div>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="exclude_admins" id="exclude_admins" value="1" @checked(($settings['exclude_admins'] ?? '1') === '1')>
                        <label class="form-check-label" for="exclude_admins">{{ trans('lavero-admin-analytics::analytics.exclude_admins') }}</label>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="respect_dnt" id="respect_dnt" value="1" @checked(($settings['respect_dnt'] ?? '1') === '1')>
                        <label class="form-check-label" for="respect_dnt">{{ trans('lavero-admin-analytics::analytics.respect_dnt') }}</label>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.exclude_paths') }}</label>
                            <textarea name="exclude_paths" rows="3" class="form-control form-control-sm font-monospace">{{ $settings['exclude_paths'] ?? '' }}</textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.exclude_ips') }}</label>
                            <textarea name="exclude_ips" rows="3" class="form-control form-control-sm font-monospace">{{ $settings['exclude_ips'] ?? '' }}</textarea>
                        </div>
                    </div>
                    <div class="small text-muted mt-2">
                        {{ trans('lavero-admin-analytics::analytics.blade_directives_hint') }}:
                        <code>@@analyticsScripts</code> / <code>@@analyticsBody</code>
                    </div>
                </div>
            </div>
        </div>

        {{-- Combined Metrics & Sync --}}
        <div class="col-12 col-lg-6">
            <div class="card anl-card h-100">
                <div class="card-header">
                    <h5 class="card-title"><i class="icon-sliders-h me-2 text-primary"></i>{{ trans('lavero-admin-analytics::analytics.combined_sync_settings') }}</h5>
                </div>
                <div class="card-body">
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.strategy_label') }}</label>
                            <select name="combined_strategy" class="form-select form-select-sm">
                                <option value="smart" @selected(($settings['combined_strategy'] ?? 'smart') === 'smart')>{{ trans('lavero-admin-analytics::analytics.strategy_smart') }}</option>
                                <option value="average" @selected(($settings['combined_strategy'] ?? '') === 'average')>{{ trans('lavero-admin-analytics::analytics.strategy_average') }}</option>
                                <option value="sum" @selected(($settings['combined_strategy'] ?? '') === 'sum')>{{ trans('lavero-admin-analytics::analytics.strategy_sum') }}</option>
                                <option value="primary_fallback" @selected(($settings['combined_strategy'] ?? '') === 'primary_fallback')>{{ trans('lavero-admin-analytics::analytics.strategy_primary_fallback') }}</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.primary_provider') }}</label>
                            <select name="primary_provider" class="form-select form-select-sm">
                                <option value="yandex" @selected(($settings['primary_provider'] ?? 'yandex') === 'yandex')>Yandex</option>
                                <option value="google" @selected(($settings['primary_provider'] ?? '') === 'google')>Google</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.currency') }}</label>
                            <input type="text" name="currency" class="form-control form-control-sm" value="{{ $settings['currency'] ?? 'RUB' }}">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6 col-md-3">
                            <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.sync_days') }}</label>
                            <input type="number" name="sync_days_default" min="1" max="365" class="form-control form-control-sm" value="{{ $settings['sync_days_default'] ?? '30' }}">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.sync_page_limit') }}</label>
                            <input type="number" name="sync_page_limit" min="50" max="2000" class="form-control form-control-sm" value="{{ $settings['sync_page_limit'] ?? '500' }}">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.sync_dim_limit') }}</label>
                            <input type="number" name="sync_dimension_limit" min="20" max="1000" class="form-control form-control-sm" value="{{ $settings['sync_dimension_limit'] ?? '200' }}">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">{{ trans('lavero-admin-analytics::analytics.retention_days') }}</label>
                            <input type="number" name="retention_days" min="30" max="1825" class="form-control form-control-sm" value="{{ $settings['retention_days'] ?? '400' }}">
                        </div>
                    </div>

                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="sync_auto_match_content" id="sync_auto_match" value="1" @checked(($settings['sync_auto_match_content'] ?? '1') === '1')>
                        <label class="form-check-label small" for="sync_auto_match">{{ trans('lavero-admin-analytics::analytics.sync_auto_match_content') }}</label>
                    </div>

                    <div class="small text-muted">
                        Cron: <code>Schedule::command('analytics:sync')->hourly();</code>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-3">
        <button type="submit" class="btn btn-primary px-4">
            <i class="icon-check me-1"></i>{{ trans('lavero-admin-analytics::analytics.save_settings') }}
        </button>
        <button type="button" class="btn btn-outline-primary" data-anl-sync data-sync-url="{{ route('analytics.sync') }}">
            <i class="icon-sync me-1"></i><span>{{ trans('lavero-admin-analytics::analytics.sync_now') }}</span>
        </button>
    </div>
</form>

{{-- Sync Logs --}}
<div class="card anl-card">
    <div class="card-header">
        <h5 class="card-title"><i class="icon-history me-2 text-primary"></i>{{ trans('lavero-admin-analytics::analytics.sync_logs_title') }}</h5>
        @if($logs->isNotEmpty())
            <form method="POST" action="{{ route('analytics.settings.clear-logs') }}">
                @csrf
                <button type="submit" class="btn btn-xs btn-outline-danger">{{ trans('lavero-admin-analytics::analytics.clear_logs') }}</button>
            </form>
        @endif
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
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
                    <tr>
                        <td>{{ $log->id }}</td>
                        <td><span class="badge bg-light text-dark border">{{ $log->provider }}</span> <span class="text-muted">{{ $log->trigger }}</span></td>
                        <td class="text-nowrap">{{ $log->date_from?->format('Y-m-d') }} – {{ $log->date_to?->format('Y-m-d') }}</td>
                        <td>
                            <span class="badge {{ $log->status === 'success' ? 'bg-success' : ($log->status === 'partial' ? 'bg-warning text-dark' : ($log->status === 'failed' ? 'bg-danger' : 'bg-secondary')) }}">
                                {{ $log->status }}
                            </span>
                        </td>
                        <td class="text-end">{{ number_format((int) $log->rows_synced) }}</td>
                        <td class="text-end">{{ number_format((int) $log->duration_ms) }} ms</td>
                        <td class="text-muted" style="max-width:340px;">{{ $log->message }}</td>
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

@include('lavero-admin-analytics::partials.charts-script')

<script data-exec-on-popstate>
(function () {
    var modeSelect = document.getElementById('anl-ga-auth-mode');
    var saBox = document.getElementById('anl-ga-sa-box');
    var oauthBox = document.getElementById('anl-ga-oauth-box');
    function syncAuthBoxes() {
        if (!modeSelect || !saBox || !oauthBox) return;
        var isOauth = modeSelect.value === 'oauth_refresh';
        saBox.classList.toggle('d-none', isOauth);
        oauthBox.classList.toggle('d-none', !isOauth);
    }
    if (modeSelect) {
        modeSelect.addEventListener('change', syncAuthBoxes);
        syncAuthBoxes();
    }

    function bindAjax(btnId, url, statusId, formatter) {
        var btn = document.getElementById(btnId);
        var box = document.getElementById(statusId);
        if (!btn || !box || btn.getAttribute('data-bound')) return;
        btn.setAttribute('data-bound', '1');
        btn.addEventListener('click', function () {
            btn.disabled = true;
            box.className = 'alert alert-secondary py-2 px-3 small mb-3';
            box.textContent = '...';
            var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                btn.disabled = false;
                box.className = 'alert ' + (res.ok ? 'alert-success' : 'alert-danger') + ' py-2 px-3 small mb-3';
                box.textContent = formatter(res);
            })
            .catch(function (err) {
                btn.disabled = false;
                box.className = 'alert alert-danger py-2 px-3 small mb-3';
                box.textContent = err.message || 'Request failed';
            });
        });
    }

    bindAjax('anl-test-ym', @json(route('analytics.settings.test-yandex')), 'anl-ym-status', function (r) {
        return r.ok ? ('OK: ' + (r.name || r.site || '') + ' (' + r.latency_ms + ' ms)') : (r.error || 'Error');
    });
    bindAjax('anl-import-ym-goals', @json(route('analytics.settings.import-yandex-goals')), 'anl-ym-status', function (r) {
        return r.ok ? ('Imported: ' + r.imported + ' / ' + r.total) : (r.error || 'Error');
    });
    bindAjax('anl-test-ga', @json(route('analytics.settings.test-google')), 'anl-ga-status', function (r) {
        return r.ok ? ('OK (' + r.latency_ms + ' ms)') : (r.error || 'Error');
    });
})();
</script>
