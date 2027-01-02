# Analytics (Yandex & Google) for LaveroAdmin

Full-featured Yandex Metrika and Google Analytics 4 (GA4/GTM) integration for LaveroAdmin with combined metrics, provider comparison, automated insights, and Eloquent content correlation.

## Requirements

- PHP >= 8.1 with `ext-openssl`
- Laravel: ^10.0 | ^11.0 | ^12.0 | ^13.0
- `laveroadmin/laveroadmin`: `^1.0`

## Installation

```bash
composer require laveroadmin/analytics
php artisan migrate
php artisan admin:import analytics
```

## Features

- **Pure-PHP API Sync (Zero Heavy SDKs):** Direct REST integration with Yandex Metrika Reporting/Management API v1 and Google Analytics Data API v1beta (RS256 JWT Service Account or OAuth2 Refresh Token)
- **Interactive Dashboards & Unified Navigation:** Compact 6-KPI strip with inline SVG sparklines and `▲/▼` delta pills, smooth cubic-Bezier gradient SVG charts with live metric and previous-period toggles, searchable/sortable tables with share bars, New vs Returning donut, Site Health component breakdown, and row-hover Yandex Metrika tool links (Webvisor, Click Map, Scroll Map)
- **Adaptive Single-Provider Mode:** Automatically hides comparison tabs, YM/GA4 splits, strategy selectors, discrepancy metrics, and disabled-provider UI/columns/sync when only Yandex Metrika or only Google Analytics 4 is enabled, while rebalancing the Site Health score to 100 points across the remaining four factors
- **Combined & Comparative Analytics:** When both providers are enabled, view combined metrics (`smart`, `average`, `sum`, `primary_fallback`), side-by-side YM vs GA4 discrepancy matrices, coverage audit, Site Health Score (0–100), and automated insights
- **Content Correlation:** Map any Eloquent model (`Post`, `Product`, `Page`) via the smart auto-discovery wizard (recursive model scan, column chips, live URL pattern preview against synced traffic) to spot zero-traffic and high-bounce content with optional SEO badges from `laveroadmin/seo`
- **Unified Traffic, Audience & Goals:** Localized channel/device/goal-category taxonomy across both providers, UTM campaigns, Yandex search phrases, geography, and unified conversion goals with Yandex goal & counter auto-loading
- **Tracking Script Injection & Live Preview:** Auto-inject Yandex Metrika, GA4 `gtag.js`, and GTM snippets (or place `@analyticsScripts` / `@analyticsBody` manually) with live HTML code preview, admin/IP/path/DNT exclusions, and `window.LaveroAnalytics`
- **Automatic Cookie Consent Integration:** Automatically registers active YM/GA4/GTM trackers in LaveroAdmin's built-in Cookie Consent (`>= 1.3.0`) and gates tracking scripts until visitors opt in (configurable via `respect_cookie_consent`)
- **Chart Annotations & Dashboard Widgets:** Release/SEO/campaign markers on SVG charts, configurable alert thresholds (`discrepancy_threshold`, `high_bounce_threshold`), DB storage stats with 1-click retention pruning, `Analytics::dashboardWidget()`, `HasAnalyticsColumns` trait, `HasAnalytics` model trait, and Form `topPanel()` metrics bar
- **Encrypted Credentials & Redacted Logs:** API tokens and Google Service Account JSON are encrypted at rest via `Crypt::encryptString()` and masked in UI/logs
- **Full Localization:** English and Russian (`en` / `ru`)

## Configuration

Optional settings in `config/admin.php`:

```php
'extensions' => [
    'analytics' => [
        'enable'          => true,
        'auto_middleware' => true,
    ],
],
```

Configure Yandex Metrika Counter ID, OAuth token, GA4 Measurement/GTM/Property IDs, Service Account JSON, combined strategy, and exclusion rules under **Analytics -> Settings & Sync**.

## Usage

### Blade Directives (Optional when auto-injection is disabled)

```blade
<head>
    @analyticsScripts
</head>
<body>
    @analyticsBody
</body>
```

### Artisan Commands

```bash
php artisan analytics:sync --days=30
php artisan analytics:sync --provider=yandex --from=2026-12-01 --to=2026-12-28
php artisan analytics:match-content
php artisan analytics:prune --days=400
```

Schedule automatic syncing in `routes/console.php`:

```php
Schedule::command('analytics:sync')->hourly();
```

### Content Sources & Controller Integration

```php
use LaveroAdmin\Admin\Analytics\Analytics;

// In AppServiceProvider::boot():
Analytics::registerContentSource('posts', [
    'label'              => 'Blog Posts',
    'model_class'        => \App\Models\Post::class,
    'url_pattern'        => '/blog/{slug}',
    'title_column'       => 'title',
    'date_column'        => 'published_at',
    'status_column'      => 'is_published',
    'status_value'       => '1',
    'admin_edit_pattern' => 'posts/{id}/edit',
]);
```

Attach views column, Detail card, and Form summary panel to any `AdminController`:

```php
use LaveroAdmin\Admin\Analytics\Traits\HasAnalyticsColumns;

class PostController extends AdminController
{
    use HasAnalyticsColumns;
}
```

Or attach manually:

```php
$grid->analytics();
$show->field('id', 'Analytics')->analytics(30);
Analytics::attachForm($form, 30);
```

### Unified Events & Goals

```javascript
window.LaveroAnalytics.goal('lead_form', { value: 100 });
window.LaveroAnalytics.event('cta_click', { location: 'hero' });
```

```php
analytics()->reachGoal('purchase', ['value' => 4500]);
```

## Publishing

Publish extension resources safely for customization:

```bash
php artisan admin:publish analytics
php artisan vendor:publish --tag=lavero-admin-analytics-views
php artisan vendor:publish --tag=lavero-admin-analytics-lang
php artisan vendor:publish --tag=lavero-admin-analytics-migrations
```

## Documentation

Full documentation is available at [docs/extensions/analytics.md](https://github.com/LaveroAdmin/docs/blob/master/extensions/analytics.md).

## License

The MIT License (MIT). See [LICENSE](LICENSE).
