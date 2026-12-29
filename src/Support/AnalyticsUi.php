<?php

namespace LaveroAdmin\Admin\Analytics\Support;

use LaveroAdmin\Admin\Analytics\Models\AnalyticsSetting;
use LaveroAdmin\Admin\Analytics\Services\YandexMetrikaClient;

/**
 * Presentation helpers for Analytics dashboards, KPI cards, sparklines, and tool links.
 */
class AnalyticsUi
{
    /**
     * Format an integer or float with thin space thousand separators.
     *
     * @param int|float|null $value Numeric value.
     *
     * @return string
     */
    public static function formatInt(int|float|null $value): string
    {
        if ($value === null) {
            return '—';
        }

        return number_format((float) $value, 0, ',', ' ');
    }

    /**
     * Format a decimal number with space thousand separators.
     *
     * @param int|float|null $value    Numeric value.
     * @param int            $decimals Number of decimal places.
     *
     * @return string
     */
    public static function formatFloat(int|float|null $value, int $decimals = 2): string
    {
        if ($value === null) {
            return '—';
        }

        return number_format((float) $value, $decimals, ',', ' ');
    }

    /**
     * Format a percentage value.
     *
     * @param int|float|null $value    Percentage value.
     * @param int            $decimals Number of decimal places.
     *
     * @return string
     */
    public static function formatPercent(int|float|null $value, int $decimals = 1): string
    {
        if ($value === null) {
            return '—';
        }

        return number_format((float) $value, $decimals, ',', ' ') . '%';
    }

    /**
     * Format a duration in seconds as `MM:SS` or `H:MM:SS`.
     *
     * @param int|float|null $seconds Duration in seconds.
     *
     * @return string
     */
    public static function formatDuration(int|float|null $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        $total = max(0, (int) round((float) $seconds));
        $hours = intdiv($total, 3600);
        $minutes = intdiv($total % 3600, 60);
        $secs = $total % 60;

        if ($hours > 0) {
            return sprintf('%d:%02d:%02d', $hours, $minutes, $secs);
        }

        return sprintf('%02d:%02d', $minutes, $secs);
    }

    /**
     * Render a compact trend delta badge (`▲ 12,4%` / `▼ 5,1%` / `0%`).
     *
     * @param array<string, mixed>|null $delta      Delta array containing `pct` and `direction`.
     * @param bool                      $invertGood Treat negative change as positive (e.g. bounce rate).
     *
     * @return string
     */
    public static function deltaBadge(?array $delta, bool $invertGood = false): string
    {
        if (!is_array($delta) || !isset($delta['pct'])) {
            return '<span class="anl-delta anl-delta--flat">—</span>';
        }

        $pct = (float) $delta['pct'];
        if (abs($pct) < 0.05) {
            return '<span class="anl-delta anl-delta--flat">0%</span>';
        }

        $isPositive = $pct > 0;
        $isGood = $invertGood ? !$isPositive : $isPositive;
        $cls = $isGood ? 'anl-delta--good' : 'anl-delta--bad';
        $arrow = $isPositive ? '▲' : '▼';
        $formatted = number_format(abs($pct), 1, ',', ' ') . '%';

        return '<span class="anl-delta ' . $cls . '">' . $arrow . ' ' . $formatted . '</span>';
    }

    /**
     * Render a lightweight inline SVG sparkline with soft translucent area fill.
     *
     * @param array<int, int|float> $values Ordered numeric data points.
     * @param int                   $width  SVG width in pixels.
     * @param int                   $height SVG height in pixels.
     * @param string                $stroke Hex/CSS stroke color.
     *
     * @return string
     */
    public static function sparklineSvg(
        array $values,
        int $width = 120,
        int $height = 32,
        string $stroke = '#10B981'
    ): string {
        $numeric = array_values(array_map(static fn ($v): float => max(0.0, (float) $v), $values));
        $count = count($numeric);
        if ($count === 0) {
            return '';
        }

        $max = max($numeric);
        $min = min($numeric);
        $range = $max - $min;
        $padX = 2.0;
        $padY = 3.0;
        $usableW = max(1.0, $width - ($padX * 2));
        $usableH = max(1.0, $height - ($padY * 2));

        $points = [];
        for ($i = 0; $i < $count; $i++) {
            $x = $count === 1 ? $width / 2.0 : $padX + ($i / ($count - 1)) * $usableW;
            $y = $range > 0.0
                ? ($height - $padY) - (($numeric[$i] - $min) / $range) * $usableH
                : $height / 2.0;
            $points[] = round($x, 1) . ',' . round($y, 1);
        }

        $polyline = implode(' ', $points);
        $firstX = $count === 1 ? 0.0 : $padX;
        $lastX = $count === 1 ? (float) $width : ($width - $padX);
        $baseY = round($height - 1.0, 1);
        $polygon = $firstX . ',' . $baseY . ' ' . $polyline . ' ' . round($lastX, 1) . ',' . $baseY;
        $safeStroke = htmlspecialchars($stroke, ENT_QUOTES, 'UTF-8');

        return '<svg class="anl-sparkline" width="' . $width . '" height="' . $height
            . '" viewBox="0 0 ' . $width . ' ' . $height . '" aria-hidden="true">'
            . '<polygon fill="' . $safeStroke . '" fill-opacity="0.14" points="' . $polygon . '"/>'
            . '<polyline fill="none" stroke="' . $safeStroke . '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" points="' . $polyline . '"/>'
            . '</svg>';
    }

