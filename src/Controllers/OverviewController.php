<?php

namespace LaveroAdmin\Admin\Analytics\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsAnnotation;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsPageMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Services\AnalyticsSyncService;
use LaveroAdmin\Admin\Analytics\Services\CombinedMetricsService;
use LaveroAdmin\Admin\Analytics\Services\GoogleAnalyticsClient;
use LaveroAdmin\Admin\Analytics\Services\YandexMetrikaClient;
use LaveroAdmin\Admin\Facades\Admin;
use LaveroAdmin\Admin\Layout\Content;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Main combined analytics dashboard controller for Yandex Metrika & Google Analytics 4.
 */
class OverviewController extends Controller
{
    /**
     * Display the combined analytics overview dashboard.
     *
     * @param Request                $request Current HTTP request.
     * @param CombinedMetricsService $metrics Combined metrics service.
     * @param YandexMetrikaClient    $yandex  Yandex Metrika client.
     * @param GoogleAnalyticsClient  $google  Google Analytics 4 client.
     *
     * @return Content
     */
    public function index(
        Request $request,
        CombinedMetricsService $metrics,
        YandexMetrikaClient $yandex,
        GoogleAnalyticsClient $google
    ): Content {
        $period = $metrics->resolvePeriod(
            $request->query('preset', AnalyticsSetting::getInt('default_period', 30)),
            $request->query('from'),
            $request->query('to')
        );
        $mode = $metrics->resolveMode($request->query('mode', 'combined'));
        $strategy = $metrics->resolveStrategy($request->query('strategy'));

        $data = $metrics->getOverviewData($period['from'], $period['to'], $mode, $strategy);
        $ymEnabled = AnalyticsSetting::isProviderEnabled('yandex');
        $gaEnabled = AnalyticsSetting::isProviderEnabled('google');

        $descKey = 'overview_desc';
        if ($ymEnabled && !$gaEnabled) {
            $descKey = 'overview_desc_yandex';
        } elseif ($gaEnabled && !$ymEnabled) {
            $descKey = 'overview_desc_google';
        }

        return Admin::content(static function (Content $content) use ($data, $yandex, $google, $ymEnabled, $gaEnabled, $descKey): void {
            $content->header(trans('lavero-admin-analytics::analytics.overview_title'));
            $content->description(trans('lavero-admin-analytics::analytics.' . $descKey));
            $content->body(view('lavero-admin-analytics::overview', [
                'data'             => $data,
                'yandexEnabled'    => $ymEnabled,
                'googleEnabled'    => $gaEnabled,
                'yandexConfigured' => $ymEnabled && $yandex->isConfigured(),
                'googleConfigured' => $gaEnabled && $google->isConfigured(),
            ])->render());
        });
    }

    /**
     * Trigger an on-demand API synchronization via AJAX.
     *
     * @param Request              $request     Current HTTP request.
     * @param AnalyticsSyncService $syncService Sync service.
     *
     * @return JsonResponse
     */
    public function sync(Request $request, AnalyticsSyncService $syncService): JsonResponse
    {
        $provider = (string) $request->input('provider', 'all');
        $from = $request->input('from') ? (string) $request->input('from') : null;
        $to = $request->input('to') ? (string) $request->input('to') : null;

        $log = $syncService->sync($provider, $from, $to, 'manual');

        return response()->json([
            'ok'          => in_array($log->status, ['success', 'partial'], true),
            'status'      => $log->status,
            'rows_synced' => $log->rows_synced,
            'duration_ms' => $log->duration_ms,
            'message'     => $log->message,
            'details'     => $log->details,
        ]);
    }

    /**
     * Fetch GA4 realtime active users via AJAX.
     *
     * @param GoogleAnalyticsClient $google Google Analytics 4 client.
     *
     * @return JsonResponse
     */
    public function realtime(GoogleAnalyticsClient $google): JsonResponse
    {
        return response()->json($google->fetchRealtime());
    }

    /**
     * Quickly create a chart annotation directly from the dashboard.
     *
     * @param Request $request Current HTTP request.
     *
     * @return JsonResponse
     */
    public function quickAnnotation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_date' => 'required|date',
            'title'      => 'required|string|max:180',
            'category'   => 'nullable|string|in:release,seo,campaign,content,incident,other',
            'notes'      => 'nullable|string|max:1000',
            'url_path'   => 'nullable|string|max:500',
        ]);

        $category = (string) ($validated['category'] ?? 'release');
        $urlPath = !empty($validated['url_path'])
            ? AnalyticsPageMetric::normalizePath((string) $validated['url_path'])
            : null;

        $userId = Admin::user()?->getKey();

        $annotation = AnalyticsAnnotation::create([
            'event_date' => $validated['event_date'],
            'title'      => $validated['title'],
            'category'   => $category,
            'color'      => AnalyticsAnnotation::colorForCategory($category),
            'notes'      => $validated['notes'] ?? null,
            'url_path'   => $urlPath,
            'created_by' => is_numeric($userId) ? (int) $userId : null,
        ]);

        return response()->json([
            'ok'         => true,
            'annotation' => [
                'id'       => $annotation->id,
                'date'     => $annotation->event_date?->format('Y-m-d'),
                'title'    => $annotation->title,
                'category' => $annotation->category,
                'color'    => $annotation->color,
            ],
        ]);
    }

    /**
     * Export daily combined and per-provider metrics as CSV.
     *
     * @param Request                $request Current HTTP request.
     * @param CombinedMetricsService $metrics Combined metrics service.
     *
     * @return StreamedResponse
     */
    public function exportCsv(Request $request, CombinedMetricsService $metrics): StreamedResponse
    {
        $period = $metrics->resolvePeriod(
            $request->query('preset', AnalyticsSetting::getInt('default_period', 30)),
            $request->query('from'),
            $request->query('to')
        );
        $mode = $metrics->resolveMode($request->query('mode', 'combined'));
        $strategy = $metrics->resolveStrategy($request->query('strategy'));
        $data = $metrics->getOverviewData($period['from'], $period['to'], $mode, $strategy);

        $filename = "analytics-overview-{$period['from']}-{$period['to']}.csv";
        $bothEnabled = AnalyticsSetting::hasBothProviders();

        return response()->streamDownload(static function () use ($data, $bothEnabled): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            if ($bothEnabled) {
                fputcsv($out, ['date', 'combined_visits', 'yandex_visits', 'google_visits', 'combined_pageviews', 'combined_conversions']);
            } else {
                fputcsv($out, ['date', 'visits', 'pageviews', 'conversions']);
            }

            $labels = $data['series']['labels'] ?? [];
            foreach ($labels as $i => $date) {
                if ($bothEnabled) {
                    fputcsv($out, [
                        $date,
                        $data['series']['combined_visits'][$i] ?? 0,
                        $data['series']['yandex_visits'][$i] ?? 0,
                        $data['series']['google_visits'][$i] ?? 0,
                        $data['series']['combined_pv'][$i] ?? 0,
                        $data['series']['combined_conv'][$i] ?? 0,
                    ]);
                } else {
                    fputcsv($out, [
                        $date,
                        $data['series']['combined_visits'][$i] ?? 0,
                        $data['series']['combined_pv'][$i] ?? 0,
                        $data['series']['combined_conv'][$i] ?? 0,
                    ]);
                }
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
