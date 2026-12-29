@include('lavero-admin-analytics::partials.styles')
@include('lavero-admin-analytics::partials.toolbar', [
    'period'       => $report['period'],
    'mode'         => $report['mode'],
    'strategy'     => $report['strategy'],
    'showStrategy' => false,
])

<div class="row g-3 mb-3">
    <div class="col-12 col-md-4">
        <div class="card anl-kpi-card h-100"><div class="card-body">
            <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.kpi_conversions') }}</div>
            <div class="fs-3 fw-bold">{{ number_format((int) $report['total_conversions']) }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card anl-kpi-card h-100"><div class="card-body">
            <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.overall_cr') }}</div>
            <div class="fs-3 fw-bold text-success">{{ number_format((float) $report['overall_cr'], 2) }}%</div>
            <div class="small text-muted">{{ trans('lavero-admin-analytics::analytics.kpi_visits') }}: {{ number_format((int) $report['total_visits']) }}</div>
        </div></div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card anl-kpi-card h-100"><div class="card-body">
            <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.kpi_revenue') }}</div>
            <div class="fs-3 fw-bold">{{ number_format((float) $report['total_revenue'], 2) }} {{ \LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting::getValue('currency', 'RUB') }}</div>
        </div></div>
    </div>
</div>

<div class="card anl-card mb-3">
    <div class="card-header">
        <h5 class="card-title"><i class="icon-bullseye text-primary"></i>{{ trans('lavero-admin-analytics::analytics.goals_performance') }}</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 anl-table">
                <thead>
                <tr>
                    <th>{{ trans('lavero-admin-analytics::analytics.goal_name') }}</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.mode_combined') }}</th>
                    <th class="text-end"><span class="anl-legend-dot anl-dot-ym"></span>YM</th>
                    <th class="text-end"><span class="anl-legend-dot anl-dot-ga"></span>GA4</th>
                    <th class="text-end">CR</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.kpi_revenue') }}</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.discrepancy') }}</th>
                </tr>
                </thead>
                <tbody>
                @forelse($report['goals'] as $g)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $g['name'] }}</div>
                            <div class="small text-muted">
                                <code>{{ $g['slug'] }}</code>
                                @if($g['yandex_goal_id']) · YM: {{ $g['yandex_goal_id'] }} @endif
                                @if($g['ga4_event_name']) · GA4: {{ $g['ga4_event_name'] }} @endif
                            </div>
                        </td>
                        <td class="text-end fw-bold">{{ number_format((int) $g['combined']) }}</td>
                        <td class="text-end text-muted">{{ number_format((int) $g['yandex']) }}</td>
                        <td class="text-end text-muted">{{ number_format((int) $g['google']) }}</td>
                        <td class="text-end">{{ number_format((float) $g['conversion_rate'], 2) }}%</td>
                        <td class="text-end">{{ number_format((float) $g['revenue'], 2) }}</td>
                        <td class="text-end">
                            @if($g['yandex'] > 0 && $g['google'] > 0)
                                @php $discThreshold = (float) \LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting::getInt('discrepancy_threshold', 20); @endphp
                                <span class="badge {{ $g['discrepancy'] >= $discThreshold ? 'anl-badge-warn' : 'anl-badge-neutral' }}">
                                    {{ number_format((float) $g['discrepancy'], 1) }}%
                                </span>
                            @else
                                <span class="text-muted small">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">{{ trans('lavero-admin-analytics::analytics.no_goals_yet') }}</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@include('lavero-admin-analytics::partials.charts-script')
