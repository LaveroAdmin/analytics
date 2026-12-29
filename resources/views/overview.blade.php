@include('lavero-admin-analytics::partials.styles')
@include('lavero-admin-analytics::partials.toolbar', [
    'period'    => $data['period'],
    'mode'      => $data['mode'],
    'strategy'  => $data['strategy'],
    'exportUrl' => route('analytics.overview.export', request()->all()),
])

@php
    $kpis = $data['kpis'];
    $deltas = $data['deltas'];
    $ym = $data['yandex'];
    $ga = $data['google'];
    $health = $data['health'];
    $healthColor = match ($health['grade'] ?? 'none') {
        'excellent' => '#10B981',
        'good'      => '#3b82f6',
        'fair'      => '#f59e0b',
        'poor'      => '#ef4444',
        default     => '#94a3b8',
    };
    $circ = 2 * M_PI * 40;
    $dash = round(((int) ($health['score'] ?? 0) / 100) * $circ, 2);

    $fmtDuration = static function (float $seconds): string {
        $sec = (int) round($seconds);
        return sprintf('%d:%02d', intdiv($sec, 60), $sec % 60);
    };

    $lineSeries = [];
    if ($data['mode'] === 'compare') {
        $lineSeries[] = ['name' => trans('lavero-admin-analytics::analytics.yandex_settings'), 'color' => '#FC3F1D', 'data' => $data['series']['yandex_visits'], 'fill' => true, 'fillOpacity' => 0.08];
        $lineSeries[] = ['name' => trans('lavero-admin-analytics::analytics.google_settings'), 'color' => '#4285F4', 'data' => $data['series']['google_visits'], 'fill' => true, 'fillOpacity' => 0.08];
        $lineSeries[] = ['name' => trans('lavero-admin-analytics::analytics.mode_combined'), 'color' => '#10B981', 'data' => $data['series']['combined_visits'], 'width' => 1.8, 'dashed' => true];
    } elseif ($data['mode'] === 'yandex') {
        $lineSeries[] = ['name' => trans('lavero-admin-analytics::analytics.yandex_settings'), 'color' => '#FC3F1D', 'data' => $data['series']['yandex_visits'], 'fill' => true, 'fillOpacity' => 0.14];
        $lineSeries[] = ['name' => trans('lavero-admin-analytics::analytics.prev_period'), 'color' => '#94a3b8', 'data' => $data['series']['prev_visits'], 'dashed' => true, 'width' => 1.6];
    } elseif ($data['mode'] === 'google') {
        $lineSeries[] = ['name' => trans('lavero-admin-analytics::analytics.google_settings'), 'color' => '#4285F4', 'data' => $data['series']['google_visits'], 'fill' => true, 'fillOpacity' => 0.14];
        $lineSeries[] = ['name' => trans('lavero-admin-analytics::analytics.prev_period'), 'color' => '#94a3b8', 'data' => $data['series']['prev_visits'], 'dashed' => true, 'width' => 1.6];
    } else {
        $lineSeries[] = ['name' => trans('lavero-admin-analytics::analytics.mode_combined'), 'color' => '#10B981', 'data' => $data['series']['combined_visits'], 'fill' => true, 'fillOpacity' => 0.14];
        if ($data['has_ym']) {
            $lineSeries[] = ['name' => 'YM', 'color' => '#FC3F1D', 'data' => $data['series']['yandex_visits'], 'width' => 1.5];
        }
        if ($data['has_ga']) {
            $lineSeries[] = ['name' => 'GA4', 'color' => '#4285F4', 'data' => $data['series']['google_visits'], 'width' => 1.5];
        }
        $lineSeries[] = ['name' => trans('lavero-admin-analytics::analytics.prev_period'), 'color' => '#94a3b8', 'data' => $data['series']['prev_visits'], 'dashed' => true, 'width' => 1.4];
    }

    $mainChartCfg = [
        'labels'      => $data['series']['labels'],
        'series'      => $lineSeries,
        'annotations' => $data['annotations'],
        'height'      => 270,
        'emptyText'   => trans('lavero-admin-analytics::analytics.no_data_period'),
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
        ], array_slice($data['channels'], 0, 7)),
    ];

    $devicesCfg = [
        'emptyText' => trans('lavero-admin-analytics::analytics.no_data_period'),
        'items'     => array_map(static fn ($d) => [
            'label' => $d['label'],
            'value' => $d['visits'],
        ], $data['devices']),
    ];

    $deltaBadge = static function (array $delta, bool $invert = false): string {
        $dir = $delta['direction'] ?? 'flat';
        $pct = (float) ($delta['pct'] ?? 0);
        if ($dir === 'flat') {
            return '<span class="badge anl-badge-neutral">0%</span>';
        }
        $good = $invert ? ($dir === 'down') : ($dir === 'up');
        $cls = $good ? 'anl-badge-up' : 'anl-badge-down';
        $sign = $pct > 0 ? '+' : '';
        return '<span class="badge ' . $cls . '">' . $sign . $pct . '%</span>';
    };
    $discrepancyThreshold = (float) ($data['discrepancy_threshold'] ?? \LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting::getInt('discrepancy_threshold', 20));
    $highBounceThreshold = (float) ($data['high_bounce_threshold'] ?? \LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting::getInt('high_bounce_threshold', 65));
