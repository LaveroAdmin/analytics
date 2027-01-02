<?php

namespace LaveroAdmin\Admin\Analytics\Show;

use Illuminate\Database\Eloquent\Model;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Services\ContentCorrelationService;
use LaveroAdmin\Admin\Show\AbstractField;

/**
 * LaveroAdmin Show field displaying combined YM/GA metrics and a 30-day sparkline for a model.
 */
class AnalyticsShowField extends AbstractField
{
    /**
     * Allow rendered HTML output.
     *
     * @var bool
     */
    public $escape = false;

    /**
     * Disable default outer field border.
     *
     * @var bool
     */
    public $border = false;

    /**
     * Render the analytics summary block for the current model.
     *
     * @param mixed $arg Optional lookback days integer.
     *
     * @return string
     */
    public function render($arg = ''): string
    {
        $model = $this->model;
        if (!$model instanceof Model || !$model->exists) {
            return '<span class="text-muted">—</span>';
        }

        $days = is_numeric($arg) ? max(1, (int) $arg) : 30;
        $stats = app(ContentCorrelationService::class)->getStatsForModel($model, $days);

        if ($stats['path'] === null) {
            return '<span class="text-muted small">' . e(trans('lavero-admin-analytics::analytics.no_content_source_for_model')) . '</span>';
        }

        $sparkline = $this->buildSparklineSvg((array) ($stats['series'] ?? []));
        $deepDiveUrl = route('analytics.content.page', ['path' => $stats['path'], 'preset' => $days]);

        $html = '<div class="border rounded p-3" style="background-color: var(--code-bg, #f8fafc); border-color: var(--border-color, #e2e8f0) !important;">';
        $html .= '<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">';
        $html .= '<div class="small"><span class="text-muted">' . e(trans('lavero-admin-analytics::analytics.page_path')) . ':</span> <code class="la-code">' . e($stats['path']) . '</code></div>';
        $html .= '<a href="' . e($deepDiveUrl) . '" class="btn btn-xs btn-outline-primary text-nowrap">' . e(trans('lavero-admin-analytics::analytics.open_page_report')) . ' &rarr;</a>';
        $html .= '</div>';

        $html .= '<div class="row g-2 mb-3 text-center">';
        $cards = [
            [trans('lavero-admin-analytics::analytics.kpi_pageviews'), number_format((int) $stats['pageviews'])],
            [trans('lavero-admin-analytics::analytics.kpi_visits'), number_format((int) $stats['visits'])],
            [trans('lavero-admin-analytics::analytics.kpi_bounce_rate'), number_format((float) $stats['bounce_rate'], 1) . '%'],
            [trans('lavero-admin-analytics::analytics.kpi_conversions'), number_format((int) $stats['conversions'])],
        ];
        foreach ($cards as [$label, $val]) {
            $html .= '<div class="col-6 col-md-3"><div class="rounded border p-2" style="background-color: var(--card-bg, #fff);">';
            $html .= '<div class="text-muted small">' . e($label) . '</div>';
            $html .= '<div class="fw-bold fs-5">' . e($val) . '</div>';
            $html .= '</div></div>';
        }
        $html .= '</div>';

        $html .= '<div class="d-flex flex-wrap align-items-center justify-content-between gap-3">';
        $html .= '<div class="d-flex flex-wrap gap-2 small">';
        if (AnalyticsSetting::hasBothProviders()) {
            $html .= '<span class="badge" style="background-color:#FC3F1D;color:#fff;">YM: ' . e(number_format((int) $stats['ym_pageviews'])) . '</span>';
            $html .= '<span class="badge" style="background-color:#4285F4;color:#fff;">GA4: ' . e(number_format((int) $stats['ga_pageviews'])) . '</span>';
        }
        $html .= '<span class="text-muted">' . e(trans('lavero-admin-analytics::analytics.last_n_days', ['days' => $days])) . '</span>';
        $html .= '</div>';
        $html .= $sparkline;
        $html .= '</div></div>';

        return $html;
    }

    /**
     * Render a compact inline SVG sparkline.
     *
     * @param array<int, int|float> $values Series values.
     *
     * @return string
     */
    protected function buildSparklineSvg(array $values): string
    {
        if (empty($values)) {
            return '';
        }

        $w = 180;
        $h = 36;
        $max = max(1.0, (float) max($values));
        $count = count($values);
        $step = $count > 1 ? ($w / ($count - 1)) : $w;
        $points = [];

        foreach ($values as $i => $v) {
            $x = round($i * $step, 1);
            $y = round($h - (((float) $v / $max) * ($h - 4)) - 2, 1);
            $points[] = "{$x},{$y}";
        }

        $polyline = implode(' ', $points);

        return '<svg width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '" aria-hidden="true">'
            . '<polyline fill="none" stroke="#10b981" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" points="' . $polyline . '"/>'
            . '</svg>';
    }
}
