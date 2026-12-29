<?php

namespace LaveroAdmin\Admin\Analytics\Console;

use Illuminate\Console\Command;
use LaveroAdmin\Admin\Analytics\Services\ContentCorrelationService;

/**
 * Artisan command to link stored analytics page metrics to Eloquent content models.
 */
class MatchContentCommand extends Command
{
    /**
     * Console command signature.
     *
     * @var string
     */
    protected $signature = 'analytics:match-content';

    /**
     * Console command description.
     *
     * @var string
     */
    protected $description = 'Match stored analytics page metrics to registered Eloquent content sources.';

    /**
     * Execute the console command.
     *
     * @param ContentCorrelationService $contentService Content correlation service.
     *
     * @return int
     */
    public function handle(ContentCorrelationService $contentService): int
    {
        $stats = $contentService->matchAll();
        $this->info(
            "Scanned {$stats['items_scanned']} items across {$stats['sources']} sources. Updated {$stats['rows_updated']} metric rows."
        );

        return self::SUCCESS;
    }
}
