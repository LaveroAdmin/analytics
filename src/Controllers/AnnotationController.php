<?php

namespace LaveroAdmin\Admin\Analytics\Controllers;

use LaveroAdmin\Admin\Analytics\Models\AnalyticsAnnotation;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsPageMetric;
use LaveroAdmin\Admin\Controllers\AdminController;
use LaveroAdmin\Admin\Facades\Admin;
use LaveroAdmin\Admin\Form;
use LaveroAdmin\Admin\Grid;
use LaveroAdmin\Admin\Layout\Content;
use LaveroAdmin\Admin\Show;

/**
 * CRUD controller for chart event annotations (releases, SEO updates, campaigns, incidents).
 */
class AnnotationController extends AdminController
{
    /**
     * Resolve localized page title.
     *
     * @return string
     */
    protected function title(): string
    {
        return trans('lavero-admin-analytics::analytics.annotations_title');
    }

    /**
     * Render the annotations list with shared analytics navigation tabs.
     *
     * @param Content $content Layout content builder.
     *
     * @return Content
     */
    public function index(Content $content): Content
    {
        $this->renderNavHeader($content);

        return parent::index($content);
    }

    /**
     * Render the annotation detail page with shared analytics navigation tabs.
     *
     * @param mixed   $id      Record primary key.
     * @param Content $content Layout content builder.
     *
     * @return Content
     */
    public function show($id, Content $content): Content
    {
        $this->renderNavHeader($content);

        return parent::show($id, $content);
    }

    /**
     * Render the annotation edit form with shared analytics navigation tabs.
     *
     * @param mixed   $id      Record primary key.
     * @param Content $content Layout content builder.
     *
     * @return Content
     */
    public function edit($id, Content $content): Content
    {
        $this->renderNavHeader($content);

        return parent::edit($id, $content);
    }

    /**
     * Render the annotation create form with shared analytics navigation tabs.
     *
     * @param Content $content Layout content builder.
     *
     * @return Content
     */
    public function create(Content $content): Content
    {
        $this->renderNavHeader($content);

        return parent::create($content);
    }

    /**
     * Append shared analytics styles and navigation tabs to the layout.
     *
     * @param Content $content Layout content builder.
     *
     * @return void
     */
    protected function renderNavHeader(Content $content): void
    {
        $content->row(
            view('lavero-admin-analytics::partials.styles')->render()
            . view('lavero-admin-analytics::partials.nav', ['active' => 'annotations'])->render()
        );
    }

    /**
     * Build the annotations grid.
     *
     * @return Grid
     */
    protected function grid(): Grid
    {
        $grid = new Grid(new AnalyticsAnnotation());
        $grid->model()->orderByDesc('event_date');

        $grid->column('event_date', trans('lavero-admin-analytics::analytics.annotation_date'))
            ->display(fn ($v) => $v ? e(substr((string) $v, 0, 10)) : '—')
            ->sortable();
        $grid->column('title', trans('lavero-admin-analytics::analytics.annotation_title'))->sortable();
        $grid->column('category', trans('lavero-admin-analytics::analytics.category'))->display(function ($v) {
            $color = e($this->color ?: AnalyticsAnnotation::colorForCategory((string) $v));
            $key = 'lavero-admin-analytics::analytics.cat_' . (string) $v;
            $label = trans($key);
            $text = $label !== $key ? $label : ucfirst((string) $v);

            return '<span class="badge" style="background-color:' . $color . ';color:#fff;">' . e($text) . '</span>';
        });
        $grid->column('url_path', trans('lavero-admin-analytics::analytics.page_path'))->display(fn ($v) => $v ? '<code class="la-code">' . e($v) . '</code>' : '—');
        $grid->column('notes', trans('lavero-admin-analytics::analytics.notes'))->limit(80);

        return $grid;
    }

    /**
     * Build the annotation detail view.
     *
     * @param mixed $id Record primary key.
     *
     * @return Show
     */
    protected function detail($id): Show
    {
        $show = new Show(AnalyticsAnnotation::findOrFail($id));
        $show->field('event_date', trans('lavero-admin-analytics::analytics.annotation_date'));
        $show->field('title', trans('lavero-admin-analytics::analytics.annotation_title'));
        $show->field('category', trans('lavero-admin-analytics::analytics.category'))->as(function ($v) {
            $key = 'lavero-admin-analytics::analytics.cat_' . (string) $v;
            $label = trans($key);

            return $label !== $key ? $label : ucfirst((string) $v);
        });
        $show->field('color', trans('lavero-admin-analytics::analytics.annotation_color'));
        $show->field('url_path', trans('lavero-admin-analytics::analytics.page_path'));
        $show->field('notes', trans('lavero-admin-analytics::analytics.notes'));

        return $show;
    }

    /**
     * Build the annotation create/edit form.
     *
     * @return Form
     */
    protected function form(): Form
    {
        $form = new Form(new AnalyticsAnnotation());

        $form->date('event_date', trans('lavero-admin-analytics::analytics.annotation_date'))
            ->default(now()->format('Y-m-d'))
            ->required();
        $form->text('title', trans('lavero-admin-analytics::analytics.annotation_title'))->required();
        $form->select('category', trans('lavero-admin-analytics::analytics.category'))
            ->options([
                'release'  => trans('lavero-admin-analytics::analytics.cat_release'),
                'seo'      => trans('lavero-admin-analytics::analytics.cat_seo'),
                'campaign' => trans('lavero-admin-analytics::analytics.cat_campaign'),
                'content'  => trans('lavero-admin-analytics::analytics.cat_content'),
                'incident' => trans('lavero-admin-analytics::analytics.cat_incident'),
                'other'    => trans('lavero-admin-analytics::analytics.cat_other'),
            ])
            ->default('release')
            ->required();
        $form->color('color', trans('lavero-admin-analytics::analytics.annotation_color'))->default('#3b82f6');
        $form->text('url_path', trans('lavero-admin-analytics::analytics.page_path'))
            ->placeholder('/blog/new-feature');
        $form->textarea('notes', trans('lavero-admin-analytics::analytics.notes'));

        $form->saving(static function (Form $form): void {
            if (!empty($form->url_path)) {
                $form->url_path = AnalyticsPageMetric::normalizePath((string) $form->url_path);
            }
            if (empty($form->color)) {
                $form->color = AnalyticsAnnotation::colorForCategory((string) $form->category);
            }
            if ($form->isCreating()) {
                $userId = Admin::user()?->getKey();
                $form->model()->created_by = is_numeric($userId) ? (int) $userId : null;
            }
        });

        return $form;
    }
}
