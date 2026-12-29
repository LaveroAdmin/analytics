<?php

namespace LaveroAdmin\Admin\Analytics\Console;

use Illuminate\Console\Command;
use LaveroAdmin\Admin\Analytics\Services\AnalyticsSyncService;

/**
 * Artisan command to synchronize Yandex Metrika and Google Analytics 4 metrics.
 */
class SyncAnalyticsCommand extends Command
{
    /**
     * Console command signature.
     *
     * @var string
     */
    protected $signature = 'analytics:sync
        {--provider=all : Provider to sync (all, yandex, google)}
        {--days= : Number of trailing days to sync}
        {--from= : Explicit start date (Y-m-d)}
        {--to= : Explicit end date (Y-m-d)}';

    /**
     * Console command description.
     *
     * @var string
     */
    protected $description = 'Synchronize Yandex Metrika and Google Analytics 4 metrics into the local database.';

    /**
     * Execute the console command.
     *
     * @param AnalyticsSyncService $syncService Synchronization service.
     *
     * @return int
     */
    public function handle(AnalyticsSyncService $syncService): int
    {
        $provider = (string) $this->option('provider');
        $from = $this->option('from') ? (string) $this->option('from') : null;
        $to = $this->option('to') ? (string) $this->option('to') : null;
        $days = $this->option('days');

        if ($from === null && $days !== null && is_numeric($days)) {
            $numDays = max(1, min(365, (int) $days));
            $to = $to ?: now()->format('Y-m-d');
            $from = now()->subDays($numDays - 1)->format('Y-m-d');
        }

        $this->info("Starting analytics sync ({$provider})...");
        $log = $syncService->sync($provider, $from, $to, 'cron');

        $this->line("Status: {$log->status} | Rows: {$log->rows_synced} | Duration: {$log->duration_ms} ms");
        if ($log->message) {
            $this->line($log->message);
        }

        return $log->status === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}
