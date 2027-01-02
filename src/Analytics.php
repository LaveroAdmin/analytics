<?php

namespace LaveroAdmin\Admin\Analytics;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Router;
use LaveroAdmin\Admin\Admin;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Services\CombinedMetricsService;
use LaveroAdmin\Admin\Analytics\Services\ContentCorrelationService;
use LaveroAdmin\Admin\Extension;
use LaveroAdmin\Admin\Form;
use LaveroAdmin\Admin\Grid;
use LaveroAdmin\Admin\Show;

/**
 * LaveroAdmin extension entry point for Yandex Metrika & Google Analytics 4.
 */
class Analytics extends Extension
{
    /**
     * Boot routes and register extension with LaveroAdmin.
     *
     * @return bool
     */
    public static function boot()
    {
        static::registerRoutes();
        Admin::extend('analytics', __CLASS__);

        return static::enabled();
    }

    /**
     * Register a site Eloquent content source programmatically.
     *
     * @param string               $key        Unique source identifier.
     * @param array<string, mixed> $definition Model mapping definition.
     *
     * @return void
     */
    public static function registerContentSource(string $key, array $definition): void
    {
        ContentCorrelationService::registerSource($key, $definition);
    }

    /**
     * Attach analytics visualization to a Grid, Form, or Show instance.
     *
     * @param Grid|Form|Show $target Target builder instance.
     * @param string|null    $label  Optional column or section label.
     * @param int            $days   Lookback window in days.
     *
     * @return Grid|Form|Show
     */
    public static function attach(Grid|Form|Show $target, ?string $label = null, int $days = 30): Grid|Form|Show
    {
        if ($target instanceof Grid) {
            return static::attachGrid($target, $label, $days);
        }
        if ($target instanceof Form) {
            return static::attachForm($target, $days);
        }

        return static::attachShow($target, $label, $days);
    }

    /**
     * Append a compact combined views column to a ModelGrid with batch preloading (no N+1).
     *
     * @param Grid        $grid  Grid instance.
     * @param string|null $label Optional column label.
     * @param int         $days  Lookback window in days.
     *
     * @return Grid
     */
    public static function attachGrid(Grid $grid, ?string $label = null, int $days = 30): Grid
    {
        $colLabel = $label ?? trans('lavero-admin-analytics::analytics.grid_column_label', ['days' => $days]);
        $preloaded = null;

        $grid->column('__lavero_analytics_views', $colLabel)->display(function () use ($grid, $days, &$preloaded) {
            if (!$this instanceof Model) {
                return '<span class="text-muted">—</span>';
            }

            if ($preloaded === null) {
                $collection = $grid->model()->getData();
                $preloaded = app(ContentCorrelationService::class)->preloadStatsForModels($collection, $days);
            }

            $stats = $preloaded[(string) $this->getKey()] ?? null;
            if ($stats === null) {
                return '<span class="text-muted small">—</span>';
            }

            $pv = (int) $stats['pageviews'];
            $ym = (int) $stats['ym_pageviews'];
            $ga = (int) $stats['ga_pageviews'];
            $conv = (int) $stats['conversions'];
            $deepDiveUrl = route('analytics.content.page', ['path' => $stats['path'], 'preset' => $days]);

            $title = AnalyticsSetting::hasBothProviders()
                ? trans('lavero-admin-analytics::analytics.grid_views_tooltip', [
                    'ym'     => $ym,
                    'ga'     => $ga,
                    'bounce' => $stats['bounce_rate'],
                ])
                : trans('lavero-admin-analytics::analytics.grid_views_tooltip_single', [
                    'visits' => (int) $stats['visits'],
                    'bounce' => $stats['bounce_rate'],
                ]);
            $badgeClass = $pv === 0 ? 'anl-badge-neutral' : 'anl-badge-up';

            $html = '<a href="' . e($deepDiveUrl) . '" class="text-decoration-none d-inline-flex align-items-center gap-1" title="' . e($title) . '">';
            $html .= '<span class="badge ' . $badgeClass . '"><i class="icon-eye me-1"></i>' . e(number_format($pv)) . '</span>';
            if ($conv > 0) {
                $html .= '<span class="badge anl-badge-ga"><i class="icon-bullseye me-1"></i>' . e(number_format($conv)) . '</span>';
            }
            $html .= '</a>';

            return $html;
        });

        return $grid;
    }

