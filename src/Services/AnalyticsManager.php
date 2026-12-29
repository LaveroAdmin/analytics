<?php

namespace LaveroAdmin\Admin\Analytics\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsGoal;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;

/**
 * Frontend tracking script renderer and unified Yandex Metrika / GA4 event bridge.
 */
class AnalyticsManager
{
    /**
     * Whether head tracking snippets have already been rendered in the current request.
     *
     * @var bool
     */
    protected bool $renderedHead = false;

    /**
     * Whether body tracking snippets have already been rendered in the current request.
     *
     * @var bool
     */
    protected bool $renderedBody = false;

    /**
     * Queued server-side goals/events flushed into the next HTML response.
     *
     * @var array<int, array<string, mixed>>
     */
    protected array $queuedEvents = [];

    /**
     * Reset per-request state (Octane and middleware safe).
     *
     * @return void
     */
    public function reset(): void
    {
        $this->renderedHead = false;
        $this->renderedBody = false;
        $this->queuedEvents = [];
    }

    /**
     * Determine whether head snippets have already been rendered.
     *
     * @return bool
     */
    public function isHeadRendered(): bool
    {
        return $this->renderedHead;
    }

    /**
     * Determine whether body snippets have already been rendered.
     *
     * @return bool
     */
    public function isBodyRendered(): bool
    {
        return $this->renderedBody;
    }

    /**
     * Queue a unified conversion goal to fire on the rendered page.
     *
     * @param string               $slug   Goal slug configured in `analytics_goals` (or raw event name).
     * @param array<string, mixed> $params Optional event parameters.
     *
     * @return $this
     */
    public function reachGoal(string $slug, array $params = []): self
    {
        $this->queuedEvents[] = [
            'type'   => 'goal',
            'name'   => $slug,
            'params' => $params,
        ];

        return $this;
    }

    /**
     * Queue a unified custom event to fire in both Yandex Metrika and GA4.
     *
     * @param string               $event  Event name.
     * @param array<string, mixed> $params Optional event parameters.
     *
     * @return $this
     */
    public function trackEvent(string $event, array $params = []): self
    {
        $this->queuedEvents[] = [
            'type'   => 'event',
            'name'   => $event,
            'params' => $params,
        ];

        return $this;
    }

    /**
     * Determine whether at least one frontend tracking script (YM, GA4, or GTM) is enabled with a valid ID.
     *
     * @return bool
     */
    public function hasConfiguredTrackers(): bool
    {
        return !empty($this->activeServiceLabels());
    }

    /**
     * Return human-readable labels for active frontend tracking services (used by Cookie Consent integration).
     *
     * @param bool $includeIds Include counter/measurement IDs (use only in admin UI, never in public banner).
     *
     * @return array<int, string>
     */
    public function activeServiceLabels(bool $includeIds = false): array
    {
        $labels = [];

        if (AnalyticsSetting::getBool('yandex_enabled', false)) {
            $ymId = $this->validYandexId(AnalyticsSetting::getValue('yandex_counter_id', ''));
            if ($ymId !== '') {
                $labels[] = $includeIds ? 'Yandex Metrika (' . $ymId . ')' : 'Yandex Metrika';
            }
        }

        if (AnalyticsSetting::getBool('google_enabled', false)) {
            $gaId = $this->validGaId(AnalyticsSetting::getValue('google_measurement_id', ''));
            if ($gaId !== '') {
                $labels[] = $includeIds ? 'Google Analytics 4 (' . $gaId . ')' : 'Google Analytics 4';
            }

            $gtmId = $this->validGtmId(AnalyticsSetting::getValue('google_gtm_id', ''));
            if ($gtmId !== '') {
                $labels[] = $includeIds ? 'Google Tag Manager (' . $gtmId . ')' : 'Google Tag Manager';
            }
        }

        return $labels;
    }

