@include('lavero-admin-analytics::partials.styles')
@include('lavero-admin-analytics::partials.nav', ['active' => 'content'])

@php
    use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
    use LaveroAdmin\Admin\Analytics\Support\AnalyticsUi;

    $ymEnabled = AnalyticsSetting::isProviderEnabled('yandex');
    $gaEnabled = AnalyticsSetting::isProviderEnabled('google');
    $bothEnabled = $ymEnabled && $gaEnabled;
    $ymCounterId = AnalyticsUi::yandexCounterId();
    $discThreshold = (float) AnalyticsSetting::getInt('discrepancy_threshold', 20);
    $fullUrl = AnalyticsUi::resolvePageUrl((string) $detail['path']);

    if ($bothEnabled) {
        $chartSeries = [
            ['name' => trans('lavero-admin-analytics::analytics.mode_combined'), 'color' => '#10B981', 'data' => $detail['series']['combined'], 'fill' => true, 'fillOpacity' => 0.18],
            ['name' => trans('lavero-admin-analytics::analytics.yandex_settings'), 'color' => '#FC3F1D', 'data' => $detail['series']['yandex'], 'width' => 1.8],
            ['name' => trans('lavero-admin-analytics::analytics.google_settings'), 'color' => '#4285F4', 'data' => $detail['series']['google'], 'width' => 1.8],
        ];
    } elseif ($ymEnabled) {
        $chartSeries = [
            ['name' => trans('lavero-admin-analytics::analytics.yandex_settings'), 'color' => '#FC3F1D', 'data' => $detail['series']['yandex'], 'fill' => true, 'fillOpacity' => 0.18],
        ];
    } elseif ($gaEnabled) {
        $chartSeries = [
            ['name' => trans('lavero-admin-analytics::analytics.google_settings'), 'color' => '#4285F4', 'data' => $detail['series']['google'], 'fill' => true, 'fillOpacity' => 0.18],
        ];
    } else {
        $chartSeries = [];
    }

    $chartCfg = [
        'labels'      => $detail['series']['labels'],
        'height'      => 275,
        'emptyText'   => trans('lavero-admin-analytics::analytics.no_data_period'),
        'annotations' => $detail['annotations'],
        'series'      => $chartSeries,
    ];
@endphp

<div class="anl-hub">
    @include('lavero-admin-analytics::partials.toolbar', [
        'period'    => $detail['period'],
        'mode'      => 'compare',
        'strategy'  => $detail['strategy'],
        'showModes' => false,
    ])

    <div class="card anl-card mb-3">
        <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2 min-w-0">
                <a href="{{ route('analytics.content', ['preset' => $detail['period']['days']]) }}" class="btn btn-sm btn-outline-secondary text-nowrap">
                    &larr; {{ trans('lavero-admin-analytics::analytics.back_to_content') }}
                </a>
                <strong class="text-break">{{ $detail['title'] ?: $detail['path'] }}</strong>
                <code class="la-code text-break">{{ $detail['path'] }}</code>
                @if($fullUrl !== '')
                    <a href="{{ $fullUrl }}" target="_blank" rel="noopener noreferrer" class="anl-tool-btn" title="{{ $fullUrl }}">
                        <i class="icon-external-link-alt"></i>
                    </a>
                @endif
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                {!! AnalyticsUi::pageToolLinks((string) $detail['path'], $ymCounterId, true) !!}
                @if($bothEnabled && $detail['discrepancy'] > 0)
                    <span class="badge {{ $detail['discrepancy'] >= $discThreshold ? 'anl-badge-warn' : 'anl-badge-neutral' }}">
                        {{ trans('lavero-admin-analytics::analytics.discrepancy_badge', ['pct' => $detail['discrepancy']]) }}
                    </span>
                @endif
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">
            <div class="anl-kpi">
                <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.kpi_pageviews') }}</div>
                <div class="anl-kpi__value">{{ AnalyticsUi::formatInt($detail['combined']['pageviews']) }}</div>
                @if($bothEnabled)
                    <div class="anl-kpi__meta tabular-nums">
                        <span><span class="anl-legend-dot anl-dot-ym"></span>{{ AnalyticsUi::formatInt($detail['yandex']['pageviews']) }}</span>
                        <span><span class="anl-legend-dot anl-dot-ga"></span>{{ AnalyticsUi::formatInt($detail['google']['pageviews']) }}</span>
                    </div>
                @endif
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="anl-kpi">
                <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.kpi_visits') }}</div>
                <div class="anl-kpi__value">{{ AnalyticsUi::formatInt($detail['combined']['visits']) }}</div>
                @if($bothEnabled)
                    <div class="anl-kpi__meta tabular-nums">
                        <span><span class="anl-legend-dot anl-dot-ym"></span>{{ AnalyticsUi::formatInt($detail['yandex']['visits']) }}</span>
                        <span><span class="anl-legend-dot anl-dot-ga"></span>{{ AnalyticsUi::formatInt($detail['google']['visits']) }}</span>
                    </div>
                @endif
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="anl-kpi">
                <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.kpi_bounce_rate') }}</div>
                <div class="anl-kpi__value">{{ AnalyticsUi::formatPercent($detail['combined']['bounce_rate']) }}</div>
                <div class="anl-kpi__meta">{{ trans('lavero-admin-analytics::analytics.kpi_duration') }}: {{ AnalyticsUi::formatDuration($detail['combined']['avg_duration']) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="anl-kpi">
                <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.kpi_conversions') }}</div>
                <div class="anl-kpi__value">{{ AnalyticsUi::formatInt($detail['combined']['conversions']) }}</div>
                <div class="anl-kpi__meta">CR {{ AnalyticsUi::formatPercent($detail['combined']['conversion_rate'], 2) }}</div>
            </div>
        </div>
    </div>

    <div class="card anl-card anl-chart-card">
        <div class="card-header">
            <span class="anl-card-head-title"><i class="icon-chart-line text-primary"></i>{{ trans($bothEnabled ? 'lavero-admin-analytics::analytics.page_daily_chart' : 'lavero-admin-analytics::analytics.page_daily_chart_single') }}</span>
            <div class="d-flex flex-wrap gap-3 small" data-anl-chart-legend></div>
        </div>
        <div class="card-body">
            <div class="anl-chart-wrap" data-anl-chart="line" data-chart='@json($chartCfg)'></div>
        </div>
    </div>
</div>

@include('lavero-admin-analytics::partials.charts-script')
