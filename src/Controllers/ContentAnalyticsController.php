<?php

namespace LaveroAdmin\Admin\Analytics\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Services\CombinedMetricsService;
use LaveroAdmin\Admin\Analytics\Services\ContentCorrelationService;
use LaveroAdmin\Admin\Facades\Admin;
use LaveroAdmin\Admin\Layout\Content;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Content Analytics controller correlating Eloquent models with YM & GA4 metrics.
 */
class ContentAnalyticsController extends Controller
{
    /**
     * Render the Content Analytics report.
     *
     * @param Request                   $request        Current HTTP request.
     * @param CombinedMetricsService    $metrics        Period resolver service.
     * @param ContentCorrelationService $contentService Content correlation service.
     *
     * @return Content
     */
    public function index(
        Request $request,
        CombinedMetricsService $metrics,
        ContentCorrelationService $contentService
    ): Content {
        $period = $metrics->resolvePeriod(
            $request->query('preset', AnalyticsSetting::getInt('default_period', 30)),
            $request->query('from'),
            $request->query('to')
        );

        $filters = [
            'source'   => $request->query('source', ''),
            'view'     => $request->query('view', 'ranked'),
            'mode'     => $metrics->resolveMode($request->query('mode', 'combined')),
            'strategy' => $metrics->resolveStrategy($request->query('strategy')),
            'q'        => $request->query('q', ''),
        ];

        $report = $contentService->getContentReport($period['from'], $period['to'], $filters);
        $ymEnabled = AnalyticsSetting::isProviderEnabled('yandex');
        $gaEnabled = AnalyticsSetting::isProviderEnabled('google');

        $descKey = 'content_desc';
        if ($ymEnabled && !$gaEnabled) {
            $descKey = 'content_desc_yandex';
        } elseif ($gaEnabled && !$ymEnabled) {
            $descKey = 'content_desc_google';
        }

        return Admin::content(static function (Content $content) use ($report, $filters, $descKey): void {
            $content->header(trans('lavero-admin-analytics::analytics.content_title'));
            $content->description(trans('lavero-admin-analytics::analytics.' . $descKey));
            $content->body(view('lavero-admin-analytics::content', [
                'report'  => $report,
                'filters' => $filters,
            ])->render());
        });
    }

    /**
     * Render a detailed analytics deep-dive for a single URL path.
     *
     * @param Request                   $request        Current HTTP request.
     * @param CombinedMetricsService    $metrics        Period resolver service.
     * @param ContentCorrelationService $contentService Content correlation service.
     *
     * @return Content
     */
    public function pageDetail(
        Request $request,
        CombinedMetricsService $metrics,
        ContentCorrelationService $contentService
    ): Content {
        $path = (string) $request->query('path', '/');
        $period = $metrics->resolvePeriod(
            $request->query('preset', AnalyticsSetting::getInt('default_period', 30)),
            $request->query('from'),
            $request->query('to')
        );
        $strategy = $metrics->resolveStrategy($request->query('strategy'));

        $detail = $contentService->getPageDetail($path, $period['from'], $period['to'], $strategy);

        return Admin::content(static function (Content $content) use ($detail): void {
            $content->header(trans('lavero-admin-analytics::analytics.page_detail_title'));
            $content->description($detail['path']);
            $content->body(view('lavero-admin-analytics::page-detail', [
                'detail' => $detail,
            ])->render());
        });
    }

    /**
     * Re-run content model matching across all active content sources.
     *
     * @param ContentCorrelationService $contentService Content correlation service.
     *
     * @return JsonResponse
     */
    public function rematch(ContentCorrelationService $contentService): JsonResponse
    {
        $stats = $contentService->matchAll();

        return response()->json([
            'ok'      => true,
            'stats'   => $stats,
            'message' => trans('lavero-admin-analytics::analytics.rematch_done', [
                'scanned' => $stats['items_scanned'],
                'updated' => $stats['rows_updated'],
            ]),
        ]);
    }

    /**
     * Export the active Content Analytics report view as CSV.
     *
     * @param Request                   $request        Current HTTP request.
     * @param CombinedMetricsService    $metrics        Period resolver service.
     * @param ContentCorrelationService $contentService Content correlation service.
     *
     * @return StreamedResponse
     */
    public function exportCsv(
        Request $request,
        CombinedMetricsService $metrics,
        ContentCorrelationService $contentService
    ): StreamedResponse {
        $period = $metrics->resolvePeriod(
            $request->query('preset', AnalyticsSetting::getInt('default_period', 30)),
            $request->query('from'),
            $request->query('to')
        );
        $filters = [
            'source'   => $request->query('source', ''),
            'view'     => $request->query('view', 'ranked'),
            'mode'     => $metrics->resolveMode($request->query('mode', 'combined')),
            'strategy' => $metrics->resolveStrategy($request->query('strategy')),
            'q'        => $request->query('q', ''),
        ];
        $report = $contentService->getContentReport($period['from'], $period['to'], $filters);

        $filename = "analytics-content-{$filters['view']}-{$period['from']}-{$period['to']}.csv";
        $bothEnabled = AnalyticsSetting::hasBothProviders();

        return response()->streamDownload(static function () use ($report, $bothEnabled): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            if ($bothEnabled) {
                fputcsv($out, ['source', 'title', 'path', 'published_at', 'pageviews', 'ym_pageviews', 'ga_pageviews', 'visits', 'bounce_rate', 'avg_duration', 'conversions', 'trend_pct']);
            } else {
                fputcsv($out, ['source', 'title', 'path', 'published_at', 'pageviews', 'visits', 'bounce_rate', 'avg_duration', 'conversions', 'trend_pct']);
            }
            foreach ($report['rows'] as $row) {
                if ($bothEnabled) {
                    fputcsv($out, [
                        $row['source_label'],
                        $row['title'],
                        $row['path'],
                        $row['published_at'],
                        $row['pageviews'],
                        $row['ym_pageviews'],
                        $row['ga_pageviews'],
                        $row['visits'],
                        $row['bounce_rate'],
                        $row['avg_duration'],
                        $row['conversions'],
                        $row['trend']['pct'] ?? 0,
                    ]);
                } else {
                    fputcsv($out, [
                        $row['source_label'],
                        $row['title'],
                        $row['path'],
                        $row['published_at'],
                        $row['pageviews'],
                        $row['visits'],
                        $row['bounce_rate'],
                        $row['avg_duration'],
                        $row['conversions'],
                        $row['trend']['pct'] ?? 0,
                    ]);
                }
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
