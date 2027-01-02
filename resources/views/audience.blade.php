@include('lavero-admin-analytics::partials.styles')
@include('lavero-admin-analytics::partials.nav', ['active' => 'audience'])

@php
    use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
    use LaveroAdmin\Admin\Analytics\Support\AnalyticsUi;

    $ymEnabled = AnalyticsSetting::isProviderEnabled('yandex');
    $bothEnabled = AnalyticsSetting::hasBothProviders();

    $renderTableCard = static function (array $rows, string $title, string $icon, string $exportDim, string $colClass = 'col-12 col-xl-6') use ($data, $bothEnabled): string {
        $tblId = 'anl-aud-' . $exportDim;
        $showSplit = $bothEnabled && $exportDim !== 'search_phrases';
        $exportUrl = route('analytics.audience.export', array_merge(request()->all(), ['dimension' => $exportDim]));
        $searchPh = e(trans('lavero-admin-analytics::analytics.search_table_placeholder'));

        $html = '<div class="' . e($colClass) . '"><div class="card anl-card h-100">';
        $html .= '<div class="card-header"><span class="anl-card-head-title"><i class="' . e($icon) . ' text-primary"></i>' . e($title) . '</span>';
        $html .= '<div class="d-flex flex-wrap align-items-center gap-2">';
        if (count($rows) > 5) {
            $html .= '<input type="search" class="form-control form-control-sm anl-table-search" data-anl-table-filter="#' . e($tblId) . '" placeholder="' . $searchPh . '">';
        }
        $html .= '<span class="badge anl-badge-neutral tabular-nums" data-anl-table-count="#' . e($tblId) . '">' . count($rows) . '</span>';
        $html .= '<a href="' . e($exportUrl) . '" class="btn btn-xs btn-outline-secondary"><i class="icon-download me-1"></i>CSV</a>';
        $html .= '</div></div><div class="card-body p-0">';

        if (empty($rows)) {
            $html .= AnalyticsUi::emptyState($icon, (string) trans('lavero-admin-analytics::analytics.no_data_period'));
        } else {
            $html .= '<div class="table-responsive"><table class="table table-hover mb-0 anl-table" id="' . e($tblId) . '"><thead><tr>';
            $html .= '<th data-anl-sort="text">' . e(trans('lavero-admin-analytics::analytics.dimension_name')) . '</th>';
            $html .= '<th class="text-end" data-anl-sort="num">' . e(trans('lavero-admin-analytics::analytics.kpi_visits')) . '</th>';
            $html .= '<th style="min-width:95px;" data-anl-sort="num">' . e(trans('lavero-admin-analytics::analytics.share')) . '</th>';
            if ($showSplit) {
                $html .= '<th class="text-end" data-anl-sort="num">YM / GA</th>';
            }
            $html .= '<th class="text-end" data-anl-sort="num">' . e(trans('lavero-admin-analytics::analytics.kpi_bounce_rate')) . '</th>';
            $html .= '<th class="text-end" data-anl-sort="num">' . e(trans('lavero-admin-analytics::analytics.kpi_duration')) . '</th>';
            $html .= '</tr></thead><tbody>';

            foreach ($rows as $row) {
                $share = (float) ($row['share'] ?? 0);
                $html .= '<tr>';
                $html .= '<td class="fw-medium">' . e($row['label']) . '</td>';
                $html .= '<td class="text-end fw-semibold tabular-nums" data-anl-val="' . (int) $row['visits'] . '">' . e(AnalyticsUi::formatInt($row['visits'])) . '</td>';
                $html .= '<td class="tabular-nums" data-anl-val="' . $share . '"><div class="small text-muted mb-1">' . e(AnalyticsUi::formatPercent($share)) . '</div>' . AnalyticsUi::barTrack($share, '#10B981') . '</td>';
                if ($showSplit) {
                    $html .= '<td class="text-end small text-muted text-nowrap tabular-nums" data-anl-val="' . (int) $row['ym_visits'] . '"><span style="color:#FC3F1D;">' . e(AnalyticsUi::formatInt($row['ym_visits'])) . '</span> / <span style="color:#4285F4;">' . e(AnalyticsUi::formatInt($row['ga_visits'])) . '</span></td>';
                }
                $html .= '<td class="text-end tabular-nums" data-anl-val="' . (float) $row['bounce_rate'] . '">' . e(AnalyticsUi::formatPercent($row['bounce_rate'])) . '</td>';
                $html .= '<td class="text-end text-muted tabular-nums" data-anl-val="' . (float) $row['avg_duration'] . '">' . e(AnalyticsUi::formatDuration($row['avg_duration'])) . '</td>';
                $html .= '</tr>';
            }

            $html .= '</tbody></table></div>';
        }

        $html .= '</div></div></div>';
        return $html;
    };

    $channelsBarCfg = [
        'compare'   => $data['mode'] === 'compare',
        'emptyText' => trans('lavero-admin-analytics::analytics.no_data_period'),
        'items'     => array_map(static fn ($c) => [
            'label' => $c['label'],
            'value' => $c['visits'],
            'share' => $c['share'],
            'ym'    => $c['ym_visits'],
            'ga'    => $c['ga_visits'],
        ], array_slice($data['channels'], 0, 8)),
    ];

    $devicesDonutCfg = [
        'size'      => 156,
        'stroke'    => 20,
        'emptyText' => trans('lavero-admin-analytics::analytics.no_data_period'),
        'items'     => array_map(static fn ($d) => [
            'label' => $d['label'],
            'value' => $d['visits'],
        ], $data['devices']),
    ];

    $countriesBarCfg = [
        'compare'   => $data['mode'] === 'compare',
        'emptyText' => trans('lavero-admin-analytics::analytics.no_data_period'),
        'items'     => array_map(static fn ($c) => [
            'label' => $c['label'],
            'value' => $c['visits'],
            'share' => $c['share'],
            'ym'    => $c['ym_visits'],
            'ga'    => $c['ga_visits'],
        ], array_slice($data['countries'], 0, 8)),
    ];
