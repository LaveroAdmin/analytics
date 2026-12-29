<script data-exec-on-popstate>
(function () {
    'use strict';

    var SVG_NS = 'http://www.w3.org/2000/svg';

    function el(tag, attrs, text) {
        var node = document.createElementNS(SVG_NS, tag);
        if (attrs) {
            Object.keys(attrs).forEach(function (k) {
                node.setAttribute(k, String(attrs[k]));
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

    function renderLineChart(container) {
        var raw = container.getAttribute('data-chart');
        if (!raw) return;
        var cfg;
        try { cfg = JSON.parse(raw); } catch (e) { return; }

        var labels = cfg.labels || [];
        var series = cfg.series || [];
        var annotations = cfg.annotations || [];
        if (!labels.length || !series.length) {
            container.innerHTML = '<div class="text-center text-muted py-5 small">' + (cfg.emptyText || 'No data') + '</div>';
            return;
        }

        var W = 820;
        var H = parseInt(cfg.height || 260, 10);
        var pad = { top: 20, right: 20, bottom: 34, left: 54 };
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
                fill: 'var(--text-muted, #64748b)', 'font-size': 12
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

        // X-axis labels (fewer ticks on narrow/mobile containers)
        var maxTicks = (container.clientWidth && container.clientWidth < 480) ? 4 : 8;
        var xStride = Math.max(1, Math.ceil(count / maxTicks));
        for (var xi = 0; xi < count; xi += xStride) {
            var lbl = String(labels[xi]).slice(5); // MM-DD
            svg.appendChild(el('text', {
                x: xAt(xi), y: H - 10, 'text-anchor': 'middle',
                fill: 'var(--text-muted, #64748b)', 'font-size': 12
            }, lbl));
        }

        // Annotations vertical markers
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
                    stroke: col, 'stroke-width': 1.5, 'stroke-dasharray': '4,3', opacity: 0.75
                }));
                svg.appendChild(el('circle', {
                    cx: ax, cy: pad.top + 4, r: 4, fill: col, stroke: '#fff', 'stroke-width': 1
                }));
            }
        });

        // Series areas and lines
        series.forEach(function (s) {
            var data = s.data || [];
            if (!data.length) return;
            var pts = data.map(function (v, idx) {
                return xAt(idx).toFixed(1) + ',' + yAt(v).toFixed(1);
            });
            if (s.fill) {
                var firstX = xAt(0).toFixed(1);
                var lastX = xAt(data.length - 1).toFixed(1);
                var baseY = (pad.top + plotH).toFixed(1);
                var areaPath = 'M ' + firstX + ',' + baseY + ' L ' + pts.join(' L ') + ' L ' + lastX + ',' + baseY + ' Z';
                svg.appendChild(el('path', {
                    d: areaPath, fill: s.color, 'fill-opacity': s.fillOpacity || 0.12
                }));
            }
            svg.appendChild(el('polyline', {
                fill: 'none',
                stroke: s.color,
                'stroke-width': s.width || 2.2,
                'stroke-dasharray': s.dashed ? '5,4' : '',
                'stroke-linejoin': 'round',
                'stroke-linecap': 'round',
                points: pts.join(' ')
            }));
        });

        // Hover crosshair
        var cross = el('line', {
            x1: 0, y1: pad.top, x2: 0, y2: pad.top + plotH,
            stroke: 'var(--text-muted, #64748b)', 'stroke-width': 1, opacity: 0
        });
        svg.appendChild(cross);

        var tooltip = document.createElement('div');
        tooltip.className = 'anl-chart-tooltip';
        container.innerHTML = '';
        container.appendChild(svg);
        container.appendChild(tooltip);

        function showAt(clientX) {
            var rect = svg.getBoundingClientRect();
            var relX = ((clientX - rect.left) / rect.width) * W;
            var ratio = (relX - pad.left) / plotW;
            var idx = Math.round(ratio * (count - 1));
            idx = Math.max(0, Math.min(count - 1, idx));
            var cx = xAt(idx);

            cross.setAttribute('x1', cx);
            cross.setAttribute('x2', cx);
            cross.setAttribute('opacity', 0.6);

            var dateStr = labels[idx];
            var html = '<div class="fw-semibold mb-1">' + dateStr + '</div>';
            series.forEach(function (s) {
                var val = (s.data || [])[idx] ?? 0;
                html += '<div class="d-flex justify-content-between gap-3">'
                    + '<span><span class="anl-legend-dot" style="background:' + s.color + '"></span>' + s.name + '</span>'
                    + '<strong>' + fmtNum(val) + '</strong></div>';
            });
            if (annByDate[dateStr]) {
                annByDate[dateStr].forEach(function (a) {
                    var safeTitle = String(a.title || '').replace(/[&<>"']/g, function (c) {
                        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                    });
                    html += '<div class="mt-1 pt-1 border-top small" style="color:' + (a.color || '#3b82f6') + '">⚑ ' + safeTitle + '</div>';
                });
            }

            tooltip.innerHTML = html;
            tooltip.style.display = 'block';
            var leftPx = (cx / W) * rect.width;
            var tipW = tooltip.offsetWidth || 160;
            tooltip.style.left = (leftPx + 14 + tipW > rect.width ? Math.max(4, leftPx - tipW - 14) : leftPx + 14) + 'px';
            tooltip.style.top = '12px';
        }

        function hideTooltip() {
            cross.setAttribute('opacity', 0);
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
            container.innerHTML = '<div class="text-center text-muted py-4 small">' + (cfg.emptyText || 'No data') + '</div>';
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
            top.className = 'd-flex justify-content-between align-items-center small mb-1';
            var lblSpan = document.createElement('span');
            lblSpan.className = 'text-truncate fw-medium';
            lblSpan.style.maxWidth = '65%';
            lblSpan.textContent = it.label || '';
            var valSpan = document.createElement('span');
            valSpan.className = 'text-muted text-nowrap';
            valSpan.textContent = cfg.compare
                ? ('YM ' + fmtNum(it.ym) + ' / GA ' + fmtNum(it.ga))
                : (fmtNum(it.value) + (it.share !== undefined ? ' (' + it.share + '%)' : ''));
            top.appendChild(lblSpan);
            top.appendChild(valSpan);
            row.appendChild(top);

            if (cfg.compare) {
                var bar1 = document.createElement('div');
                bar1.className = 'mb-1';
                bar1.style.cssText = 'height:7px;border-radius:4px;background:var(--border-color,#e2e8f0);';
                var f1 = document.createElement('div');
                f1.style.cssText = 'height:100%;border-radius:4px;background:#FC3F1D;width:' + Math.max(0, Math.min(100, (Number(it.ym || 0) / max) * 100)).toFixed(1) + '%;';
                bar1.appendChild(f1);

                var bar2 = document.createElement('div');
                bar2.style.cssText = 'height:7px;border-radius:4px;background:var(--border-color,#e2e8f0);';
                var f2 = document.createElement('div');
                f2.style.cssText = 'height:100%;border-radius:4px;background:#4285F4;width:' + Math.max(0, Math.min(100, (Number(it.ga || 0) / max) * 100)).toFixed(1) + '%;';
                bar2.appendChild(f2);

                row.appendChild(bar1);
                row.appendChild(bar2);
            } else {
                var bar = document.createElement('div');
                bar.style.cssText = 'height:9px;border-radius:5px;background:var(--border-color,#e2e8f0);';
                var fill = document.createElement('div');
                fill.style.cssText = 'height:100%;border-radius:5px;background:' + (it.color || '#10B981') + ';width:' + Math.max(0, Math.min(100, (Number(it.value || 0) / max) * 100)).toFixed(1) + '%;';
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
            container.innerHTML = '<div class="text-center text-muted py-4 small">' + (cfg.emptyText || 'No data') + '</div>';
            return;
        }

        var palette = ['#10B981', '#4285F4', '#FC3F1D', '#f59e0b', '#8b5cf6', '#06b6d4', '#64748b'];
        var size = 148;
        var r = 54;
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
                cx: cx, cy: cy, r: r, fill: 'none', stroke: col, 'stroke-width': 20,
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
            right.className = 'text-nowrap';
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

    function initAll() {
        document.querySelectorAll('[data-anl-chart="line"]').forEach(function (el) {
            if (el.getAttribute('data-analytics-initialized') === '1') return;
            el.setAttribute('data-analytics-initialized', '1');
            renderLineChart(el);
        });
        document.querySelectorAll('[data-anl-chart="bars"]').forEach(function (el) {
            if (el.getAttribute('data-analytics-initialized') === '1') return;
            el.setAttribute('data-analytics-initialized', '1');
            renderBarChart(el);
        });
        document.querySelectorAll('[data-anl-chart="donut"]').forEach(function (el) {
            if (el.getAttribute('data-analytics-initialized') === '1') return;
            el.setAttribute('data-analytics-initialized', '1');
            renderDonut(el);
        });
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
            var origText = span ? span.textContent : '';

            btn.disabled = true;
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
                if (span) span.textContent = origText;
                if (data.ok) {
                    window.location.reload();
                } else {
                    alert(data.message || 'Sync finished with status: ' + data.status);
                }
            })
            .catch(function (err) {
                btn.disabled = false;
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
