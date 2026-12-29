@include('lavero-admin-analytics::partials.styles')

<div class="anl-source-wizard">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <div class="fw-semibold small">
            <i class="icon-magic text-primary me-1"></i>{{ trans('lavero-admin-analytics::analytics.source_wizard_title') }}
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-xs btn-outline-primary text-nowrap" id="anl-src-inspect-btn">
                <i class="icon-search me-1"></i>{{ trans('lavero-admin-analytics::analytics.source_autofill_btn') }}
            </button>
            <button type="button" class="btn btn-xs btn-outline-success text-nowrap" id="anl-src-preview-btn">
                <i class="icon-link me-1"></i>{{ trans('lavero-admin-analytics::analytics.source_preview_btn') }}
            </button>
        </div>
    </div>

    @if(!empty($discovered))
        <div class="mb-2">
            <div class="text-muted small mb-1">{{ trans('lavero-admin-analytics::analytics.source_pick_model') }}:</div>
            <div class="d-flex flex-wrap gap-2">
                @foreach($discovered as $m)
                    <button type="button"
                            class="btn btn-xs {{ $currentModel === $m['class'] ? 'btn-primary' : 'btn-outline-secondary' }} d-inline-flex align-items-center gap-1"
                            data-anl-pick-model="{{ $m['class'] }}">
                        <span>{{ $m['name'] }}</span>
                        @if(!empty($m['registered']))
                            <span class="badge anl-badge-up ms-1" style="font-size:0.65rem;padding:0.15em 0.4em;">{{ trans('lavero-admin-analytics::analytics.source_registered_badge') }}</span>
                        @endif
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    <div id="anl-src-cols-wrap" class="{{ empty($columns) ? 'd-none' : '' }} mt-2">
        <div class="text-muted small mb-1">{{ trans('lavero-admin-analytics::analytics.source_columns_hint') }}:</div>
        <div id="anl-src-cols-list" class="d-flex flex-wrap gap-1">
            @foreach($columns as $col)
                <button type="button" class="anl-col-chip" data-anl-col="{{ $col }}">&#123;{{ $col }}&#125;</button>
            @endforeach
        </div>
    </div>

    <div id="anl-src-status" class="d-none mt-2 small"></div>

    <div id="anl-src-preview-box" class="d-none mt-3 border rounded" style="background:var(--card-bg,#fff);">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 border-bottom small">
            <strong id="anl-src-preview-summary"></strong>
            <span class="text-muted">{{ trans('lavero-admin-analytics::analytics.source_preview_samples') }}</span>
        </div>
        <div id="anl-src-preview-list" class="small"></div>
    </div>
</div>

