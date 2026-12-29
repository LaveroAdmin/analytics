<?php

namespace LaveroAdmin\Admin\Analytics\Middleware;

use Closure;
use Illuminate\Http\Request;
use LaveroAdmin\Admin\Analytics\Analytics;
use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Services\AnalyticsManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * Automatically injects Yandex Metrika and GA4 tracking scripts into public HTML responses.
 */
class AnalyticsMiddleware
{
    /**
     * Handle an incoming HTTP request.
     *
     * @param Request $request Current HTTP request.
     * @param Closure $next    Next middleware handler.
     *
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!Analytics::enabled() || $request->attributes->get('_lavero_analytics_handled')) {
            return $next($request);
        }

        $request->attributes->set('_lavero_analytics_handled', true);

        /** @var AnalyticsManager $manager */
        $manager = app('lavero.analytics');
        $manager->reset();

        try {
            /** @var Response $response */
            $response = $next($request);

            if (
                $response->getStatusCode() === 200
                && AnalyticsSetting::getBool('auto_inject_scripts', true)
                && !$request->ajax()
                && !$request->headers->has('X-PJAX')
                && $request->method() === 'GET'
                && $this->isHtmlResponse($response)
                && $manager->shouldTrack($request)
            ) {
                $content = $response->getContent();
                if (is_string($content) && stripos($content, '</head>') !== false) {
                    $response->setContent($manager->injectIntoHtml($content, $request));
                }
            }

            return $response;
        } finally {
            $manager->reset();
        }
    }

    /**
     * Determine whether the response carries HTML content.
     *
     * @param Response $response HTTP response object.
     *
     * @return bool
     */
    protected function isHtmlResponse(Response $response): bool
    {
        if (!method_exists($response, 'getContent') || !method_exists($response, 'setContent')) {
            return false;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));

        return $contentType === '' || str_contains($contentType, 'text/html');
    }
}
