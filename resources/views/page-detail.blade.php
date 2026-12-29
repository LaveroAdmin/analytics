@include('lavero-admin-analytics::partials.styles')
@include('lavero-admin-analytics::partials.toolbar', [
    'period'    => $detail['period'],
    'mode'      => 'compare',
    'strategy'  => $detail['strategy'],
    'showModes' => false,
])

@php
    $chartCfg = [
        'labels'      => $detail['series']['labels'],
        'height'      => 270,
        'emptyText'   => trans('lavero-admin-analytics::analytics.no_data_period'),
        'annotations' => $detail['annotations'],
        'series'      => [
            ['name' => trans('lavero-admin-analytics::analytics.mode_combined'), 'color' => '#10B981', 'data' => $detail['series']['combined'], 'fill' => true, 'fillOpacity' => 0.14],
            ['name' => trans('lavero-admin-analytics::analytics.yandex_settings'), 'color' => '#FC3F1D', 'data' => $detail['series']['yandex'], 'width' => 1.8],
            ['name' => trans('lavero-admin-analytics::analytics.google_settings'), 'color' => '#4285F4', 'data' => $detail['series']['google'], 'width' => 1.8],
        ],
    ];
    $fmtDuration = static fn (float $s): string => sprintf('%d:%02d', intdiv((int) round($s), 60), ((int) round($s)) % 60);
@endphp

<div class="mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex flex-wrap align-items-center gap-2 min-w-0">
        <a href="{{ route('analytics.content', ['preset' => $detail['period']['days']]) }}" class="btn btn-sm btn-outline-secondary text-nowrap">
            &larr; {{ trans('lavero-admin-analytics::analytics.back_to_content') }}
        </a>
        <strong class="text-break">{{ $detail['title'] ?: $detail['path'] }}</strong>
        <code class="text-break">{{ $detail['path'] }}</code>
    </div>
    @if($detail['discrepancy'] > 0)
        @php $discThreshold = (float) \LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting::getInt('discrepancy_threshold', 20); @endphp
        <span class="badge {{ $detail['discrepancy'] >= $discThreshold ? 'anl-badge-warn' : 'anl-badge-neutral' }}">
            {{ trans('lavero-admin-analytics::analytics.discrepancy_badge', ['pct' => $detail['discrepancy']]) }}
        </span>
    @endif
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-xl-3">
        <div class="card anl-kpi-card h-100"><div class="card-body">
            <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.kpi_pageviews') }}</div>
            <div class="fs-3 fw-bold">{{ number_format((int) $detail['combined']['pageviews']) }}</div>
            <div class="small text-muted">YM {{ number_format((int) $detail['yandex']['pageviews']) }} / GA {{ number_format((int) $detail['google']['pageviews']) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card anl-kpi-card h-100"><div class="card-body">
            <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.kpi_visits') }}</div>
            <div class="fs-3 fw-bold">{{ number_format((int) $detail['combined']['visits']) }}</div>
            <div class="small text-muted">YM {{ number_format((int) $detail['yandex']['visits']) }} / GA {{ number_format((int) $detail['google']['visits']) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card anl-kpi-card h-100"><div class="card-body">
            <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.kpi_bounce_rate') }}</div>
            <div class="fs-3 fw-bold">{{ number_format((float) $detail['combined']['bounce_rate'], 1) }}%</div>
            <div class="small text-muted">{{ trans('lavero-admin-analytics::analytics.kpi_duration') }}: {{ $fmtDuration((float) $detail['combined']['avg_duration']) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card anl-kpi-card h-100"><div class="card-body">
            <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.kpi_conversions') }}</div>
            <div class="fs-3 fw-bold">{{ number_format((int) $detail['combined']['conversions']) }}</div>
            <div class="small text-muted">CR {{ number_format((float) $detail['combined']['conversion_rate'], 2) }}%</div>
        </div></div>
    </div>
</div>

<div class="card anl-card">
    <div class="card-header">
        <h5 class="card-title"><i class="icon-chart-line text-primary"></i>{{ trans('lavero-admin-analytics::analytics.page_daily_chart') }}</h5>
        <div class="d-flex flex-wrap gap-2 gap-md-3 small">
            <span class="text-nowrap"><span class="anl-legend-dot anl-dot-comb"></span>{{ trans('lavero-admin-analytics::analytics.mode_combined') }}</span>
            <span class="text-nowrap"><span class="anl-legend-dot anl-dot-ym"></span>YM</span>
            <span class="text-nowrap"><span class="anl-legend-dot anl-dot-ga"></span>GA4</span>
        </div>
    </div>
    <div class="card-body">
        <div class="anl-chart-wrap" data-anl-chart="line" data-chart='@json($chartCfg)'></div>
    </div>
</div>

@include('lavero-admin-analytics::partials.charts-script')
