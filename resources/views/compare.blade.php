@include('lavero-admin-analytics::partials.styles')
@include('lavero-admin-analytics::partials.toolbar', [
    'period'    => $data['period'],
    'mode'      => 'compare',
    'strategy'  => $data['strategy'],
    'showModes' => false,
    'exportUrl' => route('analytics.compare.export', request()->all()),
])

@php
    $chartCfg = [
        'labels'      => $data['series']['labels'],
        'height'      => 280,
        'emptyText'   => trans('lavero-admin-analytics::analytics.no_data_period'),
        'annotations' => $data['annotations'],
        'series'      => [
            ['name' => 'Yandex Metrika', 'color' => '#FC3F1D', 'data' => $data['series']['yandex'], 'fill' => true, 'fillOpacity' => 0.08],
            ['name' => 'Google Analytics 4', 'color' => '#4285F4', 'data' => $data['series']['google'], 'fill' => true, 'fillOpacity' => 0.08],
            ['name' => trans('lavero-admin-analytics::analytics.mode_combined'), 'color' => '#10B981', 'data' => $data['series']['combined'], 'dashed' => true, 'width' => 1.8],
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
            'percent'  => number_format($val, 1) . '%',
            'duration' => sprintf('%d:%02d', intdiv((int) round($val), 60), ((int) round($val)) % 60),
            'float'    => number_format($val, 2),
            'currency' => number_format($val, 2),
            default    => number_format((int) round($val)),
        };
    };
@endphp

<div class="row g-3 mb-3">
    <div class="col-12 col-md-4">
        <div class="card anl-kpi-card h-100">
            <div class="card-body d-flex align-items-center justify-content-between gap-2">
                <div class="min-w-0">
                    <div class="text-muted small mb-1">{{ trans('lavero-admin-analytics::analytics.coverage_both') }}</div>
                    <div class="fs-3 fw-bold text-success">{{ number_format((int) $data['coverage']['both']) }}</div>
                </div>
                <span class="anl-kpi-icon bg-success bg-opacity-10 text-success"><i class="icon-check-double"></i></span>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card anl-kpi-card h-100">
            <div class="card-body d-flex align-items-center justify-content-between gap-2">
                <div class="min-w-0">
                    <div class="text-muted small mb-1">{{ trans('lavero-admin-analytics::analytics.coverage_only_ym') }}</div>
                    <div class="fs-3 fw-bold" style="color:#FC3F1D;">{{ number_format((int) $data['coverage']['only_yandex']) }}</div>
                </div>
                <span class="anl-kpi-icon" style="background:rgba(252,63,29,0.12);color:#FC3F1D;"><i class="icon-exclamation-circle"></i></span>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card anl-kpi-card h-100">
            <div class="card-body d-flex align-items-center justify-content-between gap-2">
                <div class="min-w-0">
                    <div class="text-muted small mb-1">{{ trans('lavero-admin-analytics::analytics.coverage_only_ga') }}</div>
                    <div class="fs-3 fw-bold" style="color:#4285F4;">{{ number_format((int) $data['coverage']['only_google']) }}</div>
                </div>
                <span class="anl-kpi-icon" style="background:rgba(66,133,244,0.12);color:#4285F4;"><i class="icon-exclamation-circle"></i></span>
            </div>
        </div>
    </div>
</div>

<div class="card anl-card mb-3">
    <div class="card-header">
        <h5 class="card-title"><i class="icon-balance-scale text-primary"></i>{{ trans('lavero-admin-analytics::analytics.compare_chart_title') }}</h5>
        <div class="d-flex flex-wrap gap-2 gap-md-3 small">
            <span class="text-nowrap"><span class="anl-legend-dot anl-dot-ym"></span>Yandex Metrika</span>
            <span class="text-nowrap"><span class="anl-legend-dot anl-dot-ga"></span>Google Analytics 4</span>
            <span class="text-nowrap"><span class="anl-legend-dot anl-dot-comb"></span>{{ trans('lavero-admin-analytics::analytics.mode_combined') }}</span>
        </div>
    </div>
    <div class="card-body">
        <div class="anl-chart-wrap" data-anl-chart="line" data-chart='@json($chartCfg)'></div>
    </div>
</div>