@endphp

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
        <span class="badge {{ $yandexConfigured ? 'anl-badge-ym' : 'bg-secondary' }}">
            YM: {{ $yandexConfigured ? trans('lavero-admin-analytics::analytics.connected') : trans('lavero-admin-analytics::analytics.not_configured') }}
        </span>
        <span class="badge {{ $googleConfigured ? 'anl-badge-ga' : 'bg-secondary' }}">
            GA4: {{ $googleConfigured ? trans('lavero-admin-analytics::analytics.connected') : trans('lavero-admin-analytics::analytics.not_configured') }}
        </span>
        @if($data['has_ym'] && $data['has_ga'])
            <span class="badge {{ $data['discrepancy'] >= $discrepancyThreshold ? 'anl-badge-warn' : 'anl-badge-neutral' }}">
                {{ trans('lavero-admin-analytics::analytics.discrepancy_badge', ['pct' => $data['discrepancy']]) }}
            </span>
        @endif
        <span id="anl-realtime-pill" class="badge anl-badge-neutral d-none">
            <i class="icon-signal text-success me-1"></i><span id="anl-realtime-count">0</span> {{ trans('lavero-admin-analytics::analytics.online_now') }}
        </span>
    </div>
    <div class="text-muted">
        @if($data['last_sync'])
            {{ trans('lavero-admin-analytics::analytics.last_sync') }}: <strong>{{ $data['last_sync']['finished_at'] ?: '—' }}</strong>
            ({{ trans('lavero-admin-analytics::analytics.rows_count', ['count' => number_format((int) $data['last_sync']['rows_synced'])]) }})
        @else
            {{ trans('lavero-admin-analytics::analytics.never_synced') }}
        @endif
    </div>
</div>

