<?php

namespace LaveroAdmin\Admin\Analytics\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsContentSource;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsPageMetric;
use LaveroAdmin\Admin\Analytics\Services\ContentCorrelationService;
use LaveroAdmin\Admin\Analytics\Services\ContentSourceInspector;
use LaveroAdmin\Admin\Controllers\AdminController;
use LaveroAdmin\Admin\Form;
use LaveroAdmin\Admin\Grid;
use LaveroAdmin\Admin\Layout\Content;
use LaveroAdmin\Admin\Show;

/**
 * CRUD controller for registering Eloquent content sources with smart auto-discovery and live URL preview.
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
     * Render quick-add discovered models above the Content Sources grid.
     *
     * @param Content $content Layout content builder.
     *
     * @return Content
     */
    public function index(Content $content): Content
    {
        $inspector = app(ContentSourceInspector::class);
        $discovered = array_values(array_filter(
            $inspector->discoverModels(),
            static fn (array $m): bool => empty($m['registered'])
        ));

        $content->title($this->title())
            ->description(trans('lavero-admin-analytics::analytics.sources_desc'));

        if (!empty($discovered)) {
            $content->row(view('lavero-admin-analytics::partials.sources-quick-bar', [
                'models' => $discovered,
            ])->render());
        }

        return $content->body($this->grid());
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
     * Inspect an Eloquent model class via AJAX and return column/URL/pattern suggestions.
     *
     * @param Request                $request   Current HTTP request.
     * @param ContentSourceInspector $inspector Model inspector service.
     *
     * @return JsonResponse
     */
    public function inspect(Request $request, ContentSourceInspector $inspector): JsonResponse
    {
        $modelClass = (string) $request->input('model_class', '');

        return response()->json($inspector->inspectModel($modelClass));
    }

    /**
     * Preview resolved URLs and synced analytics matches for a draft Content Source configuration.
     *
     * @param Request                $request   Current HTTP request.
     * @param ContentSourceInspector $inspector Model inspector service.
     *
     * @return JsonResponse
     */
    public function preview(Request $request, ContentSourceInspector $inspector): JsonResponse
    {
        $config = [
            'model_class'   => (string) $request->input('model_class', ''),
            'url_pattern'   => (string) $request->input('url_pattern', ''),
            'title_column'  => (string) $request->input('title_column', 'title'),
            'slug_column'   => (string) $request->input('slug_column', 'slug'),
            'status_column' => (string) $request->input('status_column', ''),
            'status_value'  => (string) $request->input('status_value', ''),
        ];

        return response()->json($inspector->previewPattern($config, 6));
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

        $matchedCounts = $this->loadMatchedCounts();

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
        $grid->column('key', trans('lavero-admin-analytics::analytics.source_key'))
            ->display(fn ($v) => '<code class="la-code">' . e($v) . '</code>');
        $grid->column('model_class', trans('lavero-admin-analytics::analytics.source_model'))
            ->display(fn ($v) => '<code class="la-code small">' . e($v) . '</code>');
        $grid->column('url_pattern', trans('lavero-admin-analytics::analytics.source_url_pattern'))
            ->display(fn ($v) => '<code class="la-code small">' . e($v) . '</code>');
        $grid->column('__matched_pages', trans('lavero-admin-analytics::analytics.source_matched_pages'))
            ->display(function () use ($matchedCounts): string {
                $cls = (string) $this->model_class;
                if ($cls !== '' && class_exists($cls)) {
                    $morph = (new $cls())->getMorphClass();
                    $cnt = (int) ($matchedCounts[$morph] ?? $matchedCounts[$cls] ?? 0);
                    if ($cnt > 0) {
                        return '<span class="badge anl-badge-up">' . e(number_format($cnt)) . '</span>';
                    }
                }

                return '<span class="badge anl-badge-neutral">0</span>';
            });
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
        $show->field('is_active', trans('lavero-admin-analytics::analytics.status'))
            ->as(fn ($v) => $v ? trans('lavero-admin-analytics::analytics.status_on') : trans('lavero-admin-analytics::analytics.status_off'));

        return $show;
    }

    /**
     * Build the content source create/edit form with interactive auto-fill and live URL preview wizard.
     *
     * @return Form
     */
    protected function form(): Form
    {
        $form = new Form(new AnalyticsContentSource());
        $inspector = app(ContentSourceInspector::class);
        $discovered = $inspector->discoverModels();

        $prefill = [];
        $columns = [];
        $requestedModel = trim((string) request()->query('model', ''));
        if ($form->isCreating() && $requestedModel !== '') {
            $inspected = $inspector->inspectModel($requestedModel);
            if (!empty($inspected['ok'])) {
                $prefill = (array) ($inspected['suggestions'] ?? []);
                $columns = (array) ($inspected['columns'] ?? []);
            }
        }

        $form->topPanel(static function (Form $f) use ($discovered, $columns, $inspector): string {
            $cols = $columns;
            $currentModel = (string) ($f->model()->model_class ?? request()->query('model', ''));
            if (empty($cols) && $currentModel !== '') {
                $info = $inspector->inspectModel($currentModel);
                if (!empty($info['ok'])) {
                    $cols = (array) ($info['columns'] ?? []);
                }
            }

            return view('lavero-admin-analytics::partials.source-form-wizard', [
                'discovered'   => $discovered,
                'columns'      => $cols,
                'currentModel' => $currentModel,
            ])->render();
        }, [
            'key'      => 'lavero-analytics-source-wizard',
            'variant'  => 'muted',
            'priority' => 40,
        ]);

        $form->text('label', trans('lavero-admin-analytics::analytics.source_label'))
            ->required()
            ->default($prefill['label'] ?? '')
            ->placeholder(trans('lavero-admin-analytics::analytics.source_label_placeholder'));

        $form->text('key', trans('lavero-admin-analytics::analytics.source_key'))
            ->rules('required|alpha_dash|max:64')
            ->default($prefill['key'] ?? '')
            ->placeholder('posts');

        $form->text('model_class', trans('lavero-admin-analytics::analytics.source_model'))
            ->required()
            ->default($prefill['model_class'] ?? '')
            ->placeholder('App\\Models\\Post')
            ->help(trans('lavero-admin-analytics::analytics.source_model_help'));

        $form->text('url_pattern', trans('lavero-admin-analytics::analytics.source_url_pattern'))
            ->required()
            ->default($prefill['url_pattern'] ?? '')
            ->placeholder('/blog/{slug}')
            ->help(trans('lavero-admin-analytics::analytics.source_url_help'));

        $form->text('title_column', trans('lavero-admin-analytics::analytics.source_title_col'))
            ->default($prefill['title_column'] ?? 'title');
        $form->text('slug_column', trans('lavero-admin-analytics::analytics.source_slug_col'))
            ->default($prefill['slug_column'] ?? 'slug');
        $form->text('date_column', trans('lavero-admin-analytics::analytics.source_date_col'))
            ->default($prefill['date_column'] ?? '')
            ->placeholder('published_at');
        $form->text('status_column', trans('lavero-admin-analytics::analytics.source_status_col'))
            ->default($prefill['status_column'] ?? '')
            ->placeholder('is_published');
        $form->text('status_value', trans('lavero-admin-analytics::analytics.source_status_val'))
            ->default($prefill['status_value'] ?? '')
            ->placeholder('1');
        $form->text('admin_edit_pattern', trans('lavero-admin-analytics::analytics.source_edit_pattern'))
            ->default($prefill['admin_edit_pattern'] ?? '')
            ->placeholder('posts/{id}/edit')
            ->help(trans('lavero-admin-analytics::analytics.source_edit_help'));
        $form->switch('is_active', trans('lavero-admin-analytics::analytics.status'))->default(1);

        $form->saved(static function (): void {
            AnalyticsContentSource::flushCache();
            try {
                app(ContentCorrelationService::class)->matchAll();
            } catch (\Throwable) {
            }
        });

        return $form;
    }

    /**
     * Load count of distinct matched URL paths per linked Eloquent model type.
     *
     * @return array<string, int>
     */
    protected function loadMatchedCounts(): array
    {
        try {
            $conn = config('admin.database.connection') ?: config('database.default');
            $table = (new AnalyticsPageMetric())->getTable();
            if (!Schema::connection($conn)->hasTable($table)) {
                return [];
            }

            return DB::connection($conn)
                ->table($table)
                ->whereNotNull('model_type')
                ->where('model_type', '!=', '')
                ->select('model_type', DB::raw('COUNT(DISTINCT path_hash) as cnt'))
                ->groupBy('model_type')
                ->pluck('cnt', 'model_type')
                ->map(static fn ($v): int => (int) $v)
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