@endphp

<div class="anl-hub">
    @include('lavero-admin-analytics::partials.toolbar', [
        'period'    => $data['period'],
        'mode'      => $data['mode'],
        'strategy'  => $data['strategy'],
        'exportUrl' => route('analytics.audience.export', array_merge(request()->all(), ['dimension' => match ($tab) {
            'devices' => 'devices',
            'geo'     => 'countries',
            'search'  => 'search_phrases',
            default   => 'sources',
        }])),
    ])

    <ul class="nav nav-pills mb-3 anl-pills-scroll">
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'sources' ? 'active' : '' }}" href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['tab' => 'sources'])) }}">
                <i class="icon-compass me-1"></i>{{ trans('lavero-admin-analytics::analytics.tab_sources') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'devices' ? 'active' : '' }}" href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['tab' => 'devices'])) }}">
                <i class="icon-desktop me-1"></i>{{ trans('lavero-admin-analytics::analytics.tab_devices') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'geo' ? 'active' : '' }}" href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['tab' => 'geo'])) }}">
                <i class="icon-globe me-1"></i>{{ trans('lavero-admin-analytics::analytics.tab_geo') }}
            </a>
        </li>
        @if($ymEnabled)
            <li class="nav-item">
                <a class="nav-link {{ $tab === 'search' ? 'active' : '' }}" href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['tab' => 'search'])) }}">
                    <i class="icon-search me-1"></i>{{ trans('lavero-admin-analytics::analytics.tab_search') }}
                </a>
            </li>
        @endif
    </ul>

    @if($tab === 'sources')
        @if(!empty($data['channels']))
            <div class="card anl-card mb-3">
                <div class="card-header">
                    <span class="anl-card-head-title"><i class="icon-compass text-primary"></i>{{ trans('lavero-admin-analytics::analytics.traffic_channels') }}</span>
                </div>
                <div class="card-body">
                    <div data-anl-chart="bars" data-chart='@json($channelsBarCfg)'></div>
                </div>
            </div>
        @endif
        <div class="row g-3">
            {!! $renderTableCard($data['channels'], trans('lavero-admin-analytics::analytics.traffic_channels'), 'icon-compass', 'channels') !!}
            {!! $renderTableCard($data['sources'], trans('lavero-admin-analytics::analytics.traffic_sources'), 'icon-link', 'sources') !!}
            {!! $renderTableCard($data['utm_campaigns'], trans('lavero-admin-analytics::analytics.utm_campaigns'), 'icon-tags', 'utm_campaigns', 'col-12') !!}
        </div>
    @elseif($tab === 'devices')
        <div class="card anl-card mb-3">
            <div class="card-header">
                <span class="anl-card-head-title"><i class="icon-mobile-alt text-primary"></i>{{ trans('lavero-admin-analytics::analytics.devices') }}</span>
            </div>
            <div class="card-body">
                @if(empty($data['devices']))
                    {!! AnalyticsUi::emptyState('icon-mobile-alt', trans('lavero-admin-analytics::analytics.no_data_period')) !!}
                @else
                    <div class="row g-3 align-items-center">
                        <div class="col-12 col-lg-5">
                            <div data-anl-chart="donut" data-chart='@json($devicesDonutCfg)'></div>
                        </div>
                        <div class="col-12 col-lg-7">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0 anl-table">
                                    <thead>
                                    <tr>
                                        <th data-anl-sort="text">{{ trans('lavero-admin-analytics::analytics.dimension_name') }}</th>
                                        <th class="text-end" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.kpi_visits') }}</th>
                                        <th class="text-end" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.share') }}</th>
                                        <th class="text-end" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.kpi_bounce_rate') }}</th>
                                        <th class="text-end" data-anl-sort="num">{{ trans('lavero-admin-analytics::analytics.kpi_duration') }}</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @foreach($data['devices'] as $dRow)
                                        <tr>
                                            <td class="fw-medium">{{ $dRow['label'] }}</td>
                                            <td class="text-end fw-semibold tabular-nums" data-anl-val="{{ (int) $dRow['visits'] }}">{{ AnalyticsUi::formatInt($dRow['visits']) }}</td>
                                            <td class="text-end text-muted tabular-nums" data-anl-val="{{ (float) $dRow['share'] }}">{{ AnalyticsUi::formatPercent($dRow['share']) }}</td>
                                            <td class="text-end tabular-nums" data-anl-val="{{ (float) $dRow['bounce_rate'] }}">{{ AnalyticsUi::formatPercent($dRow['bounce_rate']) }}</td>
                                            <td class="text-end text-muted tabular-nums" data-anl-val="{{ (float) $dRow['avg_duration'] }}">{{ AnalyticsUi::formatDuration($dRow['avg_duration']) }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>
        <div class="row g-3">
            {!! $renderTableCard($data['browsers'], trans('lavero-admin-analytics::analytics.browsers'), 'icon-window-maximize', 'browsers') !!}
            {!! $renderTableCard($data['os'], trans('lavero-admin-analytics::analytics.operating_systems'), 'icon-laptop', 'os') !!}
        </div>
    @elseif($tab === 'geo')
        @if(!empty($data['countries']))
            <div class="card anl-card mb-3">
                <div class="card-header">
                    <span class="anl-card-head-title"><i class="icon-globe text-primary"></i>{{ trans('lavero-admin-analytics::analytics.countries') }}</span>
                </div>
                <div class="card-body">
                    <div data-anl-chart="bars" data-chart='@json($countriesBarCfg)'></div>
                </div>
            </div>
        @endif
        <div class="row g-3">
            {!! $renderTableCard($data['countries'], trans('lavero-admin-analytics::analytics.countries'), 'icon-globe', 'countries') !!}
            {!! $renderTableCard($data['cities'], trans('lavero-admin-analytics::analytics.cities'), 'icon-map-marker-alt', 'cities') !!}
        </div>
    @else
        <div class="row g-3">
            {!! $renderTableCard($data['search_phrases'], trans('lavero-admin-analytics::analytics.search_phrases'), 'icon-keyboard', 'search_phrases', 'col-12') !!}
        </div>
    @endif
</div>

@include('lavero-admin-analytics::partials.charts-script')