    /**
     * Determine whether LaveroAdmin core Cookie Consent manager is available.
     *
     * @return bool
     */
    public function isCookieConsentAvailable(): bool
    {
        return class_exists(\LaveroAdmin\Admin\CookieConsent\CookieConsent::class)
            && app()->bound('lavero.cookie_consent');
    }

    /**
     * Determine whether core Cookie Consent is available and currently enabled.
     *
     * @return bool
     */
    public function isCookieConsentActive(): bool
    {
        if (!$this->isCookieConsentAvailable()) {
            return false;
        }

        return (bool) app('lavero.cookie_consent')->isEnabled();
    }

    /**
     * Determine whether tracking script injection should obey visitor cookie consent.
     *
     * @return bool
     */
    public function shouldRespectCookieConsent(): bool
    {
        return AnalyticsSetting::getBool('respect_cookie_consent', true)
            && $this->isCookieConsentActive();
    }

    /**
     * Check whether tracking scripts should be emitted for the current request.
     *
     * @param Request|null $request Optional HTTP request.
     *
     * @return bool
     */
    public function shouldTrack(?Request $request = null): bool
    {
        $request = $request ?? (app()->bound('request') ? app('request') : null);
        if (!$request instanceof Request) {
            return false;
        }

        // Skip LaveroAdmin backend routes.
        $adminPrefix = trim((string) config('admin.route.prefix', 'admin'), '/');
        $path = '/' . ltrim($request->getPathInfo(), '/');
        if ($adminPrefix !== '' && ($path === '/' . $adminPrefix || str_starts_with($path, '/' . $adminPrefix . '/'))) {
            return false;
        }

        // Respect Do-Not-Track header.
        if (AnalyticsSetting::getBool('respect_dnt', true) && $request->headers->get('DNT') === '1') {
            return false;
        }

        // Exclude authenticated admin users.
        if (AnalyticsSetting::getBool('exclude_admins', true)) {
            try {
                if (Auth::guard('admin')->check()) {
                    return false;
                }
            } catch (\Throwable) {
            }
        }

        // Exclude configured IP addresses.
        $excludedIps = array_filter(array_map('trim', preg_split('/\r?\n/', AnalyticsSetting::getValue('exclude_ips', '')) ?: []));
        if (!empty($excludedIps) && in_array($request->ip(), $excludedIps, true)) {
            return false;
        }

        // Exclude configured URL wildcard patterns.
        $excludedPaths = array_filter(array_map('trim', preg_split('/\r?\n/', AnalyticsSetting::getValue('exclude_paths', '')) ?: []));
        foreach ($excludedPaths as $pattern) {
            $normPattern = '/' . ltrim($pattern, '/');
            if ($path === $normPattern || Str::is($normPattern, $path)) {
                return false;
            }
        }

        // Respect built-in LaveroAdmin Cookie Consent when enabled.
        if ($this->shouldRespectCookieConsent() && !app('lavero.cookie_consent')->allowsAnalytics($request)) {
            return false;
        }

        return true;
    }

