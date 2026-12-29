<script data-exec-on-popstate>
(function () {
    'use strict';

    var SVG_NS = 'http://www.w3.org/2000/svg';
    var gradCounter = 0;

    function el(tag, attrs, text) {
        var node = document.createElementNS(SVG_NS, tag);
        if (attrs) {
            Object.keys(attrs).forEach(function (k) {
                if (attrs[k] !== undefined && attrs[k] !== null && attrs[k] !== '') {
                    node.setAttribute(k, String(attrs[k]));
                }
            });
        }
        if (text !== undefined && text !== null) {
            node.textContent = String(text);
        }
        return node;
    }

    function fmtNum(v) {
        return Number(v || 0).toLocaleString();
    }

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function buildSmoothPath(points, minY, maxY) {
        if (!points.length) return '';
        if (points.length === 1) {
            return 'M ' + points[0].x.toFixed(1) + ',' + points[0].y.toFixed(1);
        }
        var d = 'M ' + points[0].x.toFixed(1) + ',' + points[0].y.toFixed(1);
        for (var i = 0; i < points.length - 1; i++) {
            var p0 = points[i === 0 ? i : i - 1];
            var p1 = points[i];
            var p2 = points[i + 1];
            var p3 = points[i + 2 < points.length ? i + 2 : i + 1];

            var cp1x = p1.x + (p2.x - p0.x) / 6;
            var cp1y = p1.y + (p2.y - p0.y) / 6;
            var cp2x = p2.x - (p3.x - p1.x) / 6;
            var cp2y = p2.y - (p3.y - p1.y) / 6;

            // Clamp control points so smooth curves never overshoot below baseline or above peak.
            cp1y = Math.max(minY, Math.min(maxY, cp1y));
            cp2y = Math.max(minY, Math.min(maxY, cp2y));

            d += ' C ' + cp1x.toFixed(1) + ',' + cp1y.toFixed(1)
                + ' ' + cp2x.toFixed(1) + ',' + cp2y.toFixed(1)
                + ' ' + p2.x.toFixed(1) + ',' + p2.y.toFixed(1);
        }
        return d;
    }

    function renderLegend(card, series) {
        if (!card) return;
        var legendEl = card.querySelector('[data-anl-chart-legend]');
        if (!legendEl) return;
        var html = '';
        series.forEach(function (s) {
            html += '<span class="text-nowrap"><span class="anl-legend-dot" style="background:'
                + escapeHtml(s.color || '#10B981') + '"></span>' + escapeHtml(s.name || '') + '</span>';
        });
        legendEl.innerHTML = html;
    }

    function renderLineChart(container) {
        var raw = container.getAttribute('data-chart');
        if (!raw) return;
        var cfg;
        try { cfg = JSON.parse(raw); } catch (e) { return; }

        var card = container.closest('.anl-chart-card');
        var labels = cfg.labels || [];
        var metricKey = container.getAttribute('data-active-metric') || cfg.defaultMetric || '';
        var showPrev = container.getAttribute('data-show-prev');
        var includePrev = showPrev === null ? true : showPrev === '1';

        var rawSeries = (cfg.metrics && metricKey && Array.isArray(cfg.metrics[metricKey]))
            ? cfg.metrics[metricKey]
            : (cfg.series || []);

        var series = rawSeries.filter(function (s) {
            return includePrev || !s.isPrevious;
        });

        renderLegend(card, series);

        if (!labels.length || !series.length) {
            container.innerHTML = '<div class="text-center text-muted py-5 small">' + escapeHtml(cfg.emptyText || 'No data') + '</div>';
            return;
        }

        var W = 820;
        var H = parseInt(cfg.height || 270, 10);
        var pad = { top: 22, right: 20, bottom: 34, left: 54 };
        var plotW = W - pad.left - pad.right;
        var plotH = H - pad.top - pad.bottom;

        var maxVal = 0;
        series.forEach(function (s) {
            (s.data || []).forEach(function (v) {
                var n = Number(v || 0);
                if (n > maxVal) maxVal = n;
            });
        });
        maxVal = maxVal > 0 ? maxVal * 1.12 : 10;

        var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'img' });
        var defs = el('defs');
        svg.appendChild(defs);

        // Horizontal grid lines + Y ticks
        var gridSteps = 4;
        for (var g = 0; g <= gridSteps; g++) {
            var frac = g / gridSteps;
            var gy = pad.top + plotH - frac * plotH;
            var tickVal = Math.round(maxVal * frac);
            svg.appendChild(el('line', {
                x1: pad.left, y1: gy, x2: W - pad.right, y2: gy,
                stroke: 'var(--border-color, #e2e8f0)', 'stroke-dasharray': g === 0 ? '' : '3,3', 'stroke-width': 1
            }));
            svg.appendChild(el('text', {
                x: pad.left - 8, y: gy + 4, 'text-anchor': 'end',
                fill: 'var(--text-muted, #64748b)', 'font-size': 11.5
            }, fmtNum(tickVal)));
        }

        var count = labels.length;
        function xAt(i) {
            if (count <= 1) return pad.left + plotW / 2;
            return pad.left + (i / (count - 1)) * plotW;
        }
        function yAt(v) {
            return pad.top + plotH - (Math.max(0, Number(v || 0)) / maxVal) * plotH;
        }

        // X-axis labels
        var maxTicks = (container.clientWidth && container.clientWidth < 480) ? 4 : 9;
        var xStride = Math.max(1, Math.ceil(count / maxTicks));
        for (var xi = 0; xi < count; xi += xStride) {
            var lbl = String(labels[xi]).slice(5);
            svg.appendChild(el('text', {
                x: xAt(xi), y: H - 10, 'text-anchor': 'middle',
                fill: 'var(--text-muted, #64748b)', 'font-size': 11.5
            }, lbl));
        }

        // Vertical annotation markers
        var annotations = cfg.annotations || [];
        var annByDate = {};
        annotations.forEach(function (a) {
            if (!annByDate[a.date]) annByDate[a.date] = [];
            annByDate[a.date].push(a);
        });
        labels.forEach(function (dateStr, idx) {
            if (annByDate[dateStr]) {
                var ax = xAt(idx);
                var col = annByDate[dateStr][0].color || '#3b82f6';
                svg.appendChild(el('line', {
                    x1: ax, y1: pad.top, x2: ax, y2: pad.top + plotH,
                    stroke: col, 'stroke-width': 1.4, 'stroke-dasharray': '4,3', opacity: 0.72
                }));
                svg.appendChild(el('circle', {
                    cx: ax, cy: pad.top + 4, r: 4.5, fill: col, stroke: '#ffffff', 'stroke-width': 1.4
                }));
            }
        });

        var minY = pad.top;
        var maxY = pad.top + plotH;

        // Smooth cubic-Bezier gradients and lines
        series.forEach(function (s) {
            var data = s.data || [];
            if (!data.length) return;
            var pts = data.map(function (v, idx) {
                return { x: xAt(idx), y: yAt(v) };
            });
            var linePath = buildSmoothPath(pts, minY, maxY);

            if (s.fill) {
                var gradId = 'anl-grad-' + (++gradCounter);
                var grad = el('linearGradient', { id: gradId, x1: '0', y1: '0', x2: '0', y2: '1' });
                grad.appendChild(el('stop', { offset: '0%', 'stop-color': s.color, 'stop-opacity': s.fillOpacity || 0.2 }));
                grad.appendChild(el('stop', { offset: '100%', 'stop-color': s.color, 'stop-opacity': 0.0 }));
                defs.appendChild(grad);

                var areaPath = linePath
                    + ' L ' + pts[pts.length - 1].x.toFixed(1) + ',' + maxY.toFixed(1)
                    + ' L ' + pts[0].x.toFixed(1) + ',' + maxY.toFixed(1) + ' Z';
                svg.appendChild(el('path', { d: areaPath, fill: 'url(#' + gradId + ')' }));
            }

            svg.appendChild(el('path', {
                d: linePath,
                fill: 'none',
                stroke: s.color,
                'stroke-width': s.width || 2.2,
                'stroke-dasharray': s.dashed ? '5,4' : '',
                'stroke-linejoin': 'round',
                'stroke-linecap': 'round'
            }));

            if (pts.length === 1) {
                svg.appendChild(el('circle', {
                    cx: pts[0].x.toFixed(1), cy: pts[0].y.toFixed(1), r: 3.5,
                    fill: s.color, stroke: '#ffffff', 'stroke-width': 1.5
                }));
            }
        });

        // Hover crosshair + focus dots
        var cross = el('line', {
            x1: 0, y1: pad.top, x2: 0, y2: pad.top + plotH,
            stroke: 'var(--text-muted, #94a3b8)', 'stroke-width': 1, 'stroke-dasharray': '3,3', opacity: 0
        });
        svg.appendChild(cross);

        var focusDots = series.map(function (s) {
            var dot = el('circle', {
                cx: 0, cy: 0, r: s.isPrevious ? 3.5 : 4.5,
                fill: s.color, stroke: '#ffffff', 'stroke-width': 1.8, opacity: 0
            });
            svg.appendChild(dot);
            return dot;
        });

        var tooltip = document.createElement('div');
        tooltip.className = 'anl-chart-tooltip';
        container.innerHTML = '';
        container.appendChild(svg);
        container.appendChild(tooltip);

        function showAt(clientX) {
            var rect = svg.getBoundingClientRect();
            if (!rect.width) return;
            var relX = ((clientX - rect.left) / rect.width) * W;
            var ratio = (relX - pad.left) / plotW;
            var idx = Math.round(ratio * (count - 1));
            idx = Math.max(0, Math.min(count - 1, idx));
            var cx = xAt(idx);

            cross.setAttribute('x1', cx);
            cross.setAttribute('x2', cx);
            cross.setAttribute('opacity', 0.75);

            var dateStr = labels[idx];
            var html = '<div class="fw-semibold mb-1" style="opacity:0.9;">' + escapeHtml(dateStr) + '</div>';
            series.forEach(function (s, sIdx) {
                var val = (s.data || [])[idx] ?? 0;
                if (focusDots[sIdx]) {
                    focusDots[sIdx].setAttribute('cx', cx.toFixed(1));
                    focusDots[sIdx].setAttribute('cy', yAt(val).toFixed(1));
                    focusDots[sIdx].setAttribute('opacity', 1);
                }
                html += '<div class="d-flex justify-content-between align-items-center gap-3">'
                    + '<span class="text-nowrap"><span class="anl-legend-dot" style="background:' + escapeHtml(s.color) + '"></span>' + escapeHtml(s.name) + '</span>'
                    + '<strong>' + fmtNum(val) + '</strong></div>';
            });
            if (annByDate[dateStr]) {
                annByDate[dateStr].forEach(function (a) {
                    html += '<div class="mt-1 pt-1 small" style="border-top:1px solid rgba(255,255,255,0.14);color:' + escapeHtml(a.color || '#60a5fa') + ';">⚑ ' + escapeHtml(a.title || '') + '</div>';
                });
            }

            tooltip.innerHTML = html;
            tooltip.style.display = 'block';
            var leftPx = (cx / W) * rect.width;
            var tipW = tooltip.offsetWidth || 165;
            tooltip.style.left = (leftPx + 14 + tipW > rect.width ? Math.max(4, leftPx - tipW - 14) : leftPx + 14) + 'px';
            tooltip.style.top = '12px';
        }

        function hideTooltip() {
            cross.setAttribute('opacity', 0);
            focusDots.forEach(function (d) { d.setAttribute('opacity', 0); });
            tooltip.style.display = 'none';
        }

        svg.addEventListener('mousemove', function (e) { showAt(e.clientX); });
        svg.addEventListener('mouseleave', hideTooltip);
        svg.addEventListener('touchstart', function (e) {
            if (e.touches && e.touches[0]) showAt(e.touches[0].clientX);
        }, { passive: true });
        svg.addEventListener('touchmove', function (e) {
            if (e.touches && e.touches[0]) showAt(e.touches[0].clientX);
        }, { passive: true });
        svg.addEventListener('touchend', function () {
            setTimeout(hideTooltip, 1800);
        }, { passive: true });
    }

    function renderBarChart(container) {
        var raw = container.getAttribute('data-chart');
        if (!raw) return;
        var cfg;
        try { cfg = JSON.parse(raw); } catch (e) { return; }

        var items = cfg.items || [];
        if (!items.length) {
            container.innerHTML = '<div class="text-center text-muted py-4 small">' + escapeHtml(cfg.emptyText || 'No data') + '</div>';
            return;
        }

        var max = 1;
        items.forEach(function (it) {
            if (Number(it.ym || 0) > max) max = Number(it.ym);
            if (Number(it.ga || 0) > max) max = Number(it.ga);
            if (Number(it.value || 0) > max) max = Number(it.value);
        });

        var wrapper = document.createElement('div');
        wrapper.className = 'd-flex flex-column gap-2';

        items.forEach(function (it) {
            var row = document.createElement('div');
            var top = document.createElement('div');
            top.className = 'd-flex justify-content-between align-items-center small mb-1 gap-2';
            var lblSpan = document.createElement('span');
            lblSpan.className = 'text-truncate fw-medium';
            lblSpan.style.maxWidth = '62%';
            lblSpan.textContent = it.label || '';
            var valSpan = document.createElement('span');
            valSpan.className = 'text-muted text-nowrap tabular-nums';
            valSpan.textContent = cfg.compare
                ? ('YM ' + fmtNum(it.ym) + ' / GA ' + fmtNum(it.ga))
                : (fmtNum(it.value) + (it.share !== undefined ? ' (' + it.share + '%)' : ''));
            top.appendChild(lblSpan);
            top.appendChild(valSpan);
            row.appendChild(top);

            if (cfg.compare) {
                var bar1 = document.createElement('div');
                bar1.className = 'anl-bar-track mb-1';
                var f1 = document.createElement('span');
                f1.style.cssText = 'background:#FC3F1D;width:' + Math.max(0, Math.min(100, (Number(it.ym || 0) / max) * 100)).toFixed(1) + '%;';
                bar1.appendChild(f1);

                var bar2 = document.createElement('div');
                bar2.className = 'anl-bar-track';
                var f2 = document.createElement('span');
                f2.style.cssText = 'background:#4285F4;width:' + Math.max(0, Math.min(100, (Number(it.ga || 0) / max) * 100)).toFixed(1) + '%;';
                bar2.appendChild(f2);

                row.appendChild(bar1);
                row.appendChild(bar2);
            } else {
                var bar = document.createElement('div');
                bar.className = 'anl-bar-track';
                var fill = document.createElement('span');
                fill.style.cssText = 'background:' + (it.color || '#10B981') + ';width:' + Math.max(0, Math.min(100, (Number(it.value || 0) / max) * 100)).toFixed(1) + '%;';
                bar.appendChild(fill);
                row.appendChild(bar);
            }

            wrapper.appendChild(row);
        });

        container.innerHTML = '';
        container.appendChild(wrapper);
    }

    function renderDonut(container) {
        var raw = container.getAttribute('data-chart');
        if (!raw) return;
        var cfg;
        try { cfg = JSON.parse(raw); } catch (e) { return; }

        var items = (cfg.items || []).filter(function (i) { return Number(i.value || 0) > 0; });
        var total = items.reduce(function (sum, i) { return sum + Number(i.value || 0); }, 0);
        if (!items.length || total <= 0) {
            container.innerHTML = '<div class="text-center text-muted py-4 small">' + escapeHtml(cfg.emptyText || 'No data') + '</div>';
            return;
        }

        var palette = ['#10B981', '#4285F4', '#FC3F1D', '#f59e0b', '#8b5cf6', '#06b6d4', '#64748b'];
        var size = parseInt(cfg.size || 144, 10);
        var strokeW = parseInt(cfg.stroke || 18, 10);
        var r = (size / 2) - (strokeW / 2) - 4;
        var cx = size / 2;
        var cy = size / 2;
        var circ = 2 * Math.PI * r;
        var offset = 0;

        var svg = el('svg', { width: size, height: size, viewBox: '0 0 ' + size + ' ' + size, style: 'flex-shrink:0;width:' + size + 'px;' });
        items.forEach(function (it, idx) {
            var val = Number(it.value || 0);
            var seg = (val / total) * circ;
            var col = it.color || palette[idx % palette.length];
            svg.appendChild(el('circle', {
                cx: cx, cy: cy, r: r, fill: 'none', stroke: col, 'stroke-width': strokeW,
                'stroke-dasharray': seg.toFixed(2) + ' ' + circ.toFixed(2),
                'stroke-dashoffset': (-offset).toFixed(2),
                transform: 'rotate(-90 ' + cx + ' ' + cy + ')'
            }));
            offset += seg;
        });

        svg.appendChild(el('text', {
            x: cx, y: cy + 5, 'text-anchor': 'middle',
            fill: 'var(--text-color, #0f172a)', 'font-size': 15, 'font-weight': 700
        }, fmtNum(total)));

        var legend = document.createElement('div');
        legend.className = 'd-flex flex-column gap-1 flex-grow-1 small min-w-0';
        items.forEach(function (it, idx) {
            var col = it.color || palette[idx % palette.length];
            var pct = ((Number(it.value || 0) / total) * 100).toFixed(1);
            var line = document.createElement('div');
            line.className = 'd-flex align-items-center justify-content-between gap-2';
            var left = document.createElement('span');
            left.className = 'text-truncate';
            var dot = document.createElement('span');
            dot.className = 'anl-legend-dot';
            dot.style.backgroundColor = col;
            left.appendChild(dot);
            left.appendChild(document.createTextNode(it.label || ''));
            var right = document.createElement('strong');
            right.className = 'text-nowrap tabular-nums';
            right.textContent = pct + '%';
            line.appendChild(left);
            line.appendChild(right);
            legend.appendChild(line);
        });

        var flex = document.createElement('div');
        flex.className = 'd-flex flex-wrap align-items-center gap-3 justify-content-center';
        flex.appendChild(svg);
        flex.appendChild(legend);

        container.innerHTML = '';
        container.appendChild(flex);
    }

    function bindChartControls(scope) {
        scope.querySelectorAll('.anl-chart-card').forEach(function (card) {
            if (card.getAttribute('data-anl-controls-bound') === '1') return;
            card.setAttribute('data-anl-controls-bound', '1');

            var chartEl = card.querySelector('[data-anl-chart="line"]');
            if (!chartEl) return;

            card.querySelectorAll('[data-anl-chart-metric]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var metric = btn.getAttribute('data-anl-chart-metric') || '';
                    card.querySelectorAll('[data-anl-chart-metric]').forEach(function (b) {
                        b.classList.toggle('active', b === btn);
                    });
                    chartEl.setAttribute('data-active-metric', metric);
                    renderLineChart(chartEl);
                });
            });

            var compareToggle = card.querySelector('[data-anl-chart-compare]');
            if (compareToggle) {
                compareToggle.addEventListener('change', function () {
                    chartEl.setAttribute('data-show-prev', compareToggle.checked ? '1' : '0');
                    renderLineChart(chartEl);
                });
            }
        });
    }

    function bindTables(scope) {
        scope.querySelectorAll('[data-anl-table-filter]').forEach(function (input) {
            if (input.getAttribute('data-anl-bound') === '1') return;
            input.setAttribute('data-anl-bound', '1');
            input.addEventListener('input', function () {
                var sel = input.getAttribute('data-anl-table-filter');
                var table = sel ? document.querySelector(sel) : null;
                if (!table) return;
                var term = (input.value || '').trim().toLowerCase();
                var visible = 0;
                table.querySelectorAll('tbody tr').forEach(function (tr) {
                    var match = term === '' || (tr.textContent || '').toLowerCase().indexOf(term) !== -1;
                    tr.style.display = match ? '' : 'none';
                    if (match) visible++;
                });
                var countBadge = document.querySelector('[data-anl-table-count="' + sel + '"]');
                if (countBadge) {
                    countBadge.textContent = String(visible);
                }
            });
        });

        scope.querySelectorAll('th[data-anl-sort]').forEach(function (th) {
            if (th.getAttribute('data-anl-bound') === '1') return;
            th.setAttribute('data-anl-bound', '1');
            th.addEventListener('click', function () {
                var table = th.closest('table');
                var tbody = table ? table.querySelector('tbody') : null;
                if (!tbody) return;
                var index = Array.prototype.indexOf.call(th.parentNode.children, th);
                var type = th.getAttribute('data-anl-sort');
                var asc = th.getAttribute('data-anl-dir') !== 'asc';

                th.parentNode.querySelectorAll('th[data-anl-sort]').forEach(function (other) {
                    other.setAttribute('data-anl-dir', '');
                    other.classList.remove('anl-sort-asc', 'anl-sort-desc');
                });
                th.setAttribute('data-anl-dir', asc ? 'asc' : 'desc');
                th.classList.add(asc ? 'anl-sort-asc' : 'anl-sort-desc');

                var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));
                rows.sort(function (a, b) {
                    var cellA = a.children[index];
                    var cellB = b.children[index];
                    if (type === 'num') {
                        var rawA = cellA ? (cellA.getAttribute('data-anl-val') ?? cellA.textContent.replace(/\s+/g, '').replace(',', '.')) : '0';
                        var rawB = cellB ? (cellB.getAttribute('data-anl-val') ?? cellB.textContent.replace(/\s+/g, '').replace(',', '.')) : '0';
                        var va = parseFloat(rawA) || 0;
                        var vb = parseFloat(rawB) || 0;
                        return asc ? va - vb : vb - va;
                    }
                    var ta = (cellA ? cellA.textContent : '').trim().toLowerCase();
                    var tb = (cellB ? cellB.textContent : '').trim().toLowerCase();
                    return asc ? ta.localeCompare(tb) : tb.localeCompare(ta);
                });
                rows.forEach(function (tr) { tbody.appendChild(tr); });
            });
        });
    }

    function initAll() {
        document.querySelectorAll('[data-anl-chart="line"]').forEach(function (node) {
            if (node.getAttribute('data-analytics-initialized') === '1') return;
            node.setAttribute('data-analytics-initialized', '1');
            renderLineChart(node);
        });
        document.querySelectorAll('[data-anl-chart="bars"]').forEach(function (node) {
            if (node.getAttribute('data-analytics-initialized') === '1') return;
            node.setAttribute('data-analytics-initialized', '1');
            renderBarChart(node);
        });
        document.querySelectorAll('[data-anl-chart="donut"]').forEach(function (node) {
            if (node.getAttribute('data-analytics-initialized') === '1') return;
            node.setAttribute('data-analytics-initialized', '1');
            renderDonut(node);
        });
        bindChartControls(document);
        bindTables(document);
    }

    if (!window.__laveroAnalyticsBound) {
        window.__laveroAnalyticsBound = true;

        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-anl-sync]');
            if (!btn) return;
            e.preventDefault();
            if (btn.disabled) return;

            var url = btn.getAttribute('data-sync-url');
            var from = btn.getAttribute('data-from') || '';
            var to = btn.getAttribute('data-to') || '';
            var providerSel = btn.getAttribute('data-provider-target');
            var daysSel = btn.getAttribute('data-days-target');
            var provider = btn.getAttribute('data-provider') || 'all';
            if (providerSel) {
                var pEl = document.querySelector(providerSel);
                if (pEl && pEl.value) provider = pEl.value;
            }
            if (daysSel) {
                var dEl = document.querySelector(daysSel);
                if (dEl && dEl.value) {
                    var days = parseInt(dEl.value, 10);
                    if (days > 0) {
                        var end = new Date();
                        var start = new Date();
                        start.setDate(end.getDate() - (days - 1));
                        to = end.toISOString().slice(0, 10);
                        from = start.toISOString().slice(0, 10);
                    }
                }
            }
            var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            var span = btn.querySelector('span');
            var icon = btn.querySelector('[data-anl-sync-icon]');
            var origText = span ? span.textContent : '';

            btn.disabled = true;
            if (icon) icon.classList.add('anl-spin');
            if (span) span.textContent = '...';

            fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ provider: provider, from: from, to: to })
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                btn.disabled = false;
                if (icon) icon.classList.remove('anl-spin');
                if (span) span.textContent = origText;
                if (data.ok) {
                    if (data.status === 'partial' && data.message) {
                        if (window.admin && admin.toastr && typeof admin.toastr.warning === 'function') {
                            admin.toastr.warning(data.message);
                        } else {
                            alert(data.message);
                        }
                    }
                    window.location.reload();
                } else {
                    alert(data.message || 'Sync finished with status: ' + data.status);
                }
            })
            .catch(function (err) {
                btn.disabled = false;
                if (icon) icon.classList.remove('anl-spin');
                if (span) span.textContent = origText;
                alert(err.message || 'Sync request failed');
            });
        });

        document.addEventListener('pjax:end', initAll);
        document.addEventListener('pjax:complete', initAll);
    }

    initAll();
})();
</script>
