<?php

namespace LaveroAdmin\Admin\Analytics\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsDimensionMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsGoal;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Services\AnalyticsSyncService;
use LaveroAdmin\Admin\Analytics\Services\CombinedMetricsService;
use LaveroAdmin\Admin\Controllers\AdminController;
use LaveroAdmin\Admin\Form;
use LaveroAdmin\Admin\Grid;
use LaveroAdmin\Admin\Layout\Content;
use LaveroAdmin\Admin\Show;

/**
 * CRUD and combined conversion report controller for unified analytics goals.
 */
class GoalController extends AdminController
{
    /**
     * Resolve localized page title.
     *
     * @return string
     */
    protected function title(): string
    {
        return trans('lavero-admin-analytics::analytics.goals_title');
    }

    /**
     * Display combined conversions report above the unified goals CRUD grid.
     *
     * @param Content $content Layout content builder.
     *
     * @return Content
     */
    public function index(Content $content): Content
    {
        $request = request();
        $metrics = app(CombinedMetricsService::class);
        $period = $metrics->resolvePeriod(
            $request->query('preset', AnalyticsSetting::getInt('default_period', 30)),
            $request->query('from'),
            $request->query('to')
        );
        $mode = $metrics->resolveMode($request->query('mode', 'combined'));
        $report = $metrics->getGoalsReport($period['from'], $period['to'], $mode);

        $ymEnabled = AnalyticsSetting::isProviderEnabled('yandex');
        $gaEnabled = AnalyticsSetting::isProviderEnabled('google');
        $descKey = 'goals_desc';
        if ($ymEnabled && !$gaEnabled) {
            $descKey = 'goals_desc_yandex';
        } elseif ($gaEnabled && !$ymEnabled) {
            $descKey = 'goals_desc_google';
        }

        return $content
            ->title($this->title())
            ->description(trans('lavero-admin-analytics::analytics.' . $descKey))
            ->row(view('lavero-admin-analytics::goals', ['report' => $report])->render())
            ->body($this->grid());
    }

    /**
     * Import Yandex Metrika counter goals into the local mapping table.
     *
     * @param AnalyticsSyncService $syncService Sync service.
     *
     * @return RedirectResponse
     */
    public function importYandex(AnalyticsSyncService $syncService): RedirectResponse
    {
        $res = $syncService->importYandexGoals();

        if ($res['ok']) {
            admin_toastr(
                trans('lavero-admin-analytics::analytics.goals_imported_ok', ['count' => $res['imported']]),
                'success'
            );
        } else {
            admin_toastr((string) ($res['error'] ?: 'Import failed.'), 'error');
        }

        return redirect()->route('analytics.goals.index');
    }

    /**
     * Build the goals mapping grid.
     *
     * @return Grid
     */
    protected function grid(): Grid
    {
        $grid = new Grid(new AnalyticsGoal());
        $grid->model()->orderBy('name');

        $ymEnabled = AnalyticsSetting::isProviderEnabled('yandex');
        $gaEnabled = AnalyticsSetting::isProviderEnabled('google');
        $showYm = $ymEnabled || !$gaEnabled;
        $showGa = $gaEnabled || !$ymEnabled;

        if ($ymEnabled) {
            $grid->tools(static function (Grid\Tools $tools): void {
                $importUrl = route('analytics.goals.import-yandex');
                $csrf = csrf_field();
                $label = e(trans('lavero-admin-analytics::analytics.import_ym_goals_btn'));
                $tools->append(
                    '<form method="POST" action="' . e($importUrl) . '" class="d-inline-block ms-2">'
                    . $csrf
                    . '<button type="submit" class="btn btn-sm btn-outline-primary"><i class="icon-sync me-1"></i>' . $label . '</button>'
                    . '</form>'
                );
            });
        }

        $grid->column('id', 'ID')->sortable();
        $grid->column('name', trans('lavero-admin-analytics::analytics.goal_name'))->sortable();
        $grid->column('slug', trans('lavero-admin-analytics::analytics.goal_slug'))
            ->display(fn ($v) => $v !== null && $v !== '' ? '<code class="la-code">' . e((string) $v) . '</code>' : '—');
        $grid->column('category', trans('lavero-admin-analytics::analytics.category'))
            ->display(fn ($v) => $v ? '<span class="badge anl-badge-neutral">' . e(AnalyticsDimensionMetric::translateGoalCategory((string) $v)) . '</span>' : '—');
        if ($showYm) {
            $grid->column('yandex_goal_id', trans('lavero-admin-analytics::analytics.col_ym_goal_id'))
                ->display(fn ($v) => $v ? '<code class="la-code">' . e($v) . '</code>' : '—');
            $grid->column('yandex_goal_target', trans('lavero-admin-analytics::analytics.col_ym_target'))
                ->display(fn ($v) => $v ? '<code class="la-code">' . e($v) . '</code>' : '—');
        }
        if ($showGa) {
            $grid->column('ga4_event_name', trans('lavero-admin-analytics::analytics.col_ga4_event'))
                ->display(fn ($v) => $v ? '<code class="la-code">' . e($v) . '</code>' : '—');
        }
        $grid->column('default_value', trans('lavero-admin-analytics::analytics.goal_value'));
        $grid->column('is_active', trans('lavero-admin-analytics::analytics.status'))->switch();

        return $grid;
    }

