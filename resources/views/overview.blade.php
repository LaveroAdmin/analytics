@include('lavero-admin-analytics::partials.styles')
@include('lavero-admin-analytics::partials.nav', ['active' => 'overview'])

@php
    use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
    use LaveroAdmin\Admin\Analytics\Support\AnalyticsUi;

    $ymEnabled = $yandexEnabled ?? AnalyticsSetting::isProviderEnabled('yandex');
    $gaEnabled = $googleEnabled ?? AnalyticsSetting::isProviderEnabled('google');
    $bothEnabled = $ymEnabled && $gaEnabled;

    $kpis = $data['kpis'];
    $deltas = $data['deltas'];
    $ym = $data['yandex'];
    $ga = $data['google'];
    $health = $data['health'];
    $nr = $data['new_returning'] ?? ['new' => 0, 'returning' => 0, 'new_pct' => 0.0];
    $ymCounterId = AnalyticsUi::yandexCounterId();

    $lastSyncMeta = !empty($data['last_sync']['finished_at'])
        ? trans('lavero-admin-analytics::analytics.last_sync') . ': ' . $data['last_sync']['finished_at']
        : null;

    $healthColor = match ($health['grade'] ?? 'none') {
        'excellent' => '#10B981',
        'good'      => '#3b82f6',
        'fair'      => '#f59e0b',
        'poor'      => '#ef4444',
        default     => '#94a3b8',
    };
    $circ = 2 * M_PI * 40;
    $dash = round(((int) ($health['score'] ?? 0) / 100) * $circ, 2);

    $buildMetricSeries = static function (string $metricKey) use ($data): array {
        $mode = $data['mode'];
        $s = $data['series'];
        $combKey = match ($metricKey) {
            'users'       => 'combined_users',
            'pageviews'   => 'combined_pv',
            'conversions' => 'combined_conv',
            default       => 'combined_visits',
        };
        $ymKey = match ($metricKey) {
            'users'       => 'yandex_users',
            'pageviews'   => 'yandex_pv',
            'conversions' => 'yandex_conv',
            default       => 'yandex_visits',
        };
        $gaKey = match ($metricKey) {
            'users'       => 'google_users',
            'pageviews'   => 'google_pv',
            'conversions' => 'google_conv',
            default       => 'google_visits',
        };
        $prevKey = match ($metricKey) {
            'users'       => 'prev_users',
            'pageviews'   => 'prev_pv',
            'conversions' => 'prev_conv',
            default       => 'prev_visits',
        };

        $out = [];
        if ($mode === 'compare') {
            $out[] = ['name' => 'YM', 'color' => '#FC3F1D', 'data' => $s[$ymKey] ?? [], 'fill' => true, 'fillOpacity' => 0.12];
            $out[] = ['name' => 'GA4', 'color' => '#4285F4', 'data' => $s[$gaKey] ?? [], 'fill' => true, 'fillOpacity' => 0.12];
            $out[] = ['name' => trans('lavero-admin-analytics::analytics.mode_combined'), 'color' => '#10B981', 'data' => $s[$combKey] ?? [], 'width' => 1.8, 'dashed' => true];
        } elseif ($mode === 'yandex') {
            $out[] = ['name' => trans('lavero-admin-analytics::analytics.yandex_settings'), 'color' => '#FC3F1D', 'data' => $s[$ymKey] ?? [], 'fill' => true, 'fillOpacity' => 0.18];
            $out[] = ['name' => trans('lavero-admin-analytics::analytics.prev_period'), 'color' => '#94a3b8', 'data' => $s[$prevKey] ?? [], 'dashed' => true, 'width' => 1.6, 'isPrevious' => true];
        } elseif ($mode === 'google') {
            $out[] = ['name' => trans('lavero-admin-analytics::analytics.google_settings'), 'color' => '#4285F4', 'data' => $s[$gaKey] ?? [], 'fill' => true, 'fillOpacity' => 0.18];
            $out[] = ['name' => trans('lavero-admin-analytics::analytics.prev_period'), 'color' => '#94a3b8', 'data' => $s[$prevKey] ?? [], 'dashed' => true, 'width' => 1.6, 'isPrevious' => true];
        } else {
            $out[] = ['name' => trans('lavero-admin-analytics::analytics.mode_combined'), 'color' => '#10B981', 'data' => $s[$combKey] ?? [], 'fill' => true, 'fillOpacity' => 0.18];
            if ($data['has_ym']) {
                $out[] = ['name' => 'YM', 'color' => '#FC3F1D', 'data' => $s[$ymKey] ?? [], 'width' => 1.5];
            }
            if ($data['has_ga']) {
                $out[] = ['name' => 'GA4', 'color' => '#4285F4', 'data' => $s[$gaKey] ?? [], 'width' => 1.5];
            }
            $out[] = ['name' => trans('lavero-admin-analytics::analytics.prev_period'), 'color' => '#94a3b8', 'data' => $s[$prevKey] ?? [], 'dashed' => true, 'width' => 1.4, 'isPrevious' => true];
        }

        return $out;
    };

    $mainChartCfg = [
        'labels'        => $data['series']['labels'],
        'defaultMetric' => 'visits',
        'metrics'       => [
            'visits'      => $buildMetricSeries('visits'),
            'users'       => $buildMetricSeries('users'),
            'pageviews'   => $buildMetricSeries('pageviews'),
            'conversions' => $buildMetricSeries('conversions'),
        ],
        'annotations'   => $data['annotations'],
        'height'        => 270,
        'emptyText'     => trans('lavero-admin-analytics::analytics.no_data_period'),
    ];

    $newRetCfg = [
        'size'      => 132,
        'stroke'    => 17,
        'emptyText' => trans('lavero-admin-analytics::analytics.no_data_period'),
        'items'     => [
            ['label' => trans('lavero-admin-analytics::analytics.new_visitors'), 'value' => (int) ($nr['new'] ?? 0), 'color' => '#10B981'],
            ['label' => trans('lavero-admin-analytics::analytics.returning_visitors'), 'value' => (int) ($nr['returning'] ?? 0), 'color' => '#4285F4'],
        ],
    ];

    $channelsCfg = [
        'compare'   => $data['mode'] === 'compare',
        'emptyText' => trans('lavero-admin-analytics::analytics.no_data_period'),
        'items'     => array_map(static fn ($c) => [
            'label' => $c['label'],
            'value' => $c['visits'],
            'share' => $c['share'],
            'ym'    => $c['ym_visits'],
            'ga'    => $c['ga_visits'],
        ], array_slice($data['channels'], 0, 6)),
    ];

    $devicesCfg = [
        'size'      => 132,
        'stroke'    => 17,
        'emptyText' => trans('lavero-admin-analytics::analytics.no_data_period'),
        'items'     => array_map(static fn ($d) => [
            'label' => $d['label'],
            'value' => $d['visits'],
        ], $data['devices']),
    ];

    $discrepancyThreshold = (float) ($data['discrepancy_threshold'] ?? AnalyticsSetting::getInt('discrepancy_threshold', 20));
    $highBounceThreshold = (float) ($data['high_bounce_threshold'] ?? AnalyticsSetting::getInt('high_bounce_threshold', 65));
    $currency = AnalyticsSetting::getValue('currency', 'RUB');

    $maxTopPv = 1;
    foreach ($data['top_pages'] as $tp) {
        if ((int) ($tp['pageviews'] ?? 0) > $maxTopPv) {
            $maxTopPv = (int) $tp['pageviews'];
        }
    }

    $healthBars = [
        ['key' => 'trend', 'max' => 25, 'color' => '#10B981'],
        ['key' => 'bounce', 'max' => 25, 'color' => '#3b82f6'],
        ['key' => 'engagement', 'max' => 20, 'color' => '#8b5cf6'],
        ['key' => 'conversions', 'max' => 15, 'color' => '#f59e0b'],
        ['key' => 'consistency', 'max' => 15, 'color' => '#06b6d4'],
    ];

    $totalProviderVisits = max(1, (int) ($ym['visits'] ?? 0) + (int) ($ga['visits'] ?? 0));
    $ymSharePct = round(((int) ($ym['visits'] ?? 0) / $totalProviderVisits) * 100, 1);
    $gaSharePct = round(100 - $ymSharePct, 1);
