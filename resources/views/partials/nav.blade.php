@php
    $activeNav = $active ?? 'overview';
    $bothEnabled = \LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting::hasBothProviders();
    $navItems = [
        'overview' => ['label' => trans('lavero-admin-analytics::analytics.menu_overview'), 'icon' => 'icon-tachometer-alt', 'url' => route('analytics.overview')],
    ];
    if ($bothEnabled) {
        $navItems['compare'] = ['label' => trans('lavero-admin-analytics::analytics.menu_compare'), 'icon' => 'icon-balance-scale', 'url' => route('analytics.compare')];
    }
    $navItems += [
        'content'     => ['label' => trans('lavero-admin-analytics::analytics.menu_content'), 'icon' => 'icon-file-alt', 'url' => route('analytics.content')],
        'audience'    => ['label' => trans('lavero-admin-analytics::analytics.menu_audience'), 'icon' => 'icon-users', 'url' => route('analytics.audience')],
        'goals'       => ['label' => trans('lavero-admin-analytics::analytics.menu_goals'), 'icon' => 'icon-bullseye', 'url' => route('analytics.goals.index')],
        'sources'     => ['label' => trans('lavero-admin-analytics::analytics.menu_sources'), 'icon' => 'icon-layer-group', 'url' => route('analytics.sources.index')],
        'annotations' => ['label' => trans('lavero-admin-analytics::analytics.menu_annotations'), 'icon' => 'icon-flag', 'url' => route('analytics.annotations.index')],
        'settings'    => ['label' => trans('lavero-admin-analytics::analytics.menu_settings'), 'icon' => 'icon-cog', 'url' => route('analytics.settings')],
    ];
@endphp

<nav class="la-subnav anl-subnav mb-3" aria-label="{{ trans('lavero-admin-analytics::analytics.menu_parent') }}">
    @foreach($navItems as $key => $item)
        <a href="{{ $item['url'] }}"
           class="la-subnav__item {{ $activeNav === $key ? 'is-active' : '' }}">
            <i class="{{ $item['icon'] }}"></i><span>{{ $item['label'] }}</span>
        </a>
    @endforeach
</nav>
