@include('lavero-admin-analytics::partials.styles')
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

@php
    $renderTable = static function (array $rows, string $title, string $exportDim) use ($data): string {
        $fmtDuration = static fn (float $s): string => sprintf('%d:%02d', intdiv((int) round($s), 60), ((int) round($s)) % 60);
        $html = '<div class="card anl-card mb-3"><div class="card-header"><h5 class="card-title">' . e($title) . '</h5>';
        $html .= '<a href="' . e(route('analytics.audience.export', array_merge(request()->all(), ['dimension' => $exportDim]))) . '" class="btn btn-xs btn-outline-secondary"><i class="icon-download me-1"></i>CSV</a></div>';
        $html .= '<div class="card-body p-0"><div class="table-responsive"><table class="table table-hover mb-0 anl-table"><thead><tr>';
        $html .= '<th>' . e(trans('lavero-admin-analytics::analytics.dimension_name')) . '</th>';
        $html .= '<th class="text-end">' . e(trans('lavero-admin-analytics::analytics.kpi_visits')) . '</th>';
        $html .= '<th class="text-end">' . e(trans('lavero-admin-analytics::analytics.share')) . '</th>';
        $html .= '<th class="text-end">YM / GA</th>';
        $html .= '<th class="text-end">' . e(trans('lavero-admin-analytics::analytics.kpi_bounce_rate')) . '</th>';
        $html .= '<th class="text-end">' . e(trans('lavero-admin-analytics::analytics.kpi_duration')) . '</th>';
        $html .= '<th class="text-end">' . e(trans('lavero-admin-analytics::analytics.kpi_conversions')) . '</th>';
        $html .= '</tr></thead><tbody>';

        if (empty($rows)) {
            $html .= '<tr><td colspan="7" class="text-center text-muted py-4">' . e(trans('lavero-admin-analytics::analytics.no_data_period')) . '</td></tr>';
        } else {
            foreach ($rows as $row) {
                $html .= '<tr>';
                $html .= '<td class="fw-medium">' . e($row['label']) . '</td>';
                $html .= '<td class="text-end fw-semibold">' . e(number_format((int) $row['visits'])) . '</td>';
                $html .= '<td class="text-end text-muted">' . e(number_format((float) $row['share'], 1)) . '%</td>';
                $html .= '<td class="text-end small text-muted text-nowrap"><span style="color:#FC3F1D;">' . e(number_format((int) $row['ym_visits'])) . '</span> / <span style="color:#4285F4;">' . e(number_format((int) $row['ga_visits'])) . '</span></td>';
                $html .= '<td class="text-end">' . e(number_format((float) $row['bounce_rate'], 1)) . '%</td>';
                $html .= '<td class="text-end text-muted">' . e($fmtDuration((float) $row['avg_duration'])) . '</td>';
                $html .= '<td class="text-end fw-semibold">' . e(number_format((int) $row['conversions'])) . '</td>';
                $html .= '</tr>';
            }
        }

        $html .= '</tbody></table></div></div></div>';
        return $html;
    };
@endphp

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
    <li class="nav-item">
        <a class="nav-link {{ $tab === 'search' ? 'active' : '' }}" href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['tab' => 'search'])) }}">
            <i class="icon-search me-1"></i>{{ trans('lavero-admin-analytics::analytics.tab_search') }}
        </a>
    </li>
</ul>

@if($tab === 'sources')
    {!! $renderTable($data['channels'], trans('lavero-admin-analytics::analytics.traffic_channels'), 'channels') !!}
    {!! $renderTable($data['sources'], trans('lavero-admin-analytics::analytics.traffic_sources'), 'sources') !!}
    {!! $renderTable($data['utm_campaigns'], trans('lavero-admin-analytics::analytics.utm_campaigns'), 'utm_campaigns') !!}
@elseif($tab === 'devices')
    {!! $renderTable($data['devices'], trans('lavero-admin-analytics::analytics.devices'), 'devices') !!}
    {!! $renderTable($data['browsers'], trans('lavero-admin-analytics::analytics.browsers'), 'browsers') !!}
    {!! $renderTable($data['os'], trans('lavero-admin-analytics::analytics.operating_systems'), 'os') !!}
@elseif($tab === 'geo')
    {!! $renderTable($data['countries'], trans('lavero-admin-analytics::analytics.countries'), 'countries') !!}
    {!! $renderTable($data['cities'], trans('lavero-admin-analytics::analytics.cities'), 'cities') !!}
@else
    {!! $renderTable($data['search_phrases'], trans('lavero-admin-analytics::analytics.search_phrases'), 'search_phrases') !!}
@endif

@include('lavero-admin-analytics::partials.charts-script')
