@php
    $activePreset = (string) ($period['preset'] ?? '30');
    $activeMode = $mode ?? 'combined';
    $activeStrategy = $strategy ?? \LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting::getValue('combined_strategy', 'smart');
    $showModes = $showModes ?? true;
    $showStrategy = $showStrategy ?? true;
    $exportUrl = $exportUrl ?? null;
    $lastSyncMeta = $lastSyncMeta ?? null;
    $presets = [7, 14, 30, 90, 365];
    $baseQuery = request()->except(['preset', 'from', 'to', 'mode', 'strategy']);
@endphp

<div class="anl-toolbar">
    <form method="GET" action="{{ url()->current() }}" class="anl-toolbar-row">
        @foreach($baseQuery as $k => $v)
            @if(is_scalar($v))
                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
            @endif
        @endforeach

        <div class="anl-toolbar-group">
            <div class="btn-group btn-group-sm anl-btn-group-full" role="group" aria-label="{{ trans('lavero-admin-analytics::analytics.period') }}">
                @foreach($presets as $days)
                    <a href="{{ url()->current() . '?' . http_build_query(array_merge(request()->except(['from', 'to']), ['preset' => $days])) }}"
                       class="btn {{ $activePreset === (string) $days ? 'btn-primary' : 'btn-outline-secondary' }}">
                        {{ $days }}{{ trans('lavero-admin-analytics::analytics.days_short') }}
                    </a>
                @endforeach
            </div>

            <div class="anl-date-range">
                <input type="date" name="from" value="{{ $period['from'] ?? '' }}" class="form-control form-control-sm" aria-label="From">
                <span class="text-muted small anl-date-sep">–</span>
                <input type="date" name="to" value="{{ $period['to'] ?? '' }}" class="form-control form-control-sm" aria-label="To">
                <button type="submit" class="btn btn-sm btn-outline-secondary text-nowrap">{{ trans('lavero-admin-analytics::analytics.apply') }}</button>
            </div>
        </div>

        <div class="anl-toolbar-group">
            @if($showModes)
                <div class="btn-group btn-group-sm anl-btn-group-full" role="group" aria-label="Provider Mode">
                    <a href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['mode' => 'combined'])) }}"
                       class="btn {{ $activeMode === 'combined' ? 'btn-success' : 'btn-outline-secondary' }}">
                        {{ trans('lavero-admin-analytics::analytics.mode_combined') }}
                    </a>
                    <a href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['mode' => 'compare'])) }}"
                       class="btn {{ $activeMode === 'compare' ? 'btn-dark' : 'btn-outline-secondary' }}">
                        {{ trans('lavero-admin-analytics::analytics.mode_compare') }}
                    </a>
                    <a href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['mode' => 'yandex'])) }}"
                       class="btn {{ $activeMode === 'yandex' ? 'anl-badge-ym' : 'btn-outline-secondary' }}">
                        YM
                    </a>
                    <a href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['mode' => 'google'])) }}"
                       class="btn {{ $activeMode === 'google' ? 'anl-badge-ga' : 'btn-outline-secondary' }}">
                        GA4
                    </a>
                </div>
            @endif

            <div class="anl-toolbar-actions d-flex flex-wrap align-items-center gap-2">
                @if($showStrategy)
                    <select name="strategy" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()" title="{{ trans('lavero-admin-analytics::analytics.strategy_label') }}">
                        <option value="smart" @selected($activeStrategy === 'smart')>{{ trans('lavero-admin-analytics::analytics.strategy_smart') }}</option>
                        <option value="average" @selected($activeStrategy === 'average')>{{ trans('lavero-admin-analytics::analytics.strategy_average') }}</option>
                        <option value="sum" @selected($activeStrategy === 'sum')>{{ trans('lavero-admin-analytics::analytics.strategy_sum') }}</option>
                        <option value="primary_fallback" @selected($activeStrategy === 'primary_fallback')>{{ trans('lavero-admin-analytics::analytics.strategy_primary_fallback') }}</option>
                    </select>
                @endif

                @if($lastSyncMeta)
                    <span class="small text-muted tabular-nums d-none d-xxl-inline">{{ $lastSyncMeta }}</span>
                @endif

                <button type="button"
                        class="btn btn-sm btn-primary text-nowrap"
                        data-anl-sync
                        data-sync-url="{{ route('analytics.sync') }}"
                        data-from="{{ $period['from'] ?? '' }}"
                        data-to="{{ $period['to'] ?? '' }}">
                    <i class="icon-sync me-1" data-anl-sync-icon></i><span>{{ trans('lavero-admin-analytics::analytics.sync_now') }}</span>
                </button>

                @if($exportUrl)
                    <a href="{{ $exportUrl }}" class="btn btn-sm btn-outline-secondary text-nowrap">
                        <i class="icon-download me-1"></i>CSV
                    </a>
                @endif
            </div>
        </div>
    </form>
</div>
