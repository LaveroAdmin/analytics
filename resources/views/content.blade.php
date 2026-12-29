@include('lavero-admin-analytics::partials.styles')
@include('lavero-admin-analytics::partials.toolbar', [
    'period'    => $report['period'],
    'mode'      => $report['mode'],
    'strategy'  => $report['strategy'],
    'exportUrl' => route('analytics.content.export', request()->all()),
])

@php
    $sum = $report['summary'];
    $view = $report['view'];
    $highBounceThreshold = (float) \LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting::getInt('high_bounce_threshold', 65);
    $fmtDuration = static fn (float $s): string => sprintf('%d:%02d', intdiv((int) round($s), 60), ((int) round($s)) % 60);
@endphp

<div class="row g-3 mb-3">
    <div class="col-6 col-xl-3">
        <div class="card anl-kpi-card h-100"><div class="card-body">
            <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.content_published') }}</div>
            <div class="fs-3 fw-bold">{{ number_format((int) $sum['published']) }}</div>
            <div class="small text-muted">{{ trans('lavero-admin-analytics::analytics.content_tracked') }}: {{ number_format((int) $sum['tracked']) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card anl-kpi-card h-100"><div class="card-body">
            <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.content_total_views') }}</div>
            <div class="fs-3 fw-bold">{{ number_format((int) $sum['total_views']) }}</div>
            <div class="small text-muted">{{ trans('lavero-admin-analytics::analytics.content_avg_views') }}: {{ number_format((int) $sum['avg_views']) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card anl-kpi-card h-100"><div class="card-body">
            <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.content_zero_traffic') }}</div>
            <div class="fs-3 fw-bold {{ $sum['zero'] > 0 ? 'text-warning' : 'text-success' }}">{{ number_format((int) $sum['zero']) }}</div>
            <div class="small text-muted">{{ trans('lavero-admin-analytics::analytics.content_attention') }}: {{ number_format((int) $sum['attention']) }}</div>
        </div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card anl-kpi-card h-100"><div class="card-body">
            <div class="text-muted small">{{ trans('lavero-admin-analytics::analytics.content_unmatched') }}</div>
            <div class="fs-3 fw-bold">{{ number_format((int) $sum['unmatched']) }}</div>
            <div class="small text-muted"><a href="{{ route('analytics.sources.index') }}" class="text-decoration-none">{{ trans('lavero-admin-analytics::analytics.manage_sources') }} &rarr;</a></div>
        </div></div>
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
        <div class="table-responsive">
            <table class="table table-hover mb-0 anl-table">
                <thead>
                <tr>
                    <th>{{ trans('lavero-admin-analytics::analytics.content_item') }}</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.kpi_pageviews') }}</th>
                    <th class="text-end">YM / GA</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.trend') }}</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.kpi_bounce_rate') }}</th>
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.kpi_duration') }}</th>
                    @if($report['has_seo'])
                        <th class="text-center">SEO</th>
                    @endif
                    <th class="text-end">{{ trans('lavero-admin-analytics::analytics.actions') }}</th>
                </tr>
                </thead>
                <tbody>
                @forelse($report['rows'] as $row)
                    <tr>
                        <td>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                @if($row['source_label'])
                                    <span class="badge anl-badge-neutral">{{ $row['source_label'] }}</span>
                                @endif
                                <a href="{{ route('analytics.content.page', ['path' => $row['path'], 'preset' => $report['period']['days']]) }}" class="fw-semibold text-decoration-none">
                                    {{ $row['title'] }}
                                </a>
                            </div>
                            <div class="small text-muted">
                                <code>{{ $row['path'] }}</code>
                                @if($row['published_at'])
                                    · {{ $row['published_at'] }}
                                @endif
                            </div>
                        </td>
                        <td class="text-end fw-bold">{{ number_format((int) $row['pageviews']) }}</td>
                        <td class="text-end small text-muted text-nowrap">
                            <span style="color:#FC3F1D;">{{ number_format((int) $row['ym_pageviews']) }}</span> /
                            <span style="color:#4285F4;">{{ number_format((int) $row['ga_pageviews']) }}</span>
                        </td>
                        <td class="text-end">
                            @php $pct = (float) ($row['trend']['pct'] ?? 0); @endphp
                            @if(($row['trend']['direction'] ?? 'flat') === 'up')
                                <span class="badge anl-badge-up">+{{ $pct }}%</span>
                            @elseif(($row['trend']['direction'] ?? 'flat') === 'down')
                                <span class="badge anl-badge-down">{{ $pct }}%</span>
                            @else
                                <span class="text-muted small">0%</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <span class="badge {{ $row['bounce_rate'] >= $highBounceThreshold ? 'anl-badge-down' : 'anl-badge-neutral' }}">
                                {{ number_format((float) $row['bounce_rate'], 1) }}%
                            </span>
                        </td>
                        <td class="text-end text-muted">{{ $fmtDuration((float) $row['avg_duration']) }}</td>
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
                @empty
                    <tr>
                        <td colspan="{{ $report['has_seo'] ? 8 : 7 }}" class="text-center text-muted py-4">{{ trans('lavero-admin-analytics::analytics.no_data_period') }}</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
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
