<?php

namespace LaveroAdmin\Admin\Analytics\Traits;

use LaveroAdmin\Admin\Analytics\Services\ContentCorrelationService;

/**
 * Adds analytics lookup helpers to any Eloquent content model.
 */
trait HasAnalytics
{
    /**
     * Retrieve combined Yandex Metrika and GA4 metrics for this model.
     *
     * @param int $days Lookback window in days.
     *
     * @return array<string, mixed>
     */
    public function analyticsStats(int $days = 30): array
    {
        return app(ContentCorrelationService::class)->getStatsForModel($this, $days);
    }

    /**
     * Retrieve daily combined pageview series for this model.
     *
     * @param int $days Lookback window in days.
     *
     * @return array<string, mixed>
     */
    public function analyticsDailySeries(int $days = 30): array
    {
        $stats = $this->analyticsStats($days);

        return [
            'labels' => $stats['labels'] ?? [],
            'values' => $stats['series'] ?? [],
        ];
    }
}