    /**
     * Render a slim horizontal progress bar track.
     *
     * @param float  $percent Fill percentage (0-100).
     * @param string $color   Optional CSS color override.
     *
     * @return string
     */
    public static function barTrack(float $percent, string $color = ''): string
    {
        $clamped = max(0.0, min(100.0, $percent));
        $style = 'width:' . round($clamped, 1) . '%;';
        if ($color !== '') {
            $style .= 'background:' . htmlspecialchars($color, ENT_QUOTES, 'UTF-8') . ';';
        }

        return '<div class="anl-bar-track"><span style="' . $style . '"></span></div>';
    }

    /**
     * Render a compact centered empty-state block.
     *
     * @param string      $icon     Verified LaveroAdmin icon class.
     * @param string      $title    Main message.
     * @param string|null $subtitle Optional helper line.
     *
     * @return string
     */
    public static function emptyState(string $icon, string $title, ?string $subtitle = null): string
    {
        $subHtml = ($subtitle !== null && trim($subtitle) !== '')
            ? '<div class="text-muted small mt-1">' . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . '</div>'
            : '';

        return '<div class="anl-empty text-center py-4 px-3">'
            . '<div class="anl-empty__icon mb-2"><i class="' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '"></i></div>'
            . '<div class="fw-semibold text-muted small">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</div>'
            . $subHtml
            . '</div>';
    }

    /**
     * Resolve the configured active Yandex Metrika numeric counter ID (or 0 if disabled).
     *
     * @return int
     */
    public static function yandexCounterId(): int
    {
        if (!AnalyticsSetting::getBool('yandex_enabled', false)) {
            return 0;
        }

        $raw = YandexMetrikaClient::extractCounterId(AnalyticsSetting::getValue('yandex_counter_id', ''));

        return $raw !== '' ? (int) $raw : 0;
    }

    /**
     * Resolve a safe full URL for external Yandex Metrika reports.
     *
     * @param string $path Relative path or full URL.
     *
     * @return string
     */
    public static function resolvePageUrl(string $path): string
    {
        $trimmed = trim($path);
        if ($trimmed === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $trimmed) === 1) {
            return $trimmed;
        }

        $normalized = '/' . ltrim($trimmed, '/');

        return function_exists('url') ? url($normalized) : $normalized;
    }

    /**
     * Render hover-revealed Yandex Metrika tool icons (Webvisor, Click Map, Scroll Map) for a page.
     *
     * @param string   $path      Page path or URL.
     * @param int|null $counterId Optional explicit Yandex counter ID.
     * @param bool     $alwaysOn  Render with full opacity instead of hover reveal.
     *
     * @return string
     */
    public static function pageToolLinks(string $path, ?int $counterId = null, bool $alwaysOn = false): string
    {
        $cid = $counterId ?? static::yandexCounterId();
        if ($cid <= 0) {
            return '';
        }

        $fullUrl = static::resolvePageUrl($path);
        if ($fullUrl === '') {
            return '';
        }

        $query = http_build_query(['url' => $fullUrl]);
        $wv = htmlspecialchars("https://metrika.yandex.ru/stat/visor?id={$cid}&{$query}", ENT_QUOTES, 'UTF-8');
        $cm = htmlspecialchars("https://metrika.yandex.ru/stat/click_map?id={$cid}&{$query}", ENT_QUOTES, 'UTF-8');
        $sm = htmlspecialchars("https://metrika.yandex.ru/stat/scroll_map?id={$cid}&{$query}", ENT_QUOTES, 'UTF-8');

        $tWv = htmlspecialchars((string) trans('lavero-admin-analytics::analytics.open_webvisor'), ENT_QUOTES, 'UTF-8');
        $tCm = htmlspecialchars((string) trans('lavero-admin-analytics::analytics.open_clickmap'), ENT_QUOTES, 'UTF-8');
        $tSm = htmlspecialchars((string) trans('lavero-admin-analytics::analytics.open_scrollmap'), ENT_QUOTES, 'UTF-8');

        $cls = $alwaysOn ? 'anl-tool-links anl-tool-links--visible' : 'anl-tool-links';

        return '<span class="' . $cls . ' d-inline-flex align-items-center gap-1 ms-1">'
            . '<a href="' . $wv . '" target="_blank" rel="noopener noreferrer" class="anl-tool-btn" title="' . $tWv . '"><i class="icon-video"></i></a>'
            . '<a href="' . $cm . '" target="_blank" rel="noopener noreferrer" class="anl-tool-btn" title="' . $tCm . '"><i class="icon-mouse-pointer"></i></a>'
            . '<a href="' . $sm . '" target="_blank" rel="noopener noreferrer" class="anl-tool-btn" title="' . $tSm . '"><i class="icon-arrows-alt-v"></i></a>'
            . '</span>';
    }
}