    /**
     * Attach an analytics summary panel to a Show detail view.
     *
     * @param Show        $show  Show instance.
     * @param string|null $label Optional label.
     * @param int         $days  Lookback window in days.
     *
     * @return Show
     */
    public static function attachShow(Show $show, ?string $label = null, int $days = 30): Show
    {
        if ($label === null) {
            if (AnalyticsSetting::hasBothProviders()) {
                $label = trans('lavero-admin-analytics::analytics.section_title');
            } elseif (AnalyticsSetting::isProviderEnabled('yandex')) {
                $label = trans('lavero-admin-analytics::analytics.section_title_yandex');
            } elseif (AnalyticsSetting::isProviderEnabled('google')) {
                $label = trans('lavero-admin-analytics::analytics.section_title_google');
            } else {
                $label = trans('lavero-admin-analytics::analytics.menu_parent');
            }
        }

        $show->field('__lavero_analytics_detail', $label)
            ->analytics($days);

        return $show;
    }

    /**
     * Attach an edge-to-edge analytics summary strip at the top of an edit Form using `topPanel()`.
     *
     * @param Form $form Form instance.
     * @param int  $days Lookback window in days.
     *
     * @return Form
     */
    public static function attachForm(Form $form, int $days = 30): Form
    {
        $form->topPanel(static function (Form $f) use ($days): string {
            $model = $f->model();
            if (!$model instanceof Model || !$model->exists) {
                return '';
            }

            $stats = app(ContentCorrelationService::class)->getStatsForModel($model, $days);
            if ($stats['path'] === null) {
                return '';
            }

            return view('lavero-admin-analytics::partials.form-panel', [
                'stats' => $stats,
                'days'  => $days,
            ])->render();
        }, [
            'key'      => 'lavero-analytics-summary',
            'variant'  => 'muted',
            'priority' => 60,
        ]);

        return $form;
    }

    /**
     * Render a self-contained dashboard widget suitable for the main LaveroAdmin HomeController.
     *
     * @param int $days Lookback window in days.
     *
     * @return string
     */
    public static function dashboardWidget(int $days = 30): string
    {
        if (!static::enabled()) {
            return '';
        }

        $service = app(CombinedMetricsService::class);
        $period = $service->resolvePeriod($days);
        $data = $service->getOverviewData($period['from'], $period['to'], 'combined');

        return view('lavero-admin-analytics::partials.dashboard-widget', [
            'data' => $data,
        ])->render();
    }

