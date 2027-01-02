@include('lavero-admin-analytics::partials.styles')
@include('lavero-admin-analytics::partials.nav', ['active' => 'goals'])

@php
    use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
    use LaveroAdmin\Admin\Analytics\Support\AnalyticsUi;

    $ymEnabled = AnalyticsSetting::isProviderEnabled('yandex');
    $gaEnabled = AnalyticsSetting::isProviderEnabled('google');
    $bothEnabled = $ymEnabled && $gaEnabled;
    $currency = AnalyticsSetting::getValue('currency', 'RUB');
    $discThreshold = (float) AnalyticsSetting::getInt('discrepancy_threshold', 20);
    $goalsChartItems = array_map(static fn ($g) => [
        'label' => $g['name'],
        'value' => (int) $g['combined'],
        'ym'    => (int) $g['yandex'],
        'ga'    => (int) $g['google'],
    ], array_slice(array_filter($report['goals'], static fn ($g) => ($g['combined'] > 0 || $g['yandex'] > 0 || $g['google'] > 0)), 0, 8));

    $goalsBarCfg = [
        'compare'   => $report['mode'] === 'compare',
        'emptyText' => trans('lavero-admin-analytics::analytics.no_goals_yet'),
        'items'     => array_values($goalsChartItems),
    ];

    $maxGoalCr = 0.01;
    foreach ($report['goals'] as $g) {
        if ((float) ($g['conversion_rate'] ?? 0) > $maxGoalCr) {
            $maxGoalCr = (float) $g['conversion_rate'];
        }
    }
@endphp

<div class="anl-hub">
    @include('lavero-admin-analytics::partials.toolbar', [
        'period'       => $report['period'],
        'mode'         => $report['mode'],
        'strategy'     => $report['strategy'],
        'showStrategy' => false,
    ])

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
            <div class="anl-kpi">
                <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.kpi_conversions') }}</div>
                <div class="anl-kpi__value">{{ AnalyticsUi::formatInt($report['total_conversions']) }}</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="anl-kpi">
                <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.overall_cr') }}</div>
                <div class="anl-kpi__value text-success">{{ AnalyticsUi::formatPercent($report['overall_cr'], 2) }}</div>
                <div class="anl-kpi__meta">{{ trans('lavero-admin-analytics::analytics.kpi_visits') }}: {{ AnalyticsUi::formatInt($report['total_visits']) }}</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="anl-kpi">
                <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.kpi_revenue') }}</div>
                <div class="anl-kpi__value">{{ AnalyticsUi::formatFloat($report['total_revenue'], 2) }} {{ $currency }}</div>
            </div>
        </div>
    </div>

    @if(!empty($goalsChartItems))
        <div class="card anl-card mb-3">
            <div class="card-header">
                <span class="anl-card-head-title"><i class="icon-chart-bar text-primary"></i>{{ trans($bothEnabled ? 'lavero-admin-analytics::analytics.top_goals_chart' : 'lavero-admin-analytics::analytics.top_goals_chart_single') }}</span>
            </div>
            <div class="card-body">
                <div data-anl-chart="bars" data-chart='@json($goalsBarCfg)'></div>
            </div>
        </div>
    @endif

    <div class="card anl-card mb-3">
        <div class="card-header">
            <span class="anl-card-head-title"><i class="icon-bullseye text-primary"></i>{{ trans('lavero-admin-analytics::analytics.goals_performance') }}</span>
            <div class="d-flex align-items-center gap-2">
                @if(count($report['goals']) > 5)
                    <input type="search" class="form-control form-control-sm anl-table-search" data-anl-table-filter="#anl-tbl-goals" placeholder="{{ trans('lavero-admin-analytics::analytics.search_table_placeholder') }}">
                @endif
                <span class="badge anl-badge-neutral tabular-nums" data-anl-table-count="#anl-tbl-goals">{{ count($report['goals']) }}</span>
            </div>
        </div>
        <div class="card-body p-0">
            @if(empty($report['goals']))
                {!! AnalyticsUi::emptyState('icon-bullseye', trans($ymEnabled ? 'lavero-admin-analytics::analytics.no_goals_yet' : 'lavero-admin-analytics::analytics.no_goals_yet_single')) !!}
            @else
                <div class="table-responsive">
                    <table class="table table-hover mb-0 anl-table" id="anl-tbl-goals">
                        <thead>
                        <tr>
                            <th data-anl-sort="text">{{ trans('lavero-admin-analytics::analytics.goal_name') }}</th>
                            <th class="text-end" data-anl-sort="num">{{ trans($bothEnabled ? 'lavero-admin-analytics::analytics.mode_combined' : 'lavero-admin-analytics::analytics.kpi_conversions') }}</th>
                            @if($bothEnabled)
                                <th class="text-end" data-anl-sort="num"><span class="anl-legend-dot anl-dot-ym"></span>YM</th>
                                <th class="text-end" data-anl-sort="num"><span class="anl-legend-dot anl-dot-ga"></span>GA4</th>
                            @endif
                            <th class="text-end" data-anl-sort="num" style="min-width:110px;">CR</th>
                            <th class="text-end" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.kpi_revenue') }}</th>
                            @if($bothEnabled)
                                <th class="text-end" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.discrepancy') }}</th>
                            @endif
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($report['goals'] as $g)
                            @php $cr = (float) ($g['conversion_rate'] ?? 0); @endphp
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $g['name'] }}</div>
                                    <div class="small text-muted">
                                        <code class="la-code">{{ $g['slug'] }}</code>
                                        @if($ymEnabled && $g['yandex_goal_id']) · YM: {{ $g['yandex_goal_id'] }} @endif
                                        @if($gaEnabled && $g['ga4_event_name']) · GA4: {{ $g['ga4_event_name'] }} @endif
                                    </div>
                                </td>
                                <td class="text-end fw-bold tabular-nums" data-anl-val="{{ (int) $g['combined'] }}">{{ AnalyticsUi::formatInt($g['combined']) }}</td>
                                @if($bothEnabled)
                                    <td class="text-end text-muted tabular-nums" data-anl-val="{{ (int) $g['yandex'] }}">{{ AnalyticsUi::formatInt($g['yandex']) }}</td>
                                    <td class="text-end text-muted tabular-nums" data-anl-val="{{ (int) $g['google'] }}">{{ AnalyticsUi::formatInt($g['google']) }}</td>
                                @endif
                                <td class="text-end tabular-nums" data-anl-val="{{ $cr }}">
                                    <div class="mb-1">{{ AnalyticsUi::formatPercent($cr, 2) }}</div>
                                    {!! AnalyticsUi::barTrack(($cr / $maxGoalCr) * 100, '#10B981') !!}
                                </td>
                                <td class="text-end tabular-nums" data-anl-val="{{ (float) $g['revenue'] }}">{{ AnalyticsUi::formatFloat($g['revenue'], 2) }}</td>
                                @if($bothEnabled)
                                    <td class="text-end tabular-nums" data-anl-val="{{ (float) $g['discrepancy'] }}">
                                        @if($g['yandex'] > 0 && $g['google'] > 0)
                                            <span class="badge {{ $g['discrepancy'] >= $discThreshold ? 'anl-badge-warn' : 'anl-badge-neutral' }}">
                                                {{ AnalyticsUi::formatPercent($g['discrepancy']) }}
                                            </span>
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    </td>
                                @endif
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