{{-- KPI Cards --}}
<div class="row g-3 mb-3">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card anl-kpi-card h-100">
            <div class="card-body d-flex align-items-start justify-content-between gap-2">
                <div class="min-w-0">
                    <div class="text-muted small mb-1">{{ trans('lavero-admin-analytics::analytics.kpi_visits') }}</div>
                    <div class="anl-kpi-value"><span class="fs-3 fw-bold">{{ number_format((int) $kpis['visits']) }}</span>{!! $deltaBadge($deltas['visits']) !!}</div>
                    <div class="small text-muted d-flex flex-wrap gap-2">
                        <span><span class="anl-legend-dot anl-dot-ym"></span>{{ number_format((int) $ym['visits']) }}</span>
                        <span><span class="anl-legend-dot anl-dot-ga"></span>{{ number_format((int) $ga['visits']) }}</span>
                    </div>
                </div>
                <span class="anl-kpi-icon bg-success bg-opacity-10 text-success"><i class="icon-chart-line"></i></span>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card anl-kpi-card h-100">
            <div class="card-body d-flex align-items-start justify-content-between gap-2">
                <div class="min-w-0">
                    <div class="text-muted small mb-1">{{ trans('lavero-admin-analytics::analytics.kpi_users') }}</div>
                    <div class="anl-kpi-value"><span class="fs-3 fw-bold">{{ number_format((int) $kpis['users']) }}</span>{!! $deltaBadge($deltas['users']) !!}</div>
                    <div class="small text-muted">
                        {{ trans('lavero-admin-analytics::analytics.kpi_pageviews') }}: <strong>{{ number_format((int) $kpis['pageviews']) }}</strong>
                    </div>
                </div>
                <span class="anl-kpi-icon bg-primary bg-opacity-10 text-primary"><i class="icon-users"></i></span>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card anl-kpi-card h-100">
            <div class="card-body d-flex align-items-start justify-content-between gap-2">
                <div class="min-w-0">
                    <div class="text-muted small mb-1">{{ trans('lavero-admin-analytics::analytics.kpi_bounce_rate') }}</div>
                    <div class="anl-kpi-value"><span class="fs-3 fw-bold">{{ number_format((float) $kpis['bounce_rate'], 1) }}%</span>{!! $deltaBadge($deltas['bounce_rate'], true) !!}</div>
                    <div class="small text-muted">
                        {{ trans('lavero-admin-analytics::analytics.kpi_duration') }}: <strong>{{ $fmtDuration((float) $kpis['avg_duration']) }}</strong>
                        · {{ trans('lavero-admin-analytics::analytics.kpi_depth') }}: <strong>{{ number_format((float) $kpis['page_depth'], 2) }}</strong>
                    </div>
                </div>
                <span class="anl-kpi-icon bg-warning bg-opacity-10 text-warning"><i class="icon-clock"></i></span>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card anl-kpi-card h-100">
            <div class="card-body d-flex align-items-start justify-content-between gap-2">
                <div class="min-w-0">
                    <div class="text-muted small mb-1">{{ trans('lavero-admin-analytics::analytics.kpi_conversions') }}</div>
                    <div class="anl-kpi-value"><span class="fs-3 fw-bold">{{ number_format((int) $kpis['conversions']) }}</span>{!! $deltaBadge($deltas['conversions']) !!}</div>
                    <div class="small text-muted">
                        CR: <strong>{{ number_format((float) $kpis['conversion_rate'], 2) }}%</strong>
                        @if((float) $kpis['revenue'] > 0)
                            · {{ number_format((float) $kpis['revenue'], 0) }} {{ \LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting::getValue('currency', 'RUB') }}
                        @endif
                    </div>
                </div>
                <span class="anl-kpi-icon bg-info bg-opacity-10 text-info"><i class="icon-bullseye"></i></span>
            </div>
        </div>
    </div>
</div>

{{-- Main Chart + Health Score & Insights --}}
<div class="row g-3 mb-3">
    <div class="col-12 col-xl-8">
        <div class="card anl-card h-100">
            <div class="card-header">
                <h5 class="card-title"><i class="icon-chart-area text-primary"></i>{{ trans('lavero-admin-analytics::analytics.visits_dynamics') }}</h5>
                <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3 small">
                    @foreach($lineSeries as $ls)
                        <span class="text-nowrap"><span class="anl-legend-dot" style="background:{{ $ls['color'] }}"></span>{{ $ls['name'] }}</span>
                    @endforeach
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

                <div class="anl-chart-wrap" data-anl-chart="line" data-chart='@json($mainChartCfg)'></div>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-4">
        <div class="card anl-card h-100">
            <div class="card-header">
                <h5 class="card-title"><i class="icon-heartbeat me-2 text-success"></i>{{ trans('lavero-admin-analytics::analytics.site_health') }}</h5>
                <a href="{{ route('analytics.compare') }}" class="btn btn-xs btn-outline-secondary">{{ trans('lavero-admin-analytics::analytics.menu_compare') }} &rarr;</a>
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
                        <span class="anl-health-value" style="color: {{ $healthColor }};">{{ $health['score'] }}</span>
                    </div>
                    <div class="min-w-0">
                        <div class="fw-semibold fs-6">{{ trans('lavero-admin-analytics::analytics.health_grade_' . $health['grade']) }}</div>
                        <div class="small text-muted">{{ trans('lavero-admin-analytics::analytics.health_desc') }}</div>
                    </div>
                </div>

                <h6 class="small text-uppercase text-muted fw-semibold mb-2">{{ trans('lavero-admin-analytics::analytics.insights_title') }}</h6>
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

