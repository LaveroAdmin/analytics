<div class="card mb-3" style="border-radius:10px;">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h5 class="card-title mb-0" style="float:none;">
            <i class="icon-chart-line text-success me-2"></i>{{ trans('lavero-admin-analytics::analytics.widget_title', ['days' => $data['period']['days']]) }}
        </h5>
        <a href="{{ route('analytics.overview') }}" class="btn btn-xs btn-outline-primary text-nowrap">
            {{ trans('lavero-admin-analytics::analytics.open_analytics') }} &rarr;
        </a>
    </div>
    <div class="card-body">
        <div class="row g-3 text-center">
            <div class="col-6 col-md-3">
                <div class="text-muted small mb-1">{{ trans('lavero-admin-analytics::analytics.kpi_visits') }}</div>
                <div class="fw-bold fs-4">{{ number_format((int) $data['kpis']['visits']) }}</div>
                <div class="small {{ ($data['deltas']['visits']['direction'] ?? 'flat') === 'up' ? 'text-success' : (($data['deltas']['visits']['direction'] ?? 'flat') === 'down' ? 'text-danger' : 'text-muted') }}">
                    {{ ($data['deltas']['visits']['pct'] ?? 0) > 0 ? '+' : '' }}{{ $data['deltas']['visits']['pct'] ?? 0 }}%
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted small mb-1">{{ trans('lavero-admin-analytics::analytics.kpi_pageviews') }}</div>
                <div class="fw-bold fs-4">{{ number_format((int) $data['kpis']['pageviews']) }}</div>
                <div class="small text-muted">
                    YM {{ number_format((int) $data['yandex']['pageviews']) }} / GA {{ number_format((int) $data['google']['pageviews']) }}
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted small mb-1">{{ trans('lavero-admin-analytics::analytics.kpi_bounce_rate') }}</div>
                <div class="fw-bold fs-4">{{ number_format((float) $data['kpis']['bounce_rate'], 1) }}%</div>
                <div class="small text-muted">{{ trans('lavero-admin-analytics::analytics.site_health') }}: {{ $data['health']['score'] }}/100</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted small mb-1">{{ trans('lavero-admin-analytics::analytics.kpi_conversions') }}</div>
                <div class="fw-bold fs-4">{{ number_format((int) $data['kpis']['conversions']) }}</div>
                <div class="small text-muted">CR {{ number_format((float) $data['kpis']['conversion_rate'], 2) }}%</div>
            </div>
        </div>
    </div>
</div>