@endphp

<div class="anl-hub">
    @include('lavero-admin-analytics::partials.toolbar', [
        'period'       => $data['period'],
        'mode'         => $data['mode'],
        'strategy'     => $data['strategy'],
        'lastSyncMeta' => $lastSyncMeta,
        'exportUrl'    => route('analytics.overview.export', request()->all()),
    ])

    @if(!$yandexConfigured && !$googleConfigured)
        <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <strong><i class="icon-plug me-1"></i>{{ trans('lavero-admin-analytics::analytics.setup_banner_title') }}</strong>
                <div class="small">{{ trans('lavero-admin-analytics::analytics.setup_banner_desc') }}</div>
            </div>
            <a href="{{ route('analytics.settings') }}" class="btn btn-sm btn-primary text-nowrap">
                {{ trans('lavero-admin-analytics::analytics.go_to_settings') }} &rarr;
            </a>
        </div>
    @endif

    {{-- Provider status strip --}}
    <div class="anl-status-strip mb-3 small">
        <div class="d-flex flex-wrap align-items-center gap-2">
            @if($ymEnabled)
                <span class="badge {{ $yandexConfigured ? 'anl-badge-ym' : 'anl-badge-neutral' }}">
                    YM: {{ $yandexConfigured ? trans('lavero-admin-analytics::analytics.connected') : trans('lavero-admin-analytics::analytics.not_configured') }}
                </span>
            @endif
            @if($gaEnabled)
                <span class="badge {{ $googleConfigured ? 'anl-badge-ga' : 'anl-badge-neutral' }}">
                    GA4: {{ $googleConfigured ? trans('lavero-admin-analytics::analytics.connected') : trans('lavero-admin-analytics::analytics.not_configured') }}
                </span>
            @endif
            @if($bothEnabled && $data['has_ym'] && $data['has_ga'])
                <span class="badge {{ $data['discrepancy'] >= $discrepancyThreshold ? 'anl-badge-warn' : 'anl-badge-neutral' }}">
                    {{ trans('lavero-admin-analytics::analytics.discrepancy_badge', ['pct' => $data['discrepancy']]) }}
                </span>
            @endif
            @if($gaEnabled && $googleConfigured)
                <span id="anl-realtime-pill" class="badge anl-badge-up d-none">
                    <i class="icon-signal me-1"></i><span id="anl-realtime-count">0</span> {{ trans('lavero-admin-analytics::analytics.online_now') }}
                </span>
            @endif
        </div>
        <div class="text-muted tabular-nums">
            @if($data['last_sync'])
                {{ trans('lavero-admin-analytics::analytics.last_sync') }}: <strong>{{ $data['last_sync']['finished_at'] ?: '—' }}</strong>
                ({{ trans('lavero-admin-analytics::analytics.rows_count', ['count' => AnalyticsUi::formatInt($data['last_sync']['rows_synced'])]) }})
            @else
                {{ trans('lavero-admin-analytics::analytics.never_synced') }}
            @endif
        </div>
    </div>

    {{-- 6-card KPI strip --}}
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-4 col-xl-2">
            <div class="anl-kpi">
                <div>
                    <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.kpi_visits') }}</div>
                    <div class="anl-kpi__value">{{ AnalyticsUi::formatInt($kpis['visits']) }}</div>
                </div>
                <div class="anl-kpi__spark">{!! AnalyticsUi::sparklineSvg($data['series']['combined_visits'] ?? [], 150, 28, '#10B981') !!}</div>
                <div class="anl-kpi__meta">
                    @if($bothEnabled)
                        <span class="d-inline-flex align-items-center gap-1 tabular-nums">
                            <span class="anl-legend-dot anl-dot-ym m-0"></span>{{ AnalyticsUi::formatInt($ym['visits']) }}
                            <span class="anl-legend-dot anl-dot-ga ms-1 me-0"></span>{{ AnalyticsUi::formatInt($ga['visits']) }}
                        </span>
                    @else
                        <span class="tabular-nums">{{ trans('lavero-admin-analytics::analytics.prev_short') }}: {{ AnalyticsUi::formatInt($data['prev_kpis']['visits'] ?? 0) }}</span>
                    @endif
                    {!! AnalyticsUi::deltaBadge($deltas['visits']) !!}
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="anl-kpi">
                <div>
                    <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.kpi_users') }}</div>
                    <div class="anl-kpi__value">{{ AnalyticsUi::formatInt($kpis['users']) }}</div>
                </div>
                <div class="anl-kpi__spark">{!! AnalyticsUi::sparklineSvg($data['series']['combined_users'] ?? [], 150, 28, '#4285F4') !!}</div>
                <div class="anl-kpi__meta">
                    <span>{{ trans('lavero-admin-analytics::analytics.new_visitors_pct', ['pct' => AnalyticsUi::formatPercent($nr['new_pct'] ?? 0)]) }}</span>
                    {!! AnalyticsUi::deltaBadge($deltas['users']) !!}
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="anl-kpi">
                <div>
                    <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.kpi_pageviews') }}</div>
                    <div class="anl-kpi__value">{{ AnalyticsUi::formatInt($kpis['pageviews']) }}</div>
                </div>
                <div class="anl-kpi__spark">{!! AnalyticsUi::sparklineSvg($data['series']['combined_pv'] ?? [], 150, 28, '#0284c7') !!}</div>
                <div class="anl-kpi__meta">
                    <span>{{ trans('lavero-admin-analytics::analytics.kpi_depth') }}: {{ AnalyticsUi::formatFloat($kpis['page_depth'], 2) }}</span>
                    {!! AnalyticsUi::deltaBadge($deltas['pageviews']) !!}
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="anl-kpi">
                <div>
                    <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.kpi_bounce_rate') }}</div>
                    <div class="anl-kpi__value">{{ AnalyticsUi::formatPercent($kpis['bounce_rate']) }}</div>
                </div>
                <div class="anl-kpi__meta mt-auto pt-3">
                    <span>{{ trans('lavero-admin-analytics::analytics.lower_is_better') }}</span>
                    {!! AnalyticsUi::deltaBadge($deltas['bounce_rate'], true) !!}
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="anl-kpi">
                <div>
                    <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.kpi_duration') }}</div>
                    <div class="anl-kpi__value">{{ AnalyticsUi::formatDuration($kpis['avg_duration']) }}</div>
                </div>
                <div class="anl-kpi__meta mt-auto pt-3">
                    <span>{{ trans('lavero-admin-analytics::analytics.avg_visit_label') }}</span>
                    {!! AnalyticsUi::deltaBadge($deltas['avg_duration']) !!}
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <div class="anl-kpi">
                <div>
                    <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.kpi_conversions') }}</div>
                    <div class="anl-kpi__value">{{ AnalyticsUi::formatInt($kpis['conversions']) }}</div>
                </div>
                <div class="anl-kpi__spark">{!! AnalyticsUi::sparklineSvg($data['series']['combined_conv'] ?? [], 150, 28, '#f59e0b') !!}</div>
                <div class="anl-kpi__meta">
                    <span>CR {{ AnalyticsUi::formatPercent($kpis['conversion_rate'], 2) }}@if((float) $kpis['revenue'] > 0) · {{ AnalyticsUi::formatInt($kpis['revenue']) }} {{ $currency }}@endif</span>
                    {!! AnalyticsUi::deltaBadge($deltas['conversions']) !!}
                </div>
            </div>
        </div>
    </div>

    {{-- Main Dynamics Chart + Health Score & Insights --}}
    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-8">
            <div class="card anl-card anl-chart-card h-100">
                <div class="card-header">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="anl-card-head-title"><i class="icon-chart-area text-primary"></i>{{ trans('lavero-admin-analytics::analytics.visits_dynamics') }}</span>
                        <div class="anl-metric-pills" role="group">
                            <button type="button" class="active" data-anl-chart-metric="visits">{{ trans('lavero-admin-analytics::analytics.kpi_visits') }}</button>
                            <button type="button" data-anl-chart-metric="users">{{ trans('lavero-admin-analytics::analytics.kpi_users') }}</button>
                            <button type="button" data-anl-chart-metric="pageviews">{{ trans('lavero-admin-analytics::analytics.kpi_pageviews') }}</button>
                            <button type="button" data-anl-chart-metric="conversions">{{ trans('lavero-admin-analytics::analytics.kpi_conversions') }}</button>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3 small">
                        @if($data['mode'] !== 'compare')
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" id="anl-ov-compare" data-anl-chart-compare checked>
                                <label class="form-check-label text-muted small" for="anl-ov-compare">{{ trans('lavero-admin-analytics::analytics.compare_prev_period') }}</label>
                            </div>
                        @endif
                        <button type="button" class="btn btn-xs btn-outline-secondary text-nowrap" id="anl-quick-ann-toggle">
                            <i class="icon-flag me-1"></i>{{ trans('lavero-admin-analytics::analytics.add_annotation') }}
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div id="anl-quick-ann-box" class="d-none border rounded p-3 mb-3" style="background:var(--code-bg,#f8fafc);">
                        <form id="anl-quick-ann-form" class="row g-2 align-items-end">
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-1">{{ trans('lavero-admin-analytics::analytics.annotation_date') }}</label>
                                <input type="date" name="event_date" class="form-control form-control-sm" value="{{ $data['period']['to'] }}" required>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small mb-1">{{ trans('lavero-admin-analytics::analytics.category') }}</label>
                                <select name="category" class="form-select form-select-sm">
                                    <option value="release">{{ trans('lavero-admin-analytics::analytics.cat_release') }}</option>
                                    <option value="seo">{{ trans('lavero-admin-analytics::analytics.cat_seo') }}</option>
                                    <option value="campaign">{{ trans('lavero-admin-analytics::analytics.cat_campaign') }}</option>
                                    <option value="content">{{ trans('lavero-admin-analytics::analytics.cat_content') }}</option>
                                    <option value="incident">{{ trans('lavero-admin-analytics::analytics.cat_incident') }}</option>
                                </select>
                            </div>
                            <div class="col-12 col-md-5">
                                <label class="form-label small mb-1">{{ trans('lavero-admin-analytics::analytics.annotation_title') }}</label>
                                <input type="text" name="title" class="form-control form-control-sm" placeholder="{{ trans('lavero-admin-analytics::analytics.annotation_placeholder') }}" required>
                            </div>
                            <div class="col-12 col-md-2">
                                <button type="submit" class="btn btn-sm btn-primary w-100">{{ trans('lavero-admin-analytics::analytics.save') }}</button>
                            </div>
                        </form>
                    </div>

                    <div class="d-flex flex-wrap gap-3 small mb-2" data-anl-chart-legend></div>
                    <div class="anl-chart-wrap" data-anl-chart="line" data-chart='@json($mainChartCfg)'></div>

                    @if(!empty($data['annotations']))
                        <div class="anl-annotations mt-3 pt-2 border-top">
                            <span class="small text-muted me-1">{{ trans('lavero-admin-analytics::analytics.events_label') }}:</span>
                            @foreach(array_slice($data['annotations'], 0, 8) as $ann)
                                <a href="{{ route('analytics.annotations.index') }}" class="anl-ann-chip" title="{{ $ann['title'] }}">
                                    <span class="anl-ann-dot" style="background:{{ $ann['color'] ?? '#3b82f6' }};"></span>
                                    <span class="tabular-nums">{{ substr((string) ($ann['date'] ?? ''), 5) }}</span>
                                    <span>{{ \Illuminate\Support\Str::limit($ann['title'] ?? '', 26) }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="card anl-card h-100">
                <div class="card-header">
                    <span class="anl-card-head-title"><i class="icon-heartbeat text-success"></i>{{ trans('lavero-admin-analytics::analytics.site_health') }}</span>
                    @if($bothEnabled)
                        <a href="{{ route('analytics.compare') }}" class="btn btn-xs btn-outline-secondary">{{ trans('lavero-admin-analytics::analytics.menu_compare') }} &rarr;</a>
                    @endif
                </div>
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center gap-3 mb-3 pb-3 border-bottom">
                        <div class="anl-health-ring">
                            <svg width="96" height="96" viewBox="0 0 96 96">
                                <circle cx="48" cy="48" r="40" fill="none" stroke="var(--border-color, #e2e8f0)" stroke-width="9"/>
                                <circle cx="48" cy="48" r="40" fill="none" stroke="{{ $healthColor }}" stroke-width="9"
                                        stroke-linecap="round"
                                        stroke-dasharray="{{ $dash }} {{ round($circ, 2) }}"
                                        transform="rotate(-90 48 48)"/>
                            </svg>
                            <span class="anl-health-value tabular-nums" style="color: {{ $healthColor }};">{{ $health['score'] }}</span>
                        </div>
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-semibold fs-6">{{ trans('lavero-admin-analytics::analytics.health_grade_' . $health['grade']) }}</div>
                            <div class="small text-muted">{{ trans($bothEnabled ? 'lavero-admin-analytics::analytics.health_desc' : 'lavero-admin-analytics::analytics.health_desc_single') }}</div>
                        </div>
                    </div>

                    @if(!empty($health['components']))
                        <div class="anl-health-bars mb-3 pb-3 border-bottom">
                            @foreach($healthBars as $hb)
                                @continue(!array_key_exists($hb['key'], $health['components']))
                                @php
                                    $val = (int) ($health['components'][$hb['key']] ?? 0);
                                    $maxVal = (int) ($health['max_components'][$hb['key']] ?? $hb['max']);
                                    $pct = $maxVal > 0 ? ($val / $maxVal) * 100 : 0;
                                @endphp
                                <div class="anl-health-bar-row">
                                    <span class="text-muted text-truncate">{{ trans('lavero-admin-analytics::analytics.health_comp_' . $hb['key']) }}</span>
                                    {!! AnalyticsUi::barTrack($pct, $hb['color']) !!}
                                    <span class="text-end fw-semibold tabular-nums">{{ $val }}/{{ $maxVal }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <div class="d-flex flex-column gap-2">
                        @forelse($data['insights'] as $ins)
                            <div class="anl-insight-item">
                                <i class="{{ $ins['icon'] }} text-{{ $ins['type'] }} mt-1"></i>
                                <div class="small">
                                    <div class="fw-semibold">{{ trans('lavero-admin-analytics::analytics.' . $ins['title']) }}</div>
                                    <div class="text-muted">{{ trans('lavero-admin-analytics::analytics.' . $ins['message'], $ins['params']) }}</div>
                                </div>
                            </div>
                        @empty
                            <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.no_insights') }}</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 3-column Breakdown Row: New vs Returning | Channels | Devices --}}
    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-4">
            <div class="card anl-card h-100">
                <div class="card-header">
                    <span class="anl-card-head-title"><i class="icon-users text-primary"></i>{{ trans('lavero-admin-analytics::analytics.new_vs_returning') }}</span>
                </div>
                <div class="card-body d-flex flex-column justify-content-center">
                    <div data-anl-chart="donut" data-chart='@json($newRetCfg)'></div>

                    <div class="d-flex justify-content-around small text-muted mt-3 pt-2 border-top tabular-nums">
                        <span>{{ trans('lavero-admin-analytics::analytics.new_visitors') }}: <strong>{{ AnalyticsUi::formatInt($nr['new'] ?? 0) }}</strong></span>
                        <span>{{ trans('lavero-admin-analytics::analytics.returning_visitors') }}: <strong>{{ AnalyticsUi::formatInt($nr['returning'] ?? 0) }}</strong></span>
                    </div>

                    @if($bothEnabled && $data['has_ym'] && $data['has_ga'])
                        <div class="mt-3 pt-2 border-top">
                            <div class="d-flex justify-content-between small mb-1 tabular-nums">
                                <span class="text-muted">{{ trans('lavero-admin-analytics::analytics.provider_share') }}</span>
                                <span>
                                    <strong style="color:#FC3F1D;">YM {{ $ymSharePct }}%</strong> ·
                                    <strong style="color:#4285F4;">GA {{ $gaSharePct }}%</strong>
                                </span>
                            </div>
                            <div class="anl-provider-bar">
                                <span style="width:{{ $ymSharePct }}%;background:#FC3F1D;"></span>
                                <span style="width:{{ $gaSharePct }}%;background:#4285F4;"></span>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="card anl-card h-100">
                <div class="card-header">
                    <span class="anl-card-head-title"><i class="icon-compass text-primary"></i>{{ trans('lavero-admin-analytics::analytics.traffic_channels') }}</span>
                    <a href="{{ route('analytics.audience') }}" class="btn btn-xs btn-outline-secondary">{{ trans('lavero-admin-analytics::analytics.view_all') }} &rarr;</a>
                </div>
                <div class="card-body">
                    <div data-anl-chart="bars" data-chart='@json($channelsCfg)'></div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="card anl-card h-100">
                <div class="card-header">
                    <span class="anl-card-head-title"><i class="icon-desktop text-primary"></i>{{ trans('lavero-admin-analytics::analytics.devices') }}</span>
                    <a href="{{ route('analytics.audience', ['tab' => 'devices']) }}" class="btn btn-xs btn-outline-secondary">{{ trans('lavero-admin-analytics::analytics.view_all') }} &rarr;</a>
                </div>
                <div class="card-body d-flex align-items-center justify-content-center">
                    <div class="w-100" data-anl-chart="donut" data-chart='@json($devicesCfg)'></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Top Pages Card (Searchable + Sortable + YM Tool Links) --}}
    <div class="card anl-card">
        <div class="card-header">
            <span class="anl-card-head-title"><i class="icon-file-alt text-primary"></i>{{ trans('lavero-admin-analytics::analytics.top_pages') }}</span>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <input type="search" class="form-control form-control-sm anl-table-search" data-anl-table-filter="#anl-tbl-top-pages" placeholder="{{ trans('lavero-admin-analytics::analytics.search_table_placeholder') }}">
                <span class="badge anl-badge-neutral tabular-nums" data-anl-table-count="#anl-tbl-top-pages">{{ count($data['top_pages']) }}</span>
                <a href="{{ route('analytics.content') }}" class="btn btn-xs btn-outline-primary text-nowrap">{{ trans('lavero-admin-analytics::analytics.menu_content') }} &rarr;</a>
            </div>
        </div>
        <div class="card-body p-0">
            @if(empty($data['top_pages']))
                {!! AnalyticsUi::emptyState('icon-file-alt', trans('lavero-admin-analytics::analytics.no_data_period')) !!}
            @else
                <div class="table-responsive">
                    <table class="table table-hover mb-0 anl-table" id="anl-tbl-top-pages">
                        <thead>
                        <tr>
                            <th data-anl-sort="text">{{ trans('lavero-admin-analytics::analytics.page_path') }}</th>
                            <th class="text-end" data-anl-sort="num" style="min-width:130px;">{{ trans('lavero-admin-analytics::analytics.kpi_pageviews') }}</th>
                            @if($bothEnabled)
                                <th class="text-end" data-anl-sort="num"><span class="anl-legend-dot anl-dot-ym"></span>YM</th>
                                <th class="text-end" data-anl-sort="num"><span class="anl-legend-dot anl-dot-ga"></span>GA4</th>
                            @endif
                            <th class="text-end" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.kpi_bounce_rate') }}</th>
                            <th class="text-end" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.kpi_duration') }}</th>
                            <th class="text-end" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.kpi_conversions') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($data['top_pages'] as $page)
                            @php
                                $pv = (int) ($page['pageviews'] ?? 0);
                                $pvPct = ($pv / $maxTopPv) * 100;
                            @endphp
                            <tr>
                                <td class="anl-url-cell">
                                    <div class="d-flex align-items-center flex-wrap gap-1">
                                        <a href="{{ route('analytics.content.page', ['path' => $page['path'], 'preset' => $data['period']['days']]) }}" class="text-decoration-none fw-medium">
                                            {{ $page['page_title'] ?: $page['path'] }}
                                        </a>
                                        {!! AnalyticsUi::pageToolLinks((string) $page['path'], $ymCounterId) !!}
                                    </div>
                                    <div class="small text-muted"><code class="la-code">{{ $page['path'] }}</code></div>
                                </td>
                                <td class="text-end tabular-nums" data-anl-val="{{ $pv }}">
                                    <div class="fw-semibold mb-1">{{ AnalyticsUi::formatInt($pv) }}</div>
                                    {!! AnalyticsUi::barTrack($pvPct, '#10B981') !!}
                                </td>
                                @if($bothEnabled)
                                    <td class="text-end text-muted tabular-nums" data-anl-val="{{ (int) $page['ym_pageviews'] }}">{{ AnalyticsUi::formatInt($page['ym_pageviews']) }}</td>
                                    <td class="text-end text-muted tabular-nums" data-anl-val="{{ (int) $page['ga_pageviews'] }}">{{ AnalyticsUi::formatInt($page['ga_pageviews']) }}</td>
                                @endif
                                <td class="text-end tabular-nums" data-anl-val="{{ (float) $page['bounce_rate'] }}">
                                    <span class="badge {{ $page['bounce_rate'] >= $highBounceThreshold ? 'anl-badge-down' : 'anl-badge-neutral' }}">
                                        {{ AnalyticsUi::formatPercent($page['bounce_rate']) }}
                                    </span>
                                </td>
                                <td class="text-end text-muted tabular-nums" data-anl-val="{{ (float) $page['avg_duration'] }}">{{ AnalyticsUi::formatDuration($page['avg_duration']) }}</td>
                                <td class="text-end fw-semibold tabular-nums" data-anl-val="{{ (int) $page['conversions'] }}">{{ AnalyticsUi::formatInt($page['conversions']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>

@include('lavero-admin-analytics::partials.charts-script')

<script data-exec-on-popstate>
(function () {
    var toggle = document.getElementById('anl-quick-ann-toggle');
    var box = document.getElementById('anl-quick-ann-box');
    var form = document.getElementById('anl-quick-ann-form');
    if (toggle && box && !toggle.getAttribute('data-bound')) {
        toggle.setAttribute('data-bound', '1');
        toggle.addEventListener('click', function () {
            box.classList.toggle('d-none');
        });
    }
    if (form && !form.getAttribute('data-bound')) {
        form.setAttribute('data-bound', '1');
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            var fd = new FormData(form);
            fetch(@json(route('analytics.annotations.quick')), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                body: fd
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res.ok) window.location.reload();
                else alert(res.message || 'Error');
            });
        });
    }

    @if($gaEnabled && $googleConfigured)
    fetch(@json(route('analytics.realtime')), { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (rt) {
            if (rt && rt.available) {
                var pill = document.getElementById('anl-realtime-pill');
                var cnt = document.getElementById('anl-realtime-count');
                if (pill && cnt) {
                    cnt.textContent = String(rt.active_users || 0);
                    pill.classList.remove('d-none');
                }
            }
        })
        .catch(function () {});
    @endif
})();
</script>
