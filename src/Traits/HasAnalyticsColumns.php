<?php

namespace LaveroAdmin\Admin\Analytics\Traits;

use LaveroAdmin\Admin\Analytics\Analytics;
use LaveroAdmin\Admin\Form;
use LaveroAdmin\Admin\Grid;
use LaveroAdmin\Admin\Show;

/**
 * Drop into any LaveroAdmin AdminController to attach analytics metrics to Grid, Detail, and Form.
 */
trait HasAnalyticsColumns
{
    /**
     * Register analytics controller hooks on construction.
     */
    public function __construct()
    {
        $this->registerAnalyticsHooks();
    }

    /**
     * Attach analytics column, Show card, and Form top panel hooks.
     *
     * @return void
     */
    protected function registerAnalyticsHooks(): void
    {
        if (!Analytics::enabled() || !method_exists($this, 'registerHook')) {
            return;
        }

        $this->registerHook('alterGrid', static function ($controller, Grid $grid): Grid {
            return Analytics::attachGrid($grid);
        });

        $this->registerHook('alterDetail', static function ($controller, Show $show): Show {
            return Analytics::attachShow($show);
        });

        $this->registerHook('alterForm', static function ($controller, Form $form): Form {
            return Analytics::attachForm($form);
        });
    }
}
