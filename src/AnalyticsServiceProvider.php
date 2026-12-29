<?php

namespace LaveroAdmin\Admin\Analytics;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use LaveroAdmin\Admin\Admin;
use LaveroAdmin\Admin\Analytics\Console\MatchContentCommand;
use LaveroAdmin\Admin\Analytics\Console\PruneAnalyticsCommand;
use LaveroAdmin\Admin\Analytics\Console\SyncAnalyticsCommand;
use LaveroAdmin\Admin\Analytics\Middleware\AnalyticsMiddleware;
use LaveroAdmin\Admin\Analytics\Services\AnalyticsManager;
use LaveroAdmin\Admin\Analytics\Services\AnalyticsSyncService;
use LaveroAdmin\Admin\Analytics\Services\CombinedMetricsService;
use LaveroAdmin\Admin\Analytics\Services\ContentCorrelationService;
use LaveroAdmin\Admin\Analytics\Services\GoogleAnalyticsClient;
use LaveroAdmin\Admin\Analytics\Services\YandexMetrikaClient;
use LaveroAdmin\Admin\Analytics\Show\AnalyticsShowField;
use LaveroAdmin\Admin\Grid;
use LaveroAdmin\Admin\Show;

/**
 * Service provider registering analytics services, commands, directives, middleware, and macros.
 */
class AnalyticsServiceProvider extends ServiceProvider
{
    /**
     * Register package services into the container.
     *
     * @return void
     */
    public function register(): void
    {
        $this->app->singleton('lavero.analytics', static fn () => new AnalyticsManager());
        $this->app->alias('lavero.analytics', AnalyticsManager::class);
        $this->app->singleton(YandexMetrikaClient::class, static fn () => new YandexMetrikaClient());
        $this->app->singleton(GoogleAnalyticsClient::class, static fn () => new GoogleAnalyticsClient());
        $this->app->singleton(ContentCorrelationService::class, static fn () => new ContentCorrelationService());
        $this->app->singleton(CombinedMetricsService::class, static fn () => new CombinedMetricsService());
        $this->app->singleton(AnalyticsSyncService::class, static function ($app) {
            return new AnalyticsSyncService(
                $app->make(YandexMetrikaClient::class),
                $app->make(GoogleAnalyticsClient::class),
                $app->make(ContentCorrelationService::class)
            );
        });
    }

    /**
     * Bootstrap package resources, routes, middleware, commands, and admin integrations.
     *
     * @return void
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'lavero-admin-analytics');
        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'lavero-admin-analytics');

        Analytics::boot();

        $this->registerMiddleware();
        $this->registerBladeDirectives();
        $this->registerCommands();
        $this->registerAdminMacros();
    }

    /**
     * Register middleware alias and optional automatic public script injection middleware.
     *
     * @return void
     */
    protected function registerMiddleware(): void
    {
        if ($this->app->bound('router')) {
            $this->app['router']->aliasMiddleware('analytics', AnalyticsMiddleware::class);
        }

        if (!Analytics::enabled()) {
            return;
        }

        if (config('admin.extensions.analytics.auto_middleware', true) && $this->app->bound(HttpKernel::class)) {
            $kernel = $this->app->make(HttpKernel::class);
            if (method_exists($kernel, 'pushMiddleware')) {
                $kernel->pushMiddleware(AnalyticsMiddleware::class);
            }
        }
    }

    /**
     * Register `@analyticsScripts` and `@analyticsBody` Blade directives.
     *
     * @return void
     */
    protected function registerBladeDirectives(): void
    {
        if (!$this->app->bound('blade.compiler')) {
            return;
        }

        Blade::directive('analyticsScripts', static function (): string {
            return "<?php echo app('lavero.analytics')->renderHead(); ?>";
        });

        Blade::directive('analyticsBody', static function (): string {
            return "<?php echo app('lavero.analytics')->renderBody(); ?>";
        });
    }

    /**
     * Register Artisan console commands.
     *
     * @return void
     */
    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                SyncAnalyticsCommand::class,
                MatchContentCommand::class,
                PruneAnalyticsCommand::class,
            ]);
        }
    }

    /**
     * Extend LaveroAdmin Show and Grid builders with analytics helpers.
     *
     * @return void
     */
    protected function registerAdminMacros(): void
    {
        if (!Analytics::enabled()) {
            return;
        }

        Admin::booting(static function (): void {
            Show::extend('analytics', AnalyticsShowField::class);
            Grid::macro('analytics', function (?string $label = null, int $days = 30) {
                /** @var Grid $this */
                return Analytics::attachGrid($this, $label, $days);
            });
        });
    }
}
