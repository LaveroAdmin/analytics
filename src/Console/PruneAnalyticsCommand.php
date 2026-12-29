<?php

namespace LaveroAdmin\Admin\Analytics\Console;

use Carbon\Carbon;
use Illuminate\Console\Command;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsDailyMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsDimensionMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsPageMetric;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSyncLog;

/**
 * Artisan command to prune old analytics metrics and sync logs beyond the retention window.
 */
class PruneAnalyticsCommand extends Command
{
    /**
     * Console command signature.
     *
     * @var string
     */
    protected $signature = 'analytics:prune {--days= : Override configured retention days}';

    /**
     * Console command description.
     *
     * @var string
     */
    protected $description = 'Delete analytics metrics and sync logs older than the configured retention period.';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        $optDays = $this->option('days');
        $days = ($optDays !== null && is_numeric($optDays))
            ? max(7, (int) $optDays)
            : max(30, AnalyticsSetting::getInt('retention_days', 400));

        $cutoff = Carbon::today()->subDays($days)->format('Y-m-d');

        $daily = AnalyticsDailyMetric::where('date', '<', $cutoff)->delete();
        $pages = AnalyticsPageMetric::where('date', '<', $cutoff)->delete();
        $dims = AnalyticsDimensionMetric::where('date', '<', $cutoff)->delete();
        $logs = AnalyticsSyncLog::where('created_at', '<', Carbon::today()->subDays(min(90, $days)))->delete();

        $this->info("Pruned records before {$cutoff}: daily={$daily}, pages={$pages}, dimensions={$dims}, logs={$logs}");

        return self::SUCCESS;
    }
}
