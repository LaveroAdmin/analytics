@include('lavero-admin-analytics::partials.styles')
@include('lavero-admin-analytics::partials.nav', ['active' => 'content'])

@php
    use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
    use LaveroAdmin\Admin\Analytics\Support\AnalyticsUi;

    $sum = $report['summary'];
    $view = $report['view'];
    $highBounceThreshold = (float) AnalyticsSetting::getInt('high_bounce_threshold', 65);
    $ymCounterId = AnalyticsUi::yandexCounterId();
    $bothEnabled = AnalyticsSetting::hasBothProviders();
    $maxRowPv = 1;
    foreach ($report['rows'] as $r) {
        if ((int) ($r['pageviews'] ?? 0) > $maxRowPv) {
            $maxRowPv = (int) $r['pageviews'];
        }
    }
@endphp

<div class="anl-hub">
    @include('lavero-admin-analytics::partials.toolbar', [
        'period'    => $report['period'],
        'mode'      => $report['mode'],
        'strategy'  => $report['strategy'],
        'exportUrl' => route('analytics.content.export', request()->all()),
    ])

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">
            <div class="anl-kpi">
                <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.content_published') }}</div>
                <div class="anl-kpi__value">{{ AnalyticsUi::formatInt($sum['published']) }}</div>
                <div class="anl-kpi__meta">{{ trans('lavero-admin-analytics::analytics.content_tracked') }}: {{ AnalyticsUi::formatInt($sum['tracked']) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="anl-kpi">
                <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.content_total_views') }}</div>
                <div class="anl-kpi__value">{{ AnalyticsUi::formatInt($sum['total_views']) }}</div>
                <div class="anl-kpi__meta">{{ trans('lavero-admin-analytics::analytics.content_avg_views') }}: {{ AnalyticsUi::formatInt($sum['avg_views']) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="anl-kpi">
                <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.content_zero_traffic') }}</div>
                <div class="anl-kpi__value {{ $sum['zero'] > 0 ? 'text-warning' : 'text-success' }}">{{ AnalyticsUi::formatInt($sum['zero']) }}</div>
                <div class="anl-kpi__meta">{{ trans('lavero-admin-analytics::analytics.content_attention') }}: {{ AnalyticsUi::formatInt($sum['attention']) }}</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="anl-kpi">
                <div class="anl-kpi__label">{{ trans('lavero-admin-analytics::analytics.content_unmatched') }}</div>
                <div class="anl-kpi__value">{{ AnalyticsUi::formatInt($sum['unmatched']) }}</div>
                <div class="anl-kpi__meta"><a href="{{ route('analytics.sources.index') }}" class="text-decoration-none">{{ trans('lavero-admin-analytics::analytics.manage_sources') }} &rarr;</a></div>
            </div>
        </div>
    </div>

    @if(empty($report['sources']))
        <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div class="small">
                <strong>{{ trans('lavero-admin-analytics::analytics.no_sources_title') }}</strong>
                — {{ trans('lavero-admin-analytics::analytics.no_sources_desc') }}
            </div>
            <a href="{{ route('analytics.sources.create') }}" class="btn btn-sm btn-primary text-nowrap">
                <i class="icon-plus me-1"></i>{{ trans('lavero-admin-analytics::analytics.add_source') }}
            </a>
        </div>
    @endif

    <div class="card anl-card">
        <div class="card-header flex-column flex-xl-row align-items-stretch align-items-xl-center">
            <ul class="nav nav-pills card-header-pills anl-pills-scroll">
                <li class="nav-item">
                    <a class="nav-link {{ $view === 'ranked' ? 'active' : '' }}" href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['view' => 'ranked'])) }}">
                        {{ trans('lavero-admin-analytics::analytics.tab_ranked') }}
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ $view === 'attention' ? 'active' : '' }}" href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['view' => 'attention'])) }}">
                        {{ trans('lavero-admin-analytics::analytics.tab_attention') }} ({{ $sum['attention'] }})
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ $view === 'zero_traffic' ? 'active' : '' }}" href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['view' => 'zero_traffic'])) }}">
                        {{ trans('lavero-admin-analytics::analytics.tab_zero_traffic') }} ({{ $sum['zero'] }})
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ $view === 'unmatched' ? 'active' : '' }}" href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['view' => 'unmatched'])) }}">
                        {{ trans('lavero-admin-analytics::analytics.tab_unmatched') }} ({{ $sum['unmatched'] }})
                    </a>
                </li>
            </ul>

            <form method="GET" action="{{ url()->current() }}" class="d-flex flex-wrap align-items-center gap-2 anl-content-filters">
                @foreach(request()->except(['source', 'q']) as $k => $v)
                    @if(is_scalar($v))
                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                    @endif
                @endforeach
                @if(!empty($report['sources']))
                    <select name="source" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                        <option value="">{{ trans('lavero-admin-analytics::analytics.all_sources') }}</option>
                        @foreach($report['sources'] as $sk => $src)
                            <option value="{{ $sk }}" @selected(($filters['source'] ?? '') === $sk)>{{ $src['label'] ?? $sk }}</option>
                        @endforeach
                    </select>
                @endif
                <div class="input-group input-group-sm" style="width:auto;min-width:170px;flex:1 1 170px;">
                    <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="{{ trans('lavero-admin-analytics::analytics.search_placeholder') }}">
                    <button type="submit" class="btn btn-outline-secondary"><i class="icon-search"></i></button>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" id="anl-rematch-btn">
                    <i class="icon-sync me-1"></i>{{ trans('lavero-admin-analytics::analytics.rematch_btn') }}
                </button>
            </form>
        </div>

        <div class="card-body p-0">
            @if(empty($report['rows']))
                {!! AnalyticsUi::emptyState('icon-file-alt', trans('lavero-admin-analytics::analytics.no_data_period')) !!}
            @else
                <div class="table-responsive">
                    <table class="table table-hover mb-0 anl-table">
                        <thead>
                        <tr>
                            <th data-anl-sort="text">{{ trans('lavero-admin-analytics::analytics.content_item') }}</th>
                            <th class="text-end" data-anl-sort="num" style="min-width:130px;">{{ trans('lavero-admin-analytics::analytics.kpi_pageviews') }}</th>
                            @if($bothEnabled)
                                <th class="text-end" data-anl-sort="num">YM / GA</th>
                            @endif
                            <th class="text-end" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.trend') }}</th>
                            <th class="text-end" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.kpi_bounce_rate') }}</th>
                            <th class="text-end" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.kpi_duration') }}</th>
                            @if($report['has_seo'])
                                <th class="text-center">SEO</th>
                            @endif
                            <th class="text-end">{{ trans('lavero-admin-analytics::analytics.actions') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($report['rows'] as $row)
                            @php $pv = (int) ($row['pageviews'] ?? 0); @endphp
                            <tr>
                                <td class="anl-url-cell">
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        @if($row['source_label'])
                                            <span class="badge anl-badge-neutral">{{ $row['source_label'] }}</span>
                                        @endif
                                        <a href="{{ route('analytics.content.page', ['path' => $row['path'], 'preset' => $report['period']['days']]) }}" class="fw-semibold text-decoration-none">
                                            {{ $row['title'] }}
                                        </a>
                                        {!! AnalyticsUi::pageToolLinks((string) $row['path'], $ymCounterId) !!}
                                    </div>
                                    <div class="small text-muted">
                                        <code class="la-code">{{ $row['path'] }}</code>
                                        @if($row['published_at'])
                                            · {{ $row['published_at'] }}
                                        @endif
                                    </div>
                                </td>
                                <td class="text-end tabular-nums" data-anl-val="{{ $pv }}">
                                    <div class="fw-bold mb-1">{{ AnalyticsUi::formatInt($pv) }}</div>
                                    {!! AnalyticsUi::barTrack(($pv / $maxRowPv) * 100, '#10B981') !!}
                                </td>
                                @if($bothEnabled)
                                    <td class="text-end small text-muted text-nowrap tabular-nums" data-anl-val="{{ (int) $row['ym_pageviews'] }}">
                                        <span style="color:#FC3F1D;">{{ AnalyticsUi::formatInt($row['ym_pageviews']) }}</span> /
                                        <span style="color:#4285F4;">{{ AnalyticsUi::formatInt($row['ga_pageviews']) }}</span>
                                    </td>
                                @endif
                                <td class="text-end tabular-nums" data-anl-val="{{ (float) ($row['trend']['pct'] ?? 0) }}">
                                    {!! AnalyticsUi::deltaBadge($row['trend'] ?? null) !!}
                                </td>
                                <td class="text-end tabular-nums" data-anl-val="{{ (float) $row['bounce_rate'] }}">
                                    <span class="badge {{ $row['bounce_rate'] >= $highBounceThreshold ? 'anl-badge-down' : 'anl-badge-neutral' }}">
                                        {{ AnalyticsUi::formatPercent($row['bounce_rate']) }}
                                    </span>
                                </td>
                                <td class="text-end text-muted tabular-nums" data-anl-val="{{ (float) $row['avg_duration'] }}">{{ AnalyticsUi::formatDuration($row['avg_duration']) }}</td>
                                @if($report['has_seo'])
                                    <td class="text-center">
                                        @if($row['seo'])
                                            @if(!empty($row['seo']['noindex']))
                                                <span class="badge anl-badge-down">noindex</span>
                                            @elseif(!empty($row['seo']['has_title']))
                                                <span class="badge anl-badge-up">{{ trans('lavero-admin-analytics::analytics.status_ok') }}</span>
                                            @else
                                                <span class="badge anl-badge-warn">{{ trans('lavero-admin-analytics::analytics.seo_no_title') }}</span>
                                            @endif
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    </td>
                                @endif
                                <td class="text-end text-nowrap">
                                    <div class="anl-action-group">
                                        <a href="{{ route('analytics.content.page', ['path' => $row['path'], 'preset' => $report['period']['days']]) }}" class="btn btn-xs btn-outline-primary" title="{{ trans('lavero-admin-analytics::analytics.open_page_report') }}">
                                            <i class="icon-chart-line"></i>
                                        </a>
                                        @if($row['edit_url'])
                                            <a href="{{ $row['edit_url'] }}" class="btn btn-xs btn-outline-secondary" title="{{ trans('lavero-admin-analytics::analytics.edit_content') }}">
                                                <i class="icon-edit"></i>
                                            </a>
                                        @endif
                                    </div>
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

<script data-exec-on-popstate>
(function () {
    var btn = document.getElementById('anl-rematch-btn');
    if (btn && !btn.getAttribute('data-bound')) {
        btn.setAttribute('data-bound', '1');
        btn.addEventListener('click', function () {
            btn.disabled = true;
            var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            fetch(@json(route('analytics.content.rematch')), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                btn.disabled = false;
                if (data.ok) window.location.reload();
            })
            .catch(function () { btn.disabled = false; });
        });
    }
})();
</script>