<script data-exec-on-popstate>
(function () {
    'use strict';

    var inspectUrl = @json(route('analytics.sources.inspect'));
    var previewUrl = @json(route('analytics.sources.preview'));
    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    var labels = {
        loading: @json(trans('lavero-admin-analytics::analytics.loading')),
        filled: @json(trans('lavero-admin-analytics::analytics.source_autofilled_msg')),
        matched: @json(trans('lavero-admin-analytics::analytics.source_preview_matched')),
        notMatched: @json(trans('lavero-admin-analytics::analytics.source_preview_not_matched')),
        summary: @json(trans('lavero-admin-analytics::analytics.source_preview_summary')),
        emptyUrl: @json(trans('lavero-admin-analytics::analytics.source_preview_empty_url')),
        noSamples: @json(trans('lavero-admin-analytics::analytics.source_preview_no_samples')),
        error: @json(trans('lavero-admin-analytics::analytics.request_failed'))
    };

    function field(name) {
        return document.querySelector('input[name="' + name + '"]');
    }

    function setField(name, val) {
        var el = field(name);
        if (el && val !== undefined && val !== null) {
            el.value = String(val);
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    function setStatus(cls, text) {
        var box = document.getElementById('anl-src-status');
        if (!box) return;
        box.className = 'mt-2 small alert ' + cls + ' py-2 px-3 mb-0';
        box.textContent = text;
    }

    function renderColumns(cols) {
        var wrap = document.getElementById('anl-src-cols-wrap');
        var list = document.getElementById('anl-src-cols-list');
        if (!wrap || !list) return;
        list.innerHTML = '';
        if (!Array.isArray(cols) || !cols.length) {
            wrap.classList.add('d-none');
            return;
        }
        cols.forEach(function (c) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'anl-col-chip';
            btn.setAttribute('data-anl-col', c);
            btn.textContent = '{' + c + '}';
            list.appendChild(btn);
        });
        wrap.classList.remove('d-none');
    }

    function runInspect(modelClass) {
        var cls = (modelClass || (field('model_class')?.value || '')).trim();
        if (!cls) return;
        setStatus('alert-secondary', labels.loading);
        fetch(inspectUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json'
            },
            body: JSON.stringify({ model_class: cls })
        })
        .then(function (r) { return r.json(); })
        .then(function (res) {
            if (!res || !res.ok) {
                setStatus('alert-danger', (res && res.error) ? res.error : labels.error);
                return;
            }
            var s = res.suggestions || {};
            Object.keys(s).forEach(function (k) { setField(k, s[k]); });
            renderColumns(res.columns || []);
            setStatus('alert-success', labels.filled.replace(':table', res.table || '').replace(':count', String(res.total_records || 0)));
            runPreview();
        })
        .catch(function (err) {
            setStatus('alert-danger', err.message || labels.error);
        });
    }

    function runPreview() {
        var box = document.getElementById('anl-src-preview-box');
        var list = document.getElementById('anl-src-preview-list');
        var sum = document.getElementById('anl-src-preview-summary');
        if (!box || !list || !sum) return;

        var payload = {
            model_class: (field('model_class')?.value || '').trim(),
            url_pattern: (field('url_pattern')?.value || '').trim(),
            title_column: (field('title_column')?.value || 'title').trim(),
            slug_column: (field('slug_column')?.value || 'slug').trim(),
            status_column: (field('status_column')?.value || '').trim(),
            status_value: (field('status_value')?.value || '').trim()
        };
        if (!payload.model_class || !payload.url_pattern) return;

        list.innerHTML = '<div class="px-3 py-2 text-muted">' + labels.loading + '</div>';
        box.classList.remove('d-none');

        fetch(previewUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
        })
        .then(function (r) { return r.json(); })
        .then(function (res) {
            if (!res || !res.ok) {
                list.innerHTML = '<div class="px-3 py-2 text-danger"></div>';
                list.firstChild.textContent = (res && res.error) ? res.error : labels.error;
                sum.textContent = '';
                return;
            }
            sum.textContent = labels.summary
                .replace(':matched', String(res.total_matched || 0))
                .replace(':total', String(res.total_sampled || 0));

            list.innerHTML = '';
            var samples = res.samples || [];
            if (!samples.length) {
                var empty = document.createElement('div');
                empty.className = 'px-3 py-2 text-muted';
                empty.textContent = labels.noSamples;
                list.appendChild(empty);
                return;
            }

            samples.forEach(function (item) {
                var row = document.createElement('div');
                row.className = 'anl-preview-row';

                var left = document.createElement('div');
                left.className = 'min-w-0';
                var titleEl = document.createElement('div');
                titleEl.className = 'fw-medium text-truncate';
                titleEl.style.maxWidth = '420px';
                titleEl.textContent = item.title || ('#' + item.id);
                var urlEl = document.createElement('code');
                urlEl.className = 'small text-break';
                urlEl.textContent = item.url || labels.emptyUrl;
                left.appendChild(titleEl);
                left.appendChild(urlEl);

                var badge = document.createElement('span');
                if (item.matched) {
                    badge.className = 'badge anl-badge-up text-nowrap';
                    badge.textContent = labels.matched.replace(':views', String(item.matched_views || 0));
                } else {
                    badge.className = 'badge anl-badge-neutral text-nowrap';
                    badge.textContent = labels.notMatched;
                }

                row.appendChild(left);
                row.appendChild(badge);
                list.appendChild(row);
            });
        })
        .catch(function (err) {
            list.innerHTML = '<div class="px-3 py-2 text-danger"></div>';
            list.firstChild.textContent = err.message || labels.error;
        });
    }

    var inspectBtn = document.getElementById('anl-src-inspect-btn');
    if (inspectBtn && !inspectBtn.getAttribute('data-bound')) {
        inspectBtn.setAttribute('data-bound', '1');
        inspectBtn.addEventListener('click', function () { runInspect(''); });
    }

    var previewBtn = document.getElementById('anl-src-preview-btn');
    if (previewBtn && !previewBtn.getAttribute('data-bound')) {
        previewBtn.setAttribute('data-bound', '1');
        previewBtn.addEventListener('click', runPreview);
    }

    if (!window.__laveroAnalyticsSourceWizardBound) {
        window.__laveroAnalyticsSourceWizardBound = true;
        document.addEventListener('click', function (e) {
            var pickBtn = e.target.closest('[data-anl-pick-model]');
            if (pickBtn) {
                e.preventDefault();
                runInspect(pickBtn.getAttribute('data-anl-pick-model'));
                return;
            }
            var chip = e.target.closest('[data-anl-col]');
            if (chip) {
                e.preventDefault();
                var urlInput = field('url_pattern');
                if (urlInput) {
                    var token = '{' + chip.getAttribute('data-anl-col') + '}';
                    var start = urlInput.selectionStart || urlInput.value.length;
                    var end = urlInput.selectionEnd || urlInput.value.length;
                    urlInput.value = urlInput.value.slice(0, start) + token + urlInput.value.slice(end);
                    urlInput.focus();
                }
            }
        });
    }
})();
</script>
