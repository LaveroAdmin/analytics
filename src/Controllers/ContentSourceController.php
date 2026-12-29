<?php

namespace LaveroAdmin\Admin\Analytics\Controllers;

use Illuminate\Http\RedirectResponse;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsContentSource;
use LaveroAdmin\Admin\Analytics\Services\ContentCorrelationService;
use LaveroAdmin\Admin\Controllers\AdminController;
use LaveroAdmin\Admin\Form;
use LaveroAdmin\Admin\Grid;
use LaveroAdmin\Admin\Show;

/**
 * CRUD controller for registering Eloquent content sources correlated with analytics.
 */
class ContentSourceController extends AdminController
{
    /**
     * Resolve localized page title.
     *
     * @return string
     */
    protected function title(): string
    {
        return trans('lavero-admin-analytics::analytics.sources_title');
    }

    /**
     * Trigger re-matching of all stored page metrics against active content sources.
     *
     * @param ContentCorrelationService $contentService Content correlation service.
     *
     * @return RedirectResponse
     */
    public function rematch(ContentCorrelationService $contentService): RedirectResponse
    {
        $stats = $contentService->matchAll();
        admin_toastr(
            trans('lavero-admin-analytics::analytics.rematch_done', [
                'scanned' => $stats['items_scanned'],
                'updated' => $stats['rows_updated'],
            ]),
            'success'
        );

        return redirect()->route('analytics.sources.index');
    }

    /**
     * Build the content sources grid.
     *
     * @return Grid
     */
    protected function grid(): Grid
    {
        $grid = new Grid(new AnalyticsContentSource());
        $grid->model()->orderBy('label');

        $grid->tools(static function (Grid\Tools $tools): void {
            $url = route('analytics.sources.rematch');
            $csrf = csrf_field();
            $label = e(trans('lavero-admin-analytics::analytics.rematch_btn'));
            $tools->append(
                '<form method="POST" action="' . e($url) . '" class="d-inline-block ms-2">'
                . $csrf
                . '<button type="submit" class="btn btn-sm btn-outline-primary"><i class="icon-sync me-1"></i>' . $label . '</button>'
                . '</form>'
            );
        });

        $grid->column('id', 'ID')->sortable();
        $grid->column('label', trans('lavero-admin-analytics::analytics.source_label'))->sortable();
        $grid->column('key', trans('lavero-admin-analytics::analytics.source_key'))->display(fn ($v) => '<code>' . e($v) . '</code>');
        $grid->column('model_class', trans('lavero-admin-analytics::analytics.source_model'))->display(fn ($v) => '<code class="small">' . e($v) . '</code>');
        $grid->column('url_pattern', trans('lavero-admin-analytics::analytics.source_url_pattern'))->display(fn ($v) => '<code class="small">' . e($v) . '</code>');
        $grid->column('is_active', trans('lavero-admin-analytics::analytics.status'))->switch();

        return $grid;
    }

    /**
     * Build the content source detail view.
     *
     * @param mixed $id Record primary key.
     *
     * @return Show
     */
    protected function detail($id): Show
    {
        $show = new Show(AnalyticsContentSource::findOrFail($id));
        $show->field('id', 'ID');
        $show->field('key', trans('lavero-admin-analytics::analytics.source_key'));
        $show->field('label', trans('lavero-admin-analytics::analytics.source_label'));
        $show->field('model_class', trans('lavero-admin-analytics::analytics.source_model'));
        $show->field('url_pattern', trans('lavero-admin-analytics::analytics.source_url_pattern'));
        $show->field('title_column', trans('lavero-admin-analytics::analytics.source_title_col'));
        $show->field('slug_column', trans('lavero-admin-analytics::analytics.source_slug_col'));
        $show->field('date_column', trans('lavero-admin-analytics::analytics.source_date_col'));
        $show->field('status_column', trans('lavero-admin-analytics::analytics.source_status_col'));
        $show->field('status_value', trans('lavero-admin-analytics::analytics.source_status_val'));
        $show->field('admin_edit_pattern', trans('lavero-admin-analytics::analytics.source_edit_pattern'));
        $show->field('is_active', trans('lavero-admin-analytics::analytics.status'))->as(fn ($v) => $v ? 'ON' : 'OFF');

        return $show;
    }

    /**
     * Build the content source create/edit form.
     *
     * @return Form
     */
    protected function form(): Form
    {
        $form = new Form(new AnalyticsContentSource());
        $discovered = $this->discoverAppModels();

        $form->text('label', trans('lavero-admin-analytics::analytics.source_label'))
            ->required()
            ->placeholder('Blog Posts');
        $form->text('key', trans('lavero-admin-analytics::analytics.source_key'))
            ->rules('required|alpha_dash|max:64')
            ->placeholder('posts');

        $modelHelp = trans('lavero-admin-analytics::analytics.source_model_help');
        if (!empty($discovered)) {
            $modelHelp .= ' Detected: ' . implode(', ', array_slice($discovered, 0, 8));
        }

        $form->text('model_class', trans('lavero-admin-analytics::analytics.source_model'))
            ->required()
            ->placeholder('App\\Models\\Post')
            ->help($modelHelp);

        $form->text('url_pattern', trans('lavero-admin-analytics::analytics.source_url_pattern'))
            ->required()
            ->placeholder('/blog/{slug}')
            ->help(trans('lavero-admin-analytics::analytics.source_url_help'));

        $form->text('title_column', trans('lavero-admin-analytics::analytics.source_title_col'))->default('title');
        $form->text('slug_column', trans('lavero-admin-analytics::analytics.source_slug_col'))->default('slug');
        $form->text('date_column', trans('lavero-admin-analytics::analytics.source_date_col'))->placeholder('published_at');
        $form->text('status_column', trans('lavero-admin-analytics::analytics.source_status_col'))->placeholder('is_published');
        $form->text('status_value', trans('lavero-admin-analytics::analytics.source_status_val'))->placeholder('1');
        $form->text('admin_edit_pattern', trans('lavero-admin-analytics::analytics.source_edit_pattern'))
            ->placeholder('posts/{id}/edit')
            ->help(trans('lavero-admin-analytics::analytics.source_edit_help'));
        $form->switch('is_active', trans('lavero-admin-analytics::analytics.status'))->default(1);

        return $form;
    }

    /**
     * Auto-discover Eloquent model classes located under `app/Models`.
     *
     * @return array<int, string>
     */
    protected function discoverAppModels(): array
    {
        $modelsDir = app_path('Models');
        if (!is_dir($modelsDir)) {
            return [];
        }

        $found = [];
        $files = glob($modelsDir . '/*.php') ?: [];
        foreach ($files as $file) {
            $class = 'App\\Models\\' . pathinfo($file, PATHINFO_FILENAME);
            if (class_exists($class)) {
                $found[] = $class;
            }
        }

        return $found;
    }
}