    /**
     * Render a preview of the generated tracking HTML ignoring request/admin exclusions.
     *
     * @param string $part Snippet part (`head` or `body`).
     *
     * @return string
     */
    public function renderPreview(string $part = 'head'): string
    {
        $chunks = [];
        $ymEnabled = AnalyticsSetting::getBool('yandex_enabled', false);
        $ymId = $this->validYandexId(AnalyticsSetting::getValue('yandex_counter_id', ''));
        $gaEnabled = AnalyticsSetting::getBool('google_enabled', false);
        $gaId = $this->validGaId(AnalyticsSetting::getValue('google_measurement_id', ''));
        $gtmId = $this->validGtmId(AnalyticsSetting::getValue('google_gtm_id', ''));

        if ($part === 'body') {
            if ($gaEnabled && $gtmId !== '') {
                $safeGtm = htmlspecialchars($gtmId, ENT_QUOTES, 'UTF-8');
                $chunks[] = '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . $safeGtm . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
            }
            if ($ymEnabled && $ymId !== '') {
                $safeYm = htmlspecialchars($ymId, ENT_QUOTES, 'UTF-8');
                $chunks[] = '<noscript><div><img src="https://mc.yandex.ru/watch/' . $safeYm . '" style="position:absolute; left:-9999px;" alt="" /></div></noscript>';
            }

            return implode("\n", $chunks);
        }

        if ($gaEnabled && $gtmId !== '') {
            $chunks[] = $this->renderGtmHead($gtmId);
        }
        if ($gaEnabled && $gaId !== '') {
            $chunks[] = $this->renderGa4Head($gaId);
        }
        if ($ymEnabled && $ymId !== '') {
            $chunks[] = $this->renderYandexHead($ymId);
        }
        if (!empty($chunks)) {
            $prevQueue = $this->queuedEvents;
            $this->queuedEvents = [];
            $chunks[] = $this->renderBridgeScript($ymEnabled ? $ymId : '', $gaEnabled ? $gaId : '');
            $this->queuedEvents = $prevQueue;
        }

        return implode("\n", $chunks);
    }

    /**
     * Render the `<head>` tracking snippets (GTM, GA4 gtag.js, Yandex Metrika, JS bridge).
     *
     * @param Request|null $request Optional HTTP request.
     *
     * @return string
     */
    public function renderHead(?Request $request = null): string
    {
        $this->renderedHead = true;

        if (!$this->shouldTrack($request)) {
            return '';
        }

        $ymEnabled = AnalyticsSetting::getBool('yandex_enabled', false);
        $ymId = $this->validYandexId(AnalyticsSetting::getValue('yandex_counter_id', ''));

        $gaEnabled = AnalyticsSetting::getBool('google_enabled', false);
        $gaId = $this->validGaId(AnalyticsSetting::getValue('google_measurement_id', ''));
        $gtmId = $this->validGtmId(AnalyticsSetting::getValue('google_gtm_id', ''));

        $chunks = [];

        if ($gaEnabled && $gtmId !== '') {
            $chunks[] = $this->renderGtmHead($gtmId);
        }

        if ($gaEnabled && $gaId !== '') {
            $chunks[] = $this->renderGa4Head($gaId);
        }

        if ($ymEnabled && $ymId !== '') {
            $chunks[] = $this->renderYandexHead($ymId);
        }

        if (!empty($chunks)) {
            $chunks[] = $this->renderBridgeScript($ymEnabled ? $ymId : '', $gaEnabled ? $gaId : '');
        }

        return implode("\n", $chunks);
    }

    /**
     * Render the `<body>` fallback `<noscript>` snippets (GTM and Yandex Metrika).
     *
     * @param Request|null $request Optional HTTP request.
     *
     * @return string
     */
    public function renderBody(?Request $request = null): string
    {
        $this->renderedBody = true;

        if (!$this->shouldTrack($request)) {
            return '';
        }

        $chunks = [];

        if (AnalyticsSetting::getBool('google_enabled', false)) {
            $gtmId = $this->validGtmId(AnalyticsSetting::getValue('google_gtm_id', ''));
            if ($gtmId !== '') {
                $safeGtm = htmlspecialchars($gtmId, ENT_QUOTES, 'UTF-8');
                $chunks[] = '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . $safeGtm . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
            }
        }

        if (AnalyticsSetting::getBool('yandex_enabled', false)) {
            $ymId = $this->validYandexId(AnalyticsSetting::getValue('yandex_counter_id', ''));
            if ($ymId !== '') {
                $safeYm = htmlspecialchars($ymId, ENT_QUOTES, 'UTF-8');
                $chunks[] = '<noscript><div><img src="https://mc.yandex.ru/watch/' . $safeYm . '" style="position:absolute; left:-9999px;" alt="" /></div></noscript>';
            }
        }

        return implode("\n", $chunks);
    }