    /**
     * Register extension administration routes.
     *
     * @return void
     */
    protected static function registerRoutes(): void
    {
        parent::routes(function (Router $router): void {
            $router->get('analytics', 'LaveroAdmin\Admin\Analytics\Controllers\OverviewController@index')->name('analytics.overview');
            $router->post('analytics/sync', 'LaveroAdmin\Admin\Analytics\Controllers\OverviewController@sync')->name('analytics.sync');
            $router->get('analytics/realtime', 'LaveroAdmin\Admin\Analytics\Controllers\OverviewController@realtime')->name('analytics.realtime');
            $router->post('analytics/annotations/quick', 'LaveroAdmin\Admin\Analytics\Controllers\OverviewController@quickAnnotation')->name('analytics.annotations.quick');
            $router->get('analytics/export', 'LaveroAdmin\Admin\Analytics\Controllers\OverviewController@exportCsv')->name('analytics.overview.export');

            $router->get('analytics/compare', 'LaveroAdmin\Admin\Analytics\Controllers\CompareController@index')->name('analytics.compare');
            $router->get('analytics/compare/export', 'LaveroAdmin\Admin\Analytics\Controllers\CompareController@exportCsv')->name('analytics.compare.export');

            $router->get('analytics/content', 'LaveroAdmin\Admin\Analytics\Controllers\ContentAnalyticsController@index')->name('analytics.content');
            $router->get('analytics/content/page', 'LaveroAdmin\Admin\Analytics\Controllers\ContentAnalyticsController@pageDetail')->name('analytics.content.page');
            $router->post('analytics/content/rematch', 'LaveroAdmin\Admin\Analytics\Controllers\ContentAnalyticsController@rematch')->name('analytics.content.rematch');
            $router->get('analytics/content/export', 'LaveroAdmin\Admin\Analytics\Controllers\ContentAnalyticsController@exportCsv')->name('analytics.content.export');

            $router->get('analytics/audience', 'LaveroAdmin\Admin\Analytics\Controllers\AudienceController@index')->name('analytics.audience');
            $router->get('analytics/audience/export', 'LaveroAdmin\Admin\Analytics\Controllers\AudienceController@exportCsv')->name('analytics.audience.export');

            $router->post('analytics/goals/import-yandex', 'LaveroAdmin\Admin\Analytics\Controllers\GoalController@importYandex')->name('analytics.goals.import-yandex');
            $router->resource('analytics/goals', 'LaveroAdmin\Admin\Analytics\Controllers\GoalController', ['as' => 'analytics']);

            $router->post('analytics/sources/rematch', 'LaveroAdmin\Admin\Analytics\Controllers\ContentSourceController@rematch')->name('analytics.sources.rematch');
            $router->post('analytics/sources/inspect', 'LaveroAdmin\Admin\Analytics\Controllers\ContentSourceController@inspect')->name('analytics.sources.inspect');
            $router->post('analytics/sources/preview', 'LaveroAdmin\Admin\Analytics\Controllers\ContentSourceController@preview')->name('analytics.sources.preview');
            $router->resource('analytics/sources', 'LaveroAdmin\Admin\Analytics\Controllers\ContentSourceController', ['as' => 'analytics']);

            $router->resource('analytics/annotations', 'LaveroAdmin\Admin\Analytics\Controllers\AnnotationController', ['as' => 'analytics']);

            $router->get('analytics/settings', 'LaveroAdmin\Admin\Analytics\Controllers\SettingsController@index')->name('analytics.settings');
            $router->post('analytics/settings', 'LaveroAdmin\Admin\Analytics\Controllers\SettingsController@save')->name('analytics.settings.save');
            $router->post('analytics/settings/test-yandex', 'LaveroAdmin\Admin\Analytics\Controllers\SettingsController@testYandex')->name('analytics.settings.test-yandex');
            $router->post('analytics/settings/yandex-counters', 'LaveroAdmin\Admin\Analytics\Controllers\SettingsController@fetchYandexCounters')->name('analytics.settings.yandex-counters');
            $router->post('analytics/settings/test-google', 'LaveroAdmin\Admin\Analytics\Controllers\SettingsController@testGoogle')->name('analytics.settings.test-google');
            $router->post('analytics/settings/import-yandex-goals', 'LaveroAdmin\Admin\Analytics\Controllers\SettingsController@importYandexGoals')->name('analytics.settings.import-yandex-goals');
            $router->post('analytics/settings/prune', 'LaveroAdmin\Admin\Analytics\Controllers\SettingsController@prune')->name('analytics.settings.prune');
            $router->post('analytics/settings/clear-logs', 'LaveroAdmin\Admin\Analytics\Controllers\SettingsController@clearSyncLogs')->name('analytics.settings.clear-logs');
        });
    }

