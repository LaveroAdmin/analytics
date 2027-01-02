<?php

namespace LaveroAdmin\Admin\Analytics\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Services\CombinedMetricsService;
use LaveroAdmin\Admin\Facades\Admin;
use LaveroAdmin\Admin\Layout\Content;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Traffic sources, UTM campaigns, search phrases, devices, and geography controller.
 */
class AudienceController extends Controller
{
    /**
     * Render the Traffic & Audience analytics screen.
     *
     * @param Request                $request Current HTTP request.
     * @param CombinedMetricsService $metrics Combined metrics service.
     *
     * @return Content
     */
    public function index(Request $request, CombinedMetricsService $metrics): Content
    {
        $period = $metrics->resolvePeriod(
            $request->query('preset', AnalyticsSetting::getInt('default_period', 30)),
            $request->query('from'),
            $request->query('to')
        );
        $mode = $metrics->resolveMode($request->query('mode', 'combined'));
        $strategy = $metrics->resolveStrategy($request->query('strategy'));
        $tab = in_array((string) $request->query('tab', 'sources'), ['sources', 'devices', 'geo', 'search'], true)
            ? (string) $request->query('tab', 'sources')
            : 'sources';
        if ($tab === 'search' && !AnalyticsSetting::isProviderEnabled('yandex')) {
            $tab = 'sources';
        }

        $data = $metrics->getAudienceData($period['from'], $period['to'], $mode, $strategy);

        return Admin::content(static function (Content $content) use ($data, $tab): void {
            $content->header(trans('lavero-admin-analytics::analytics.audience_title'));
            $content->description(trans('lavero-admin-analytics::analytics.audience_desc'));
            $content->body(view('lavero-admin-analytics::audience', [
                'data' => $data,
                'tab'  => $tab,
            ])->render());
        });
    }

    /**
     * Export selected audience dimension table as CSV.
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
        $dim = (string) $request->query('dimension', 'channels');
        $allowed = ['channels', 'sources', 'utm_campaigns', 'search_phrases', 'devices', 'browsers', 'os', 'countries', 'cities'];
        if (!in_array($dim, $allowed, true)) {
            $dim = 'channels';
        }

        $data = $metrics->getAudienceData($period['from'], $period['to'], $mode, $strategy);
        $rows = $data[$dim] ?? [];

        $filename = "analytics-{$dim}-{$period['from']}-{$period['to']}.csv";
        $bothEnabled = AnalyticsSetting::hasBothProviders();

        return response()->streamDownload(static function () use ($rows, $bothEnabled): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            if ($bothEnabled) {
                fputcsv($out, ['label', 'visits', 'share_pct', 'ym_visits', 'ga_visits', 'bounce_rate', 'avg_duration', 'conversions', 'revenue']);
            } else {
                fputcsv($out, ['label', 'visits', 'share_pct', 'bounce_rate', 'avg_duration', 'conversions', 'revenue']);
            }
            foreach ($rows as $row) {
                if ($bothEnabled) {
                    fputcsv($out, [
                        $row['label'],
                        $row['visits'],
                        $row['share'],
                        $row['ym_visits'],
                        $row['ga_visits'],
                        $row['bounce_rate'],
                        $row['avg_duration'],
                        $row['conversions'],
                        $row['revenue'],
                    ]);
                } else {
                    fputcsv($out, [
                        $row['label'],
                        $row['visits'],
                        $row['share'],
                        $row['bounce_rate'],
                        $row['avg_duration'],
                        $row['conversions'],
                        $row['revenue'],
                    ]);
                }
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