<div class="card anl-card mb-3">
    <div class="card-header">
        <h5 class="card-title">{{ trans('lavero-admin-analytics::analytics.compare_matrix_title') }}</h5>
        <span class="badge bg-light text-muted border">{{ trans('lavero-admin-analytics::analytics.strategy_label') }}: {{ trans('lavero-admin-analytics::analytics.strategy_' . $data['strategy']) }}</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 anl-table">
                <thead>
                <tr>
                    <th>{{ trans('lavero-admin-analytics::analytics.metric') }}</th>
                    <th class="text-end"><span class="anl-legend-dot anl-dot-ym"></span>Yandex Metrika</th>
                    <th class="text-end"><span class="anl-legend-dot anl-dot-ga"></span>Google Analytics 4</th>
                    <th class="text-end"><span class="anl-legend-dot anl-dot-comb"></span>{{ trans('lavero-admin-analytics::analytics.mode_combined') }}</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.diff_ym_ga') }}</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.discrepancy') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($data['matrix'] as $row)
                    <tr>
                        <td class="fw-medium">{{ trans('lavero-admin-analytics::analytics.kpi_' . $row['metric']) }}</td>
                        <td class="text-end">{{ $fmtVal($row['yandex'], $row['format']) }}</td>
                        <td class="text-end">{{ $fmtVal($row['google'], $row['format']) }}</td>
                        <td class="text-end fw-bold">{{ $fmtVal($row['combined'], $row['format']) }}</td>
                        <td class="text-end text-muted">{{ $row['diff'] > 0 ? '+' : '' }}{{ $fmtVal($row['diff'], $row['format']) }}</td>
                        <td class="text-end">
                            <span class="badge {{ $row['discrepancy'] >= 25 ? 'bg-danger bg-opacity-10 text-danger' : ($row['discrepancy'] >= 10 ? 'bg-warning bg-opacity-25 text-dark' : 'bg-success bg-opacity-10 text-success') }}">
                                {{ number_format((float) $row['discrepancy'], 1) }}%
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
                <h5 class="card-title">{{ trans('lavero-admin-analytics::analytics.traffic_channels') }} (YM vs GA4)</h5>
            </div>
            <div class="card-body">
                <div data-anl-chart="bars" data-chart='@json($channelsCfg)'></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-5">
        <div class="card anl-card h-100">
            <div class="card-header">
                <h5 class="card-title">{{ trans('lavero-admin-analytics::analytics.devices') }} (YM vs GA4)</h5>
            </div>
            <div class="card-body">
                <div data-anl-chart="bars" data-chart='@json($devicesCfg)'></div>
            </div>
        </div>
    </div>
</div>

<div class="card anl-card">
    <div class="card-header">
        <h5 class="card-title">{{ trans('lavero-admin-analytics::analytics.page_discrepancies_title') }}</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 anl-table">
                <thead>
                <tr>
                    <th>{{ trans('lavero-admin-analytics::analytics.page_path') }}</th>
                    <th class="text-end">YM</th>
                    <th class="text-end">GA4</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.discrepancy') }}</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.status') }}</th>
                </tr>
                </thead>
                <tbody>
                @forelse($data['page_discrepancy'] as $row)
                    <tr>
                        <td>
                            <a href="{{ route('analytics.content.page', ['path' => $row['path'], 'preset' => $data['period']['days']]) }}" class="text-decoration-none">
                                <code>{{ $row['path'] }}</code>
                            </a>
                        </td>
                        <td class="text-end">{{ number_format((int) $row['ym_pageviews']) }}</td>
                        <td class="text-end">{{ number_format((int) $row['ga_pageviews']) }}</td>
                        <td class="text-end">{{ number_format((float) $row['discrepancy'], 1) }}%</td>
                        <td class="text-end">
                            @if($row['ym_pageviews'] > 0 && $row['ga_pageviews'] === 0)
                                <span class="badge anl-badge-ym">{{ trans('lavero-admin-analytics::analytics.only_ym') }}</span>
                            @elseif($row['ga_pageviews'] > 0 && $row['ym_pageviews'] === 0)
                                <span class="badge anl-badge-ga">{{ trans('lavero-admin-analytics::analytics.only_ga') }}</span>
                            @elseif($row['discrepancy'] >= 25)
                                <span class="badge bg-warning text-dark">{{ trans('lavero-admin-analytics::analytics.high_gap') }}</span>
                            @else
                                <span class="badge bg-success bg-opacity-10 text-success">OK</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">{{ trans('lavero-admin-analytics::analytics.no_data_period') }}</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@include('lavero-admin-analytics::partials.charts-script')
