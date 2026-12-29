<?php

use LaveroAdmin\Admin\Analytics\Services\AnalyticsManager;

if (!function_exists('analytics')) {
    /**
     * Resolve the LaveroAdmin Analytics frontend manager singleton.
     *
     * @return AnalyticsManager
     */
    function analytics(): AnalyticsManager
    {
        return app('lavero.analytics');
    }
}