{{-- Channels & Devices --}}
<div class="row g-3 mb-3">
    <div class="col-12 col-lg-7">
        <div class="card anl-card h-100">
            <div class="card-header">
                <h5 class="card-title"><i class="icon-compass me-2 text-primary"></i>{{ trans('lavero-admin-analytics::analytics.traffic_channels') }}</h5>
                <a href="{{ route('analytics.audience') }}" class="btn btn-xs btn-outline-secondary">{{ trans('lavero-admin-analytics::analytics.view_all') }} &rarr;</a>
            </div>
            <div class="card-body">
                <div data-anl-chart="bars" data-chart='@json($channelsCfg)'></div>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card anl-card h-100">
            <div class="card-header">
                <h5 class="card-title"><i class="icon-desktop me-2 text-primary"></i>{{ trans('lavero-admin-analytics::analytics.devices') }}</h5>
                <a href="{{ route('analytics.audience', ['tab' => 'devices']) }}" class="btn btn-xs btn-outline-secondary">{{ trans('lavero-admin-analytics::analytics.view_all') }} &rarr;</a>
            </div>
            <div class="card-body d-flex align-items-center justify-content-center">
                <div class="w-100" data-anl-chart="donut" data-chart='@json($devicesCfg)'></div>
            </div>
        </div>
    </div>
</div>

{{-- Top Pages Table --}}
<div class="card anl-card">
    <div class="card-header">
        <h5 class="card-title"><i class="icon-file-alt me-2 text-primary"></i>{{ trans('lavero-admin-analytics::analytics.top_pages') }}</h5>
        <a href="{{ route('analytics.content') }}" class="btn btn-xs btn-outline-primary">{{ trans('lavero-admin-analytics::analytics.menu_content') }} &rarr;</a>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 anl-table">
                <thead>
                <tr>
                    <th>{{ trans('lavero-admin-analytics::analytics.page_path') }}</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.kpi_pageviews') }}</th>
                    <th class="text-end"><span class="anl-legend-dot anl-dot-ym"></span>YM</th>
                    <th class="text-end"><span class="anl-legend-dot anl-dot-ga"></span>GA4</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.kpi_bounce_rate') }}</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.kpi_duration') }}</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.kpi_conversions') }}</th>
                </tr>
                </thead>
                <tbody>
                @forelse($data['top_pages'] as $page)
                    <tr>
                        <td>
                            <a href="{{ route('analytics.content.page', ['path' => $page['path'], 'preset' => $data['period']['days']]) }}" class="text-decoration-none fw-medium">
                                {{ $page['page_title'] ?: $page['path'] }}
                            </a>
                            <div class="small text-muted"><code>{{ $page['path'] }}</code></div>
                        </td>
                        <td class="text-end fw-semibold">{{ number_format((int) $page['pageviews']) }}</td>
                        <td class="text-end text-muted">{{ number_format((int) $page['ym_pageviews']) }}</td>
                        <td class="text-end text-muted">{{ number_format((int) $page['ga_pageviews']) }}</td>
                        <td class="text-end">
                            <span class="badge {{ $page['bounce_rate'] >= $highBounceThreshold ? 'anl-badge-down' : 'anl-badge-neutral' }}">
                                {{ number_format((float) $page['bounce_rate'], 1) }}%
                            </span>
                        </td>
                        <td class="text-end text-muted">{{ $fmtDuration((float) $page['avg_duration']) }}</td>
                        <td class="text-end fw-semibold">{{ number_format((int) $page['conversions']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">{{ trans('lavero-admin-analytics::analytics.no_data_period') }}</td>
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

    @if($googleConfigured)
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
