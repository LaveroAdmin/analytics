@include('lavero-admin-analytics::partials.styles')
@include('lavero-admin-analytics::partials.nav', ['active' => 'compare'])

@php
    use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
    use LaveroAdmin\Admin\Analytics\Support\AnalyticsUi;

    $ymCounterId = AnalyticsUi::yandexCounterId();
    $discThreshold = (float) AnalyticsSetting::getInt('discrepancy_threshold', 20);

    $chartCfg = [
        'labels'        => $data['series']['labels'],
        'defaultMetric' => 'visits',
        'height'        => 280,
        'emptyText'     => trans('lavero-admin-analytics::analytics.no_data_period'),
        'annotations'   => $data['annotations'],
        'metrics'       => [
            'visits' => [
                ['name' => trans('lavero-admin-analytics::analytics.yandex_settings'), 'color' => '#FC3F1D', 'data' => $data['series']['yandex'], 'fill' => true, 'fillOpacity' => 0.12],
                ['name' => trans('lavero-admin-analytics::analytics.google_settings'), 'color' => '#4285F4', 'data' => $data['series']['google'], 'fill' => true, 'fillOpacity' => 0.12],
                ['name' => trans('lavero-admin-analytics::analytics.mode_combined'), 'color' => '#10B981', 'data' => $data['series']['combined'], 'dashed' => true, 'width' => 1.8],
            ],
            'users' => [
                ['name' => trans('lavero-admin-analytics::analytics.yandex_settings'), 'color' => '#FC3F1D', 'data' => $data['series']['yandex_users'] ?? [], 'fill' => true, 'fillOpacity' => 0.12],
                ['name' => trans('lavero-admin-analytics::analytics.google_settings'), 'color' => '#4285F4', 'data' => $data['series']['google_users'] ?? [], 'fill' => true, 'fillOpacity' => 0.12],
                ['name' => trans('lavero-admin-analytics::analytics.mode_combined'), 'color' => '#10B981', 'data' => $data['series']['combined_users'] ?? [], 'dashed' => true, 'width' => 1.8],
            ],
            'pageviews' => [
                ['name' => trans('lavero-admin-analytics::analytics.yandex_settings'), 'color' => '#FC3F1D', 'data' => $data['series']['yandex_pv'] ?? [], 'fill' => true, 'fillOpacity' => 0.12],
                ['name' => trans('lavero-admin-analytics::analytics.google_settings'), 'color' => '#4285F4', 'data' => $data['series']['google_pv'] ?? [], 'fill' => true, 'fillOpacity' => 0.12],
                ['name' => trans('lavero-admin-analytics::analytics.mode_combined'), 'color' => '#10B981', 'data' => $data['series']['combined_pv'] ?? [], 'dashed' => true, 'width' => 1.8],
            ],
        ],
    ];

    $channelsCfg = [
        'compare'   => true,
        'emptyText' => trans('lavero-admin-analytics::analytics.no_data_period'),
        'items'     => array_map(static fn ($c) => [
            'label' => $c['label'],
            'ym'    => $c['ym_visits'],
            'ga'    => $c['ga_visits'],
        ], array_slice($data['channels'], 0, 8)),
    ];

    $devicesCfg = [
        'compare'   => true,
        'emptyText' => trans('lavero-admin-analytics::analytics.no_data_period'),
        'items'     => array_map(static fn ($d) => [
            'label' => $d['label'],
            'ym'    => $d['ym_visits'],
            'ga'    => $d['ga_visits'],
        ], $data['devices']),
    ];

    $fmtVal = static function (float $val, string $format): string {
        return match ($format) {
            'percent'  => AnalyticsUi::formatPercent($val, 1),
            'duration' => AnalyticsUi::formatDuration($val),
            'float'    => AnalyticsUi::formatFloat($val, 2),
            'currency' => AnalyticsUi::formatFloat($val, 2),
            default    => AnalyticsUi::formatInt($val),
        };
    };
@endphp