    /**
     * Build the goal detail view.
     *
     * @param mixed $id Record primary key.
     *
     * @return Show
     */
    protected function detail($id): Show
    {
        $ymEnabled = AnalyticsSetting::isProviderEnabled('yandex');
        $gaEnabled = AnalyticsSetting::isProviderEnabled('google');
        $showYm = $ymEnabled || !$gaEnabled;
        $showGa = $gaEnabled || !$ymEnabled;

        $show = new Show(AnalyticsGoal::findOrFail($id));
        $show->field('id', 'ID');
        $show->field('name', trans('lavero-admin-analytics::analytics.goal_name'));
        $show->field('slug', trans('lavero-admin-analytics::analytics.goal_slug'));
        if ($showYm) {
            $show->field('yandex_goal_id', trans('lavero-admin-analytics::analytics.col_ym_goal_id'));
            $show->field('yandex_goal_target', trans('lavero-admin-analytics::analytics.col_ym_target'));
        }
        if ($showGa) {
            $show->field('ga4_event_name', trans('lavero-admin-analytics::analytics.col_ga4_event'));
        }
        $show->field('default_value', trans('lavero-admin-analytics::analytics.goal_value'));
        $show->field('category', trans('lavero-admin-analytics::analytics.category'))
            ->as(fn ($v) => AnalyticsDimensionMetric::translateGoalCategory((string) $v));
        $show->field('description', trans('lavero-admin-analytics::analytics.description'));
        $show->field('is_active', trans('lavero-admin-analytics::analytics.status'))
            ->as(fn ($v) => $v ? trans('lavero-admin-analytics::analytics.status_on') : trans('lavero-admin-analytics::analytics.status_off'));

        return $show;
    }

    /**
     * Build the goal create/edit form.
     *
     * @return Form
     */
    protected function form(): Form
    {
        $ymEnabled = AnalyticsSetting::isProviderEnabled('yandex');
        $gaEnabled = AnalyticsSetting::isProviderEnabled('google');
        $showYm = $ymEnabled || !$gaEnabled;
        $showGa = $gaEnabled || !$ymEnabled;

        $form = new Form(new AnalyticsGoal());

        $form->text('name', trans('lavero-admin-analytics::analytics.goal_name'))->required();
        $form->text('slug', trans('lavero-admin-analytics::analytics.goal_slug'))
            ->rules('required|alpha_dash|max:80')
            ->help(trans('lavero-admin-analytics::analytics.goal_slug_help'));
        if ($showYm) {
            $form->text('yandex_goal_id', trans('lavero-admin-analytics::analytics.col_ym_goal_id'))
                ->help(trans('lavero-admin-analytics::analytics.goal_ym_id_help'));
            $form->text('yandex_goal_target', trans('lavero-admin-analytics::analytics.col_ym_target'))
                ->help(trans('lavero-admin-analytics::analytics.goal_ym_target_help'));
        }
        if ($showGa) {
            $form->text('ga4_event_name', trans('lavero-admin-analytics::analytics.col_ga4_event'))
                ->help(trans('lavero-admin-analytics::analytics.goal_ga4_help'));
        }
        $form->decimal('default_value', trans('lavero-admin-analytics::analytics.goal_value'))->default(0);
        $form->text('category', trans('lavero-admin-analytics::analytics.category'));
        $form->textarea('description', trans('lavero-admin-analytics::analytics.description'));
        $form->switch('is_active', trans('lavero-admin-analytics::analytics.status'))->default(1);

        return $form;
    }
}
