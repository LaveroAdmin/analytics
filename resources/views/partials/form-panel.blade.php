<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2">
    <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3 small">
        <span class="fw-semibold text-muted">
            <i class="icon-chart-line me-1 text-success"></i>{{ trans('lavero-admin-analytics::analytics.last_n_days', ['days' => $days]) }}:
        </span>
        <span class="text-nowrap"><strong>{{ number_format((int) $stats['pageviews']) }}</strong> {{ trans('lavero-admin-analytics::analytics.kpi_pageviews') }}</span>
        <span class="text-nowrap"><strong>{{ number_format((int) $stats['visits']) }}</strong> {{ trans('lavero-admin-analytics::analytics.kpi_visits') }}</span>
        <span class="text-nowrap"><strong>{{ number_format((float) $stats['bounce_rate'], 1) }}%</strong> {{ trans('lavero-admin-analytics::analytics.kpi_bounce_rate') }}</span>
        <span class="text-nowrap"><strong>{{ number_format((int) $stats['conversions']) }}</strong> {{ trans('lavero-admin-analytics::analytics.kpi_conversions') }}</span>
        @if(\LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting::hasBothProviders())
            <span class="badge" style="background-color:#FC3F1D;color:#fff;">YM: {{ number_format((int) $stats['ym_pageviews']) }}</span>
            <span class="badge" style="background-color:#4285F4;color:#fff;">GA: {{ number_format((int) $stats['ga_pageviews']) }}</span>
        @endif
    </div>
    <a href="{{ route('analytics.content.page', ['path' => $stats['path'], 'preset' => $days]) }}" class="btn btn-xs btn-outline-primary text-nowrap">
        {{ trans('lavero-admin-analytics::analytics.open_page_report') }} &rarr;
    </a>
</div>
