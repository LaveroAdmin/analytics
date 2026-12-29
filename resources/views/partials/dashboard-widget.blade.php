@php
    use LaveroAdmin\Admin\Analytics\Support\AnalyticsUi;
    $spark = $data['series']['combined_visits'] ?? [];
@endphp

<style>
    .anl-home-widget {
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 12px;
        transition: border-color 0.15s ease;
    }
    .anl-home-widget:hover {
        border-color: #84cc16;
    }
    .anl-home-widget .anl-delta {
        display: inline-flex;
        align-items: center;
        gap: 0.18rem;
        font-size: 0.72rem;
        font-weight: 600;
        padding: 0.12rem 0.42rem;
        border-radius: 6px;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }
    .anl-home-widget .anl-delta--good { background: #ecfdf5; color: #047857; }
    .anl-home-widget .anl-delta--bad { background: #fef2f2; color: #b91c1c; }
    .anl-home-widget .anl-delta--flat { background: #f1f5f9; color: #64748b; }
    [data-bs-theme="dark"] .anl-home-widget .anl-delta--good { background: rgba(16,185,129,0.2); color: #6ee7b7; }
    [data-bs-theme="dark"] .anl-home-widget .anl-delta--bad { background: rgba(239,68,68,0.2); color: #fca5a5; }
    [data-bs-theme="dark"] .anl-home-widget .anl-delta--flat { background: #1e293b; color: #94a3b8; }
</style>

<div class="card mb-4 anl-home-widget">
    <div class="card-body py-3 px-3 px-md-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex flex-wrap align-items-center gap-3 gap-xl-4">
            <div>
                <div class="text-muted small text-uppercase fw-semibold" style="font-size:0.72rem;letter-spacing:0.04em;">
                    <i class="icon-chart-line text-success me-1"></i>{{ trans('lavero-admin-analytics::analytics.widget_title', ['days' => $data['period']['days']]) }}
                </div>
                <div class="d-flex align-items-baseline flex-wrap gap-2 mt-1">
                    <span class="fw-bold fs-4" style="font-variant-numeric:tabular-nums;">{{ AnalyticsUi::formatInt($data['kpis']['visits']) }}</span>
                    <span class="text-muted small">{{ mb_strtolower(trans('lavero-admin-analytics::analytics.kpi_visits')) }}</span>
                    {!! AnalyticsUi::deltaBadge($data['deltas']['visits'] ?? null) !!}
                </div>
            </div>

            <div class="d-flex flex-wrap gap-3 small text-muted" style="font-variant-numeric:tabular-nums;">
                <span>{{ trans('lavero-admin-analytics::analytics.kpi_users') }}: <strong class="text-body">{{ AnalyticsUi::formatInt($data['kpis']['users']) }}</strong></span>
                <span>{{ trans('lavero-admin-analytics::analytics.kpi_pageviews') }}: <strong class="text-body">{{ AnalyticsUi::formatInt($data['kpis']['pageviews']) }}</strong></span>
                <span>{{ trans('lavero-admin-analytics::analytics.kpi_bounce_rate') }}: <strong class="text-body">{{ AnalyticsUi::formatPercent($data['kpis']['bounce_rate']) }}</strong></span>
                <span>{{ trans('lavero-admin-analytics::analytics.kpi_conversions') }}: <strong class="text-body">{{ AnalyticsUi::formatInt($data['kpis']['conversions']) }}</strong></span>
                <span>{{ trans('lavero-admin-analytics::analytics.site_health') }}: <strong class="text-body">{{ (int) ($data['health']['score'] ?? 0) }}/100</strong></span>
            </div>

            @if(!empty($spark))
                <div class="d-none d-md-block">
                    {!! AnalyticsUi::sparklineSvg($spark, 140, 36, '#10B981') !!}
                </div>
            @endif
        </div>

        <a href="{{ route('analytics.overview') }}" class="btn btn-sm btn-outline-secondary text-nowrap">
            {{ trans('lavero-admin-analytics::analytics.open_reports') }} &rarr;
        </a>
    </div>
</div>
