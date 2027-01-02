<?php

namespace LaveroAdmin\Admin\Analytics\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Services\CombinedMetricsService;
use LaveroAdmin\Admin\Facades\Admin;
use LaveroAdmin\Admin\Layout\Content;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Side-by-side Yandex Metrika vs Google Analytics 4 comparison controller.
 */
class CompareController extends Controller
{
    /**
     * Render the YM vs GA comparison screen.
     *
     * @param Request                $request Current HTTP request.
     * @param CombinedMetricsService $metrics Combined metrics service.
     *
     * @return Content|RedirectResponse
     */
    public function index(Request $request, CombinedMetricsService $metrics): Content|RedirectResponse
    {
        if (!AnalyticsSetting::hasBothProviders()) {
            admin_toastr(trans('lavero-admin-analytics::analytics.compare_requires_both'), 'info');

            return redirect()->route('analytics.overview');
        }

        $period = $metrics->resolvePeriod(
            $request->query('preset', AnalyticsSetting::getInt('default_period', 30)),
            $request->query('from'),
            $request->query('to')
        );
        $strategy = $metrics->resolveStrategy($request->query('strategy'));
        $data = $metrics->getComparisonData($period['from'], $period['to'], $strategy);

        return Admin::content(static function (Content $content) use ($data): void {
            $content->header(trans('lavero-admin-analytics::analytics.compare_title'));
            $content->description(trans('lavero-admin-analytics::analytics.compare_desc'));
            $content->body(view('lavero-admin-analytics::compare', [
                'data' => $data,
            ])->render());
        });
    }

    /**
     * Export the YM vs GA comparison matrix and page discrepancies as CSV.
     *
     * @param Request                $request Current HTTP request.
     * @param CombinedMetricsService $metrics Combined metrics service.
     *
     * @return StreamedResponse|RedirectResponse
     */
    public function exportCsv(Request $request, CombinedMetricsService $metrics): StreamedResponse|RedirectResponse
    {
        if (!AnalyticsSetting::hasBothProviders()) {
            admin_toastr(trans('lavero-admin-analytics::analytics.compare_requires_both'), 'info');

            return redirect()->route('analytics.overview');
        }

        $period = $metrics->resolvePeriod(
            $request->query('preset', AnalyticsSetting::getInt('default_period', 30)),
            $request->query('from'),
            $request->query('to')
        );
        $strategy = $metrics->resolveStrategy($request->query('strategy'));
        $data = $metrics->getComparisonData($period['from'], $period['to'], $strategy);

        $filename = "analytics-compare-{$period['from']}-{$period['to']}.csv";

        return response()->streamDownload(static function () use ($data): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['metric', 'yandex', 'google', 'combined', 'diff_ym_minus_ga', 'discrepancy_pct']);
            foreach ($data['matrix'] as $row) {
                fputcsv($out, [
                    $row['metric'],
                    $row['yandex'],
                    $row['google'],
                    $row['combined'],
                    $row['diff'],
                    $row['discrepancy'],
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