    /**
     * Synchronize the `analytics/compare` sidebar menu item with the enabled providers state.
     *
     * @return void
     */
    public static function syncCompareMenuItem(): void
    {
        try {
            $menuModel = config('admin.database.menu_model', \LaveroAdmin\Admin\Auth\Database\Menu::class);
            if (!class_exists($menuModel)) {
                return;
            }

            if (AnalyticsSetting::hasBothProviders()) {
                $exists = $menuModel::where('uri', 'analytics/compare')->exists();
                if (!$exists) {
                    $overview = $menuModel::where('uri', 'analytics')->first();
                    if ($overview) {
                        $translated = trans('lavero-admin-analytics::analytics.menu_compare');
                        $title = $translated !== 'lavero-admin-analytics::analytics.menu_compare' ? $translated : 'YM vs GA Compare';
                        $menuModel::create([
                            'parent_id' => $overview->parent_id,
                            'order'     => ((int) $overview->order) + 1,
                            'title'     => $title,
                            'icon'      => 'icon-balance-scale',
                            'uri'       => 'analytics/compare',
                        ]);
                    }
                }
            } else {
                $menuModel::where('uri', 'analytics/compare')->delete();
            }

            if (method_exists($menuModel, 'flushCache')) {
                $menuModel::flushCache();
            }
        } catch (\Throwable) {
        }
    }

    /**
     * Import Analytics sidebar menu items and admin permission.
     *
     * @return void
     */
    public static function import(): void
    {
        $menuModel = config('admin.database.menu_model', \LaveroAdmin\Admin\Auth\Database\Menu::class);

        $t = static function (string $key, string $fallback): string {
            $translated = trans('lavero-admin-analytics::analytics.' . $key);

            return $translated !== 'lavero-admin-analytics::analytics.' . $key ? $translated : $fallback;
        };

        $parentTitle = $t('menu_parent', 'Analytics');
        $items = [
            ['title' => $t('menu_overview', 'Overview'), 'uri' => 'analytics', 'icon' => 'icon-tachometer-alt'],
        ];
        if (AnalyticsSetting::hasBothProviders()) {
            $items[] = ['title' => $t('menu_compare', 'YM vs GA Compare'), 'uri' => 'analytics/compare', 'icon' => 'icon-balance-scale'];
        }
        $items = array_merge($items, [
            ['title' => $t('menu_content', 'Content Analytics'), 'uri' => 'analytics/content', 'icon' => 'icon-file-alt'],
            ['title' => $t('menu_audience', 'Traffic & Audience'), 'uri' => 'analytics/audience', 'icon' => 'icon-users'],
            ['title' => $t('menu_goals', 'Goals & Conversions'), 'uri' => 'analytics/goals', 'icon' => 'icon-bullseye'],
            ['title' => $t('menu_sources', 'Content Sources'), 'uri' => 'analytics/sources', 'icon' => 'icon-layer-group'],
            ['title' => $t('menu_annotations', 'Annotations'), 'uri' => 'analytics/annotations', 'icon' => 'icon-flag'],
            ['title' => $t('menu_settings', 'Settings & Sync'), 'uri' => 'analytics/settings', 'icon' => 'icon-cog'],
        ]);

        if (class_exists($menuModel)) {
            $parent = $menuModel::where('uri', '')->whereIn('title', ['Analytics', 'Аналитика', $parentTitle])->first();
            if (!$parent) {
                $maxOrder = (int) $menuModel::max('order');
                $parent = $menuModel::create([
                    'parent_id' => 0,
                    'order'     => $maxOrder + 1,
                    'title'     => $parentTitle,
                    'icon'      => 'icon-chart-line',
                    'uri'       => '',
                ]);
            }

            $order = (int) $menuModel::where('parent_id', $parent->id)->max('order');
            foreach ($items as $item) {
                $existing = $menuModel::where('uri', $item['uri'])->first();
                if ($existing) {
                    $existing->update([
                        'title' => $item['title'],
                        'icon'  => $item['icon'],
                    ]);
                } else {
                    $menuModel::create([
                        'parent_id' => $parent->id,
                        'order'     => ++$order,
                        'title'     => $item['title'],
                        'icon'      => $item['icon'],
                        'uri'       => $item['uri'],
                    ]);
                }
            }
        } else {
            $legacy = array_map(static fn (array $item) => [
                'title' => $item['title'],
                'path'  => $item['uri'],
                'uri'   => $item['uri'],
                'icon'  => $item['icon'],
            ], $items);
            parent::createMenu($parentTitle, '', 'icon-chart-line', 0, $legacy);
        }

        static::syncCompareMenuItem();

        parent::createPermission('Analytics Manager', 'ext.analytics', 'analytics*');
    }
}