    /**
     * Inject head and body tracking snippets into a full HTML response document.
     *
     * @param string  $html    Raw HTML response content.
     * @param Request $request Current HTTP request.
     *
     * @return string
     */
    public function injectIntoHtml(string $html, Request $request): string
    {
        if (!$this->renderedHead && stripos($html, '</head>') !== false) {
            $headCode = $this->renderHead($request);
            if ($headCode !== '') {
                $html = preg_replace('/<\/head>/i', $headCode . "\n</head>", $html, 1) ?? $html;
            }
        }

        if (!$this->renderedBody && preg_match('/<body[^>]*>/i', $html) === 1) {
            $bodyCode = $this->renderBody($request);
            if ($bodyCode !== '') {
                $html = preg_replace('/(<body[^>]*>)/i', "$1\n" . $bodyCode, $html, 1) ?? $html;
            }
        }

        return $html;
    }

    /**
     * Build the Yandex Metrika initialization script.
     *
     * @param string $counterId Validated numeric counter ID.
     *
     * @return string
     */
    protected function renderYandexHead(string $counterId): string
    {
        $options = [
            'clickmap'            => AnalyticsSetting::getBool('yandex_clickmap', true),
            'trackLinks'          => AnalyticsSetting::getBool('yandex_track_links', true),
            'accurateTrackBounce' => AnalyticsSetting::getBool('yandex_accurate_track_bounce', true),
            'webvisor'            => AnalyticsSetting::getBool('yandex_webvisor', true),
            'trackHash'           => AnalyticsSetting::getBool('yandex_hash_tracking', false),
        ];

        if (AnalyticsSetting::getBool('yandex_ecommerce', true)) {
            $obj = preg_replace('/[^a-zA-Z0-9_]/', '', AnalyticsSetting::getValue('yandex_ecommerce_object', 'dataLayer')) ?: 'dataLayer';
            $options['ecommerce'] = $obj;
        }

        $customJson = trim(AnalyticsSetting::getValue('yandex_custom_init_json', ''));
        if ($customJson !== '') {
            $decoded = json_decode($customJson, true);
            if (is_array($decoded)) {
                $options = array_merge($options, $decoded);
            }
        }

        $encodedOpts = json_encode($options, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}';

        return <<<HTML
<script>
(function(m,e,t,r,i,k,a){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};
m[i].l=1*new Date();
for (var j = 0; j < document.scripts.length; j++) {if (document.scripts[j].src === r) { return; }}
k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)})
(window, document, "script", "https://mc.yandex.ru/metrika/tag.js", "ym");
ym({$counterId}, "init", {$encodedOpts});
</script>
HTML;
    }

    /**
     * Build the Google Analytics 4 gtag.js initialization script.
     *
     * @param string $measurementId Validated GA4 measurement ID (`G-XXXXXXX`).
     *
     * @return string
     */
    protected function renderGa4Head(string $measurementId): string
    {
        $safeId = htmlspecialchars($measurementId, ENT_QUOTES, 'UTF-8');
        $jsonId = json_encode($measurementId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        $config = [];
        if (AnalyticsSetting::getBool('google_anonymize_ip', true)) {
            $config['anonymize_ip'] = true;
        }
        if (AnalyticsSetting::getBool('google_debug_mode', false)) {
            $config['debug_mode'] = true;
        }
        $configJson = json_encode($config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}';

        $consent = '';
        if (AnalyticsSetting::getBool('google_consent_mode', false)) {
            $analyticsState = 'denied';
            $adState = 'denied';

            if ($this->shouldRespectCookieConsent()) {
                $cookieConsent = app('lavero.cookie_consent');
                $analyticsState = $cookieConsent->allowsAnalytics() ? 'granted' : 'denied';
                $adState = $cookieConsent->allowsAdvertising() ? 'granted' : 'denied';
            }

            $consent = "gtag('consent', 'default', {'analytics_storage': '{$analyticsState}', 'ad_storage': '{$adState}', 'wait_for_update': 500});\n";
        }

        return <<<HTML
<script async src="https://www.googletagmanager.com/gtag/js?id={$safeId}"></script>
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
{$consent}gtag('js', new Date());
gtag('config', {$jsonId}, {$configJson});
</script>
HTML;
    }

    /**
     * Build the Google Tag Manager head snippet.
     *
     * @param string $gtmId Validated GTM container ID (`GTM-XXXXXXX`).
     *
     * @return string
     */
    protected function renderGtmHead(string $gtmId): string
    {
        $jsonId = json_encode($gtmId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        return <<<HTML
<script>
(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
})(window,document,'script','dataLayer',{$jsonId});
</script>
HTML;
    }

    /**
     * Render the lightweight unified `window.LaveroAnalytics` JS bridge and queued server events.
     *
     * @param string $ymId Active Yandex counter ID (or empty string).
     * @param string $gaId Active GA4 measurement ID (or empty string).
     *
     * @return string
     */
    protected function renderBridgeScript(string $ymId, string $gaId): string
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $goalsJson = json_encode(AnalyticsGoal::frontendMap(), $flags) ?: '{}';
        $queueJson = json_encode($this->queuedEvents, $flags) ?: '[]';
        $ymJson = json_encode($ymId, $flags);
        $gaJson = json_encode($gaId, $flags);

        $this->queuedEvents = [];

        return <<<HTML
<script>
window.LaveroAnalytics = (function () {
    var ymId = {$ymJson};
    var gaId = {$gaJson};
    var goals = {$goalsJson};
    function goal(slug, params) {
        var map = goals[slug] || { yandex: slug, ga4: slug };
        if (ymId && typeof window.ym === 'function' && map.yandex) {
            window.ym(Number(ymId), 'reachGoal', map.yandex, params || {});
        }
        if (gaId && typeof window.gtag === 'function' && map.ga4) {
            window.gtag('event', map.ga4, params || {});
        }
    }
    function event(name, params) {
        if (ymId && typeof window.ym === 'function') {
            window.ym(Number(ymId), 'reachGoal', name, params || {});
        }
        if (gaId && typeof window.gtag === 'function') {
            window.gtag('event', name, params || {});
        }
    }
    function ecommerce(payload) {
        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push({ ecommerce: payload });
    }
    var queue = {$queueJson};
    if (Array.isArray(queue) && queue.length) {
        queue.forEach(function (item) {
            if (item && item.type === 'goal') goal(item.name, item.params || {});
            else if (item && item.type === 'event') event(item.name, item.params || {});
        });
    }
    return { goal: goal, event: event, ecommerce: ecommerce, goals: goals };
})();
</script>
HTML;
    }

    /**
     * Validate numeric Yandex Metrika counter ID.
     *
     * @param string $value Raw ID value.
     *
     * @return string
     */
    protected function validYandexId(string $value): string
    {
        $clean = trim($value);

        return preg_match('/^\d+$/', $clean) === 1 ? $clean : '';
    }

    /**
     * Validate GA4 Measurement ID (`G-XXXXXXXXXX`).
     *
     * @param string $value Raw ID value.
     *
     * @return string
     */
    protected function validGaId(string $value): string
    {
        $clean = trim($value);

        return preg_match('/^G-[A-Z0-9]+$/i', $clean) === 1 ? strtoupper($clean) : '';
    }

    /**
     * Validate Google Tag Manager ID (`GTM-XXXXXXX`).
     *
     * @param string $value Raw ID value.
     *
     * @return string
     */
    protected function validGtmId(string $value): string
    {
        $clean = trim($value);

        return preg_match('/^GTM-[A-Z0-9]+$/i', $clean) === 1 ? strtoupper($clean) : '';
    }
}