<div class="anl-hub">
    @include('lavero-admin-analytics::partials.toolbar', [
        'period'    => $data['period'],
        'mode'      => 'compare',
        'strategy'  => $data['strategy'],
        'showModes' => false,
        'exportUrl' => route('analytics.compare.export', request()->all()),
    ])

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
            <div class="anl-kpi">
                <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.coverage_both') }}</div>
                <div class="anl-kpi__value text-success">{{ AnalyticsUi::formatInt($data['coverage']['both']) }}</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="anl-kpi">
                <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.coverage_only_ym') }}</div>
                <div class="anl-kpi__value" style="color:#FC3F1D;">{{ AnalyticsUi::formatInt($data['coverage']['only_yandex']) }}</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="anl-kpi">
                <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.coverage_only_ga') }}</div>
                <div class="anl-kpi__value" style="color:#4285F4;">{{ AnalyticsUi::formatInt($data['coverage']['only_google']) }}</div>
            </div>
        </div>
    </div>

    <div class="card anl-card anl-chart-card mb-3">
        <div class="card-header">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="anl-card-head-title"><i class="icon-balance-scale text-primary"></i>{{ trans('lavero-admin-analytics::analytics.compare_chart_title') }}</span>
                <div class="anl-metric-pills" role="group">
                    <button type="button" class="active" data-anl-chart-metric="visits">{{ trans('lavero-admin-analytics::analytics.kpi_visits') }}</button>
                    <button type="button" data-anl-chart-metric="users">{{ trans('lavero-admin-analytics::analytics.kpi_users') }}</button>
                    <button type="button" data-anl-chart-metric="pageviews">{{ trans('lavero-admin-analytics::analytics.kpi_pageviews') }}</button>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-3 small" data-anl-chart-legend></div>
        </div>
        <div class="card-body">
            <div class="anl-chart-wrap" data-anl-chart="line" data-chart='@json($chartCfg)'></div>
        </div>
    </div>

    <div class="card anl-card mb-3">
        <div class="card-header">
            <span class="anl-card-head-title">{{ trans('lavero-admin-analytics::analytics.compare_matrix_title') }}</span>
            <span class="badge anl-badge-neutral">{{ trans('lavero-admin-analytics::analytics.strategy_label') }}: {{ trans('lavero-admin-analytics::analytics.strategy_' . $data['strategy']) }}</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 anl-table">
                    <thead>
                    <tr>
                        <th data-anl-sort="text">{{ trans('lavero-admin-analytics::analytics.metric') }}</th>
                        <th style="min-width:120px;">{{ trans('lavero-admin-analytics::analytics.provider_share') }}</th>
                        <th class="text-end text-nowrap" data-anl-sort="num"><span class="anl-legend-dot anl-dot-ym"></span>YM</th>
                        <th class="text-end text-nowrap" data-anl-sort="num"><span class="anl-legend-dot anl-dot-ga"></span>GA4</th>
                        <th class="text-end text-nowrap" data-anl-sort="num"><span class="anl-legend-dot anl-dot-comb"></span>{{ trans('lavero-admin-analytics::analytics.mode_combined') }}</th>
                        <th class="text-end text-nowrap" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.diff_ym_ga') }}</th>
                        <th class="text-end text-nowrap" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.discrepancy') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($data['matrix'] as $row)
                        @php
                            $sumPair = max(0.0, (float) $row['yandex']) + max(0.0, (float) $row['google']);
                            $ymPct = $sumPair > 0 ? round((max(0.0, (float) $row['yandex']) / $sumPair) * 100, 1) : 50;
                            $gaPct = $sumPair > 0 ? round(100 - $ymPct, 1) : 50;
                        @endphp
                        <tr>
                            <td class="fw-medium">{{ trans('lavero-admin-analytics::analytics.kpi_' . $row['metric']) }}</td>
                            <td>
                                <div class="anl-provider-bar" title="YM {{ $ymPct }}% / GA4 {{ $gaPct }}%">
                                    <span style="width:{{ $sumPair > 0 ? $ymPct : 0 }}%;background:#FC3F1D;"></span>
                                    <span style="width:{{ $sumPair > 0 ? $gaPct : 0 }}%;background:#4285F4;"></span>
                                </div>
                            </td>
                            <td class="text-end text-nowrap tabular-nums" data-anl-val="{{ (float) $row['yandex'] }}">{{ $fmtVal($row['yandex'], $row['format']) }}</td>
                            <td class="text-end text-nowrap tabular-nums" data-anl-val="{{ (float) $row['google'] }}">{{ $fmtVal($row['google'], $row['format']) }}</td>
                            <td class="text-end fw-bold text-nowrap tabular-nums" data-anl-val="{{ (float) $row['combined'] }}">{{ $fmtVal($row['combined'], $row['format']) }}</td>
                            <td class="text-end text-muted text-nowrap tabular-nums" data-anl-val="{{ (float) $row['diff'] }}">{{ $row['diff'] > 0 ? '+' : '' }}{{ $fmtVal($row['diff'], $row['format']) }}</td>
                            <td class="text-end text-nowrap tabular-nums" data-anl-val="{{ (float) $row['discrepancy'] }}">
                                <span class="badge {{ $row['discrepancy'] >= $discThreshold ? 'anl-badge-down' : ($row['discrepancy'] >= 10 ? 'anl-badge-warn' : 'anl-badge-up') }}">
                                    {{ AnalyticsUi::formatPercent($row['discrepancy']) }}
                                </span>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-7">
            <div class="card anl-card h-100">
                <div class="card-header">
                    <span class="anl-card-head-title">{{ trans('lavero-admin-analytics::analytics.traffic_channels') }} (YM vs GA4)</span>
                </div>
                <div class="card-body">
                    <div data-anl-chart="bars" data-chart='@json($channelsCfg)'></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-5">
            <div class="card anl-card h-100">
                <div class="card-header">
                    <span class="anl-card-head-title">{{ trans('lavero-admin-analytics::analytics.devices') }} (YM vs GA4)</span>
                </div>
                <div class="card-body">
                    <div data-anl-chart="bars" data-chart='@json($devicesCfg)'></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card anl-card">
        <div class="card-header">
            <span class="anl-card-head-title">{{ trans('lavero-admin-analytics::analytics.page_discrepancies_title') }}</span>
            <div class="d-flex align-items-center gap-2">
                <input type="search" class="form-control form-control-sm anl-table-search" data-anl-table-filter="#anl-tbl-discrepancy" placeholder="{{ trans('lavero-admin-analytics::analytics.search_table_placeholder') }}">
                <span class="badge anl-badge-neutral tabular-nums" data-anl-table-count="#anl-tbl-discrepancy">{{ count($data['page_discrepancy']) }}</span>
            </div>
        </div>
        <div class="card-body p-0">
            @if(empty($data['page_discrepancy']))
                {!! AnalyticsUi::emptyState('icon-balance-scale', trans('lavero-admin-analytics::analytics.no_data_period')) !!}
            @else
                <div class="table-responsive">
                    <table class="table table-hover mb-0 anl-table" id="anl-tbl-discrepancy">
                        <thead>
                        <tr>
                            <th data-anl-sort="text">{{ trans('lavero-admin-analytics::analytics.page_path') }}</th>
                            <th class="text-end" data-anl-sort="num">YM</th>
                            <th class="text-end" data-anl-sort="num">GA4</th>
                            <th class="text-end" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.discrepancy') }}</th>
                            <th class="text-end">{{ trans('lavero-admin-analytics::analytics.status') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($data['page_discrepancy'] as $row)
                            <tr>
                                <td class="anl-url-cell">
                                    <a href="{{ route('analytics.content.page', ['path' => $row['path'], 'preset' => $data['period']['days']]) }}" class="text-decoration-none">
                                        <code class="la-code">{{ $row['path'] }}</code>
                                    </a>
                                    {!! AnalyticsUi::pageToolLinks((string) $row['path'], $ymCounterId) !!}
                                </td>
                                <td class="text-end tabular-nums" data-anl-val="{{ (int) $row['ym_pageviews'] }}">{{ AnalyticsUi::formatInt($row['ym_pageviews']) }}</td>
                                <td class="text-end tabular-nums" data-anl-val="{{ (int) $row['ga_pageviews'] }}">{{ AnalyticsUi::formatInt($row['ga_pageviews']) }}</td>
                                <td class="text-end tabular-nums" data-anl-val="{{ (float) $row['discrepancy'] }}">{{ AnalyticsUi::formatPercent($row['discrepancy']) }}</td>
                                <td class="text-end">
                                    @if($row['ym_pageviews'] > 0 && $row['ga_pageviews'] === 0)
                                        <span class="badge anl-badge-ym">{{ trans('lavero-admin-analytics::analytics.only_ym') }}</span>
                                    @elseif($row['ga_pageviews'] > 0 && $row['ym_pageviews'] === 0)
                                        <span class="badge anl-badge-ga">{{ trans('lavero-admin-analytics::analytics.only_ga') }}</span>
                                    @elseif($row['discrepancy'] >= $discThreshold)
                                        <span class="badge anl-badge-warn">{{ trans('lavero-admin-analytics::analytics.high_gap') }}</span>
                                    @else
                                        <span class="badge anl-badge-up">{{ trans('lavero-admin-analytics::analytics.status_ok') }}</span>
                                    @endif
                                </td>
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
