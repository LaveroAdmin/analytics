@php
    $activePreset = (string) ($period['preset'] ?? '30');
    $activeMode = $mode ?? 'combined';
    $activeStrategy = $strategy ?? \LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting::getValue('combined_strategy', 'smart');
    $showModes = $showModes ?? true;
    $showStrategy = $showStrategy ?? true;
    $exportUrl = $exportUrl ?? null;
    $lastSyncMeta = $lastSyncMeta ?? null;
    $bothEnabled = \LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting::hasBothProviders();
    $presets = [7, 14, 30, 90, 365];
    $baseQuery = request()->except($bothEnabled ? ['preset', 'from', 'to', 'strategy'] : ['preset', 'from', 'to', 'strategy', 'mode']);
@endphp

<div class="la-toolbar anl-toolbar">
    <form method="GET" action="{{ url()->current() }}" class="anl-toolbar-row">
        @foreach($baseQuery as $k => $v)
            @if(is_scalar($v))
                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
            @endif
        @endforeach

        <div class="la-toolbar-group anl-toolbar-group">
            <div class="la-segmented anl-btn-group-full" role="group" aria-label="{{ trans('lavero-admin-analytics::analytics.period') }}">
                @foreach($presets as $days)
                    <a href="{{ url()->current() . '?' . http_build_query(array_merge(request()->except(['from', 'to']), ['preset' => $days])) }}"
                       class="la-segmented__item {{ $activePreset === (string) $days ? 'is-active' : '' }}"@if($activePreset === (string) $days) aria-current="page"@endif>
                        {{ $days }}{{ trans('lavero-admin-analytics::analytics.days_short') }}
                    </a>
                @endforeach
            </div>

            <div class="la-date-range anl-date-range">
                <input type="date" name="from" value="{{ $period['from'] ?? '' }}" class="form-control form-control-sm la-tabular" aria-label="From">
                <span class="text-muted small anl-date-sep">–</span>
                <input type="date" name="to" value="{{ $period['to'] ?? '' }}" class="form-control form-control-sm la-tabular" aria-label="To">
                <button type="submit" class="btn btn-sm btn-outline-secondary text-nowrap">{{ trans('lavero-admin-analytics::analytics.apply') }}</button>
            </div>
        </div>

        <div class="la-toolbar-group anl-toolbar-group">
            @if($showModes && $bothEnabled)
                <div class="la-segmented anl-btn-group-full" role="group" aria-label="Provider Mode">
                    <a href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['mode' => 'combined'])) }}"
                       class="la-segmented__item {{ $activeMode === 'combined' ? 'is-active' : '' }}"@if($activeMode === 'combined') aria-current="page"@endif>
                        <span class="la-dot la-dot--combined"></span>{{ trans('lavero-admin-analytics::analytics.mode_combined') }}
                    </a>
                    <a href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['mode' => 'compare'])) }}"
                       class="la-segmented__item {{ $activeMode === 'compare' ? 'is-active' : '' }}"@if($activeMode === 'compare') aria-current="page"@endif>
                        <span class="la-dot la-dot--compare"></span>{{ trans('lavero-admin-analytics::analytics.mode_compare') }}
                    </a>
                    <a href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['mode' => 'yandex'])) }}"
                       class="la-segmented__item {{ $activeMode === 'yandex' ? 'is-active' : '' }}"@if($activeMode === 'yandex') aria-current="page"@endif>
                        <span class="la-dot la-dot--ym"></span>YM
                    </a>
                    <a href="{{ url()->current() . '?' . http_build_query(array_merge(request()->all(), ['mode' => 'google'])) }}"
                       class="la-segmented__item {{ $activeMode === 'google' ? 'is-active' : '' }}"@if($activeMode === 'google') aria-current="page"@endif>
                        <span class="la-dot la-dot--ga"></span>GA4
                    </a>
                </div>
            @endif

            <div class="anl-toolbar-actions d-flex flex-wrap align-items-center gap-2">
                @if($showStrategy && $bothEnabled)
                    <select name="strategy" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()" title="{{ trans('lavero-admin-analytics::analytics.strategy_label') }}">
                        <option value="smart" @selected($activeStrategy === 'smart')>{{ trans('lavero-admin-analytics::analytics.strategy_smart') }}</option>
                        <option value="average" @selected($activeStrategy === 'average')>{{ trans('lavero-admin-analytics::analytics.strategy_average') }}</option>
                        <option value="sum" @selected($activeStrategy === 'sum')>{{ trans('lavero-admin-analytics::analytics.strategy_sum') }}</option>
                        <option value="primary_fallback" @selected($activeStrategy === 'primary_fallback')>{{ trans('lavero-admin-analytics::analytics.strategy_primary_fallback') }}</option>
                    </select>
                @endif

                @if($lastSyncMeta)
                    <span class="small text-muted la-tabular d-none d-xxl-inline">{{ $lastSyncMeta }}</span>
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
