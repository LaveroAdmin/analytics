<style>
    /* Card base & spacing (never apply overflow: hidden to .card or .lavero-screen-panel) */
    .anl-card {
        margin-bottom: 1.25rem;
        border-radius: 10px;
    }
    .row > [class*="col-"] > .anl-card,
    .row > [class*="col-"] > .anl-kpi-card {
        margin-bottom: 0;
    }
    .anl-card > .card-header {
        padding: 0.9rem 1.25rem;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem 1rem;
    }
    .anl-card > .card-header .card-title {
        float: none !important;
        font-size: 1rem;
        font-weight: 600;
        line-height: 1.4;
        margin-bottom: 0;
        display: inline-flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.4rem;
    }
    .anl-card > .card-body {
        padding: 1.25rem;
    }
    .anl-card > .card-body.p-0 {
        padding: 0 !important;
    }
    .anl-card > .card-footer {
        padding: 1rem 1.25rem;
        margin-bottom: 0;
        background-color: var(--card-bg, transparent);
        border-top: 1px solid var(--border-color, #e2e8f0);
    }

    /* KPI Cards */
    .anl-kpi-card {
        margin-bottom: 1rem;
        border-radius: 10px;
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .anl-kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.07);
    }
    .anl-kpi-card > .card-body {
        padding: 1.1rem 1.25rem;
    }
    .anl-kpi-value {
        display: flex;
        align-items: baseline;
        flex-wrap: wrap;
        gap: 0.45rem;
        margin-bottom: 0.35rem;
        line-height: 1.2;
    }
    .anl-kpi-icon {
        width: 42px;
        height: 42px;
        flex-shrink: 0;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
    }

    /* Provider accents & high-contrast theme-safe badges */
    .anl-badge-ym {
        background-color: #FC3F1D !important;
        color: #ffffff !important;
        border: 1px solid #e03414 !important;
    }
    .anl-badge-ga {
        background-color: #4285F4 !important;
        color: #ffffff !important;
        border: 1px solid #2b6fe0 !important;
    }
    .anl-badge-comb {
        background-color: #10B981 !important;
        color: #ffffff !important;
        border: 1px solid #059669 !important;
    }
    .anl-badge-neutral {
        background-color: #f1f5f9 !important;
        color: #334155 !important;
        border: 1px solid #cbd5e1 !important;
    }
    .anl-badge-up {
        background-color: #dcfce7 !important;
        color: #166534 !important;
        border: 1px solid #bbf7d0 !important;
    }
    .anl-badge-down {
        background-color: #fee2e2 !important;
        color: #991b1b !important;
        border: 1px solid #fecaca !important;
    }
    .anl-badge-warn {
        background-color: #fef3c7 !important;
        color: #92400e !important;
        border: 1px solid #fde68a !important;
    }
    .anl-code-preview {
        background-color: var(--code-bg, #f8fafc);
        color: var(--text-color, #0f172a);
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 8px;
        padding: 0.75rem 0.9rem;
        font-size: 0.78rem;
        line-height: 1.5;
        max-height: 220px;
        overflow: auto;
        white-space: pre-wrap;
        word-break: break-word;
        margin-bottom: 0;
    }
    .anl-db-stat {
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 8px;
        padding: 0.65rem 0.85rem;
        background-color: var(--card-bg, #ffffff);
        text-align: center;
    }
    .anl-counter-item {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        width: 100%;
        text-align: left;
        padding: 0.55rem 0.75rem;
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 8px;
        background-color: var(--card-bg, #ffffff);
        color: var(--text-color, #0f172a);
        cursor: pointer;
        transition: border-color 0.15s ease, background-color 0.15s ease;
    }
    .anl-counter-item:hover {
        border-color: #FC3F1D;
        background-color: rgba(252, 63, 29, 0.05);
    }
    .anl-source-wizard {
        padding: 1rem 1.25rem;
    }
    .anl-col-chip {
        display: inline-flex;
        align-items: center;
        padding: 0.22rem 0.55rem;
        font-size: 0.78rem;
        font-family: var(--bs-font-monospace, monospace);
        border-radius: 6px;
        border: 1px solid var(--border-color, #cbd5e1);
        background-color: var(--card-bg, #ffffff);
        color: var(--text-color, #0f172a);
        cursor: pointer;
        transition: border-color 0.15s ease, background-color 0.15s ease;
    }
    .anl-col-chip:hover {
        border-color: var(--bs-primary, #0d6efd);
        background-color: rgba(13, 110, 253, 0.08);
    }
    .anl-preview-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.45rem 0.65rem;
        border-bottom: 1px solid var(--border-color, #e2e8f0);
    }
    .anl-preview-row:last-child {
        border-bottom: none;
    }
    .anl-dot-ym { background-color: #FC3F1D; }
    .anl-dot-ga { background-color: #4285F4; }
    .anl-dot-comb { background-color: #10B981; }
    .anl-dot-prev { background-color: #94a3b8; }
    .anl-legend-dot {
        display: inline-block;
        width: 10px;
        height: 10px;
        border-radius: 50%;
        margin-right: 0.35rem;
        vertical-align: middle;
        flex-shrink: 0;
    }
    .anl-status-strip {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem 1rem;
    }
    .anl-action-group {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }

    /* Toolbar */
    .anl-toolbar {
        background-color: var(--card-bg, #ffffff);
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 10px;
        padding: 0.85rem 1rem;
        margin-bottom: 1.25rem;
    }
    .anl-toolbar-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
    }
    .anl-toolbar-group {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.6rem;
    }
    .anl-date-range {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        flex-wrap: nowrap;
    }
    .anl-date-range input[type="date"] {
        width: 140px;
        min-width: 0;
    }
    .anl-btn-group-full {
        display: inline-flex;
    }

    /* Scrollable pills on narrow viewports */
    .anl-pills-scroll {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .anl-pills-scroll .nav-link {
        padding: 0.42rem 0.8rem;
        font-size: 0.875rem;
        border-radius: 8px;
        white-space: nowrap;
    }

    /* Charts & tooltip */
    .anl-chart-wrap {
        position: relative;
        width: 100%;
        min-height: 220px;
        touch-action: pan-y;
    }
    .anl-chart-wrap svg {
        display: block;
        width: 100%;
        height: auto;
    }
    .anl-chart-tooltip {
        position: absolute;
        z-index: 30;
        pointer-events: none;
        background-color: var(--card-bg, #ffffff);
        color: var(--text-color, #0f172a);
        border: 1px solid var(--border-color, #cbd5e1);
        border-radius: 8px;
        padding: 0.55rem 0.75rem;
        font-size: 0.78rem;
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.14);
        min-width: 155px;
        max-width: calc(100% - 12px);
        display: none;
    }

    /* Tables */
    .anl-table thead th,
    .anl-table tbody td {
        padding: 0.75rem 0.9rem;
        vertical-align: middle;
    }
    .anl-table thead th:first-child,
    .anl-table tbody td:first-child {
        padding-left: 1.25rem;
    }
    .anl-table thead th:last-child,
    .anl-table tbody td:last-child {
        padding-right: 1.25rem;
    }

    /* Health ring & insights */
    .anl-health-ring {
        width: 96px;
        height: 96px;
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .anl-health-ring .anl-health-value {
        position: absolute;
        font-size: 1.45rem;
        font-weight: 700;
        line-height: 1;
    }
    .anl-insight-item {
        display: flex;
        align-items: flex-start;
        gap: 0.75rem;
        padding: 0.75rem 0.9rem;
        border-radius: 8px;
        border: 1px solid var(--border-color, #e2e8f0);
        background-color: var(--code-bg, #f8fafc);
    }

    /* Settings & Guided Onboarding */
    .anl-settings-card > .card-header {
        padding: 0;
        border-bottom: none;
        display: block;
    }
    .anl-settings-tabs {
        display: flex;
        flex-wrap: wrap;
        padding: 0.85rem 1.35rem 0;
        gap: 0.35rem;
        border-bottom: 1px solid var(--border-color, #dee2e6);
    }
    .anl-settings-tabs .nav-link {
        padding: 0.65rem 1rem;
        font-weight: 500;
        color: var(--text-muted, #64748b);
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        white-space: nowrap;
    }
    .anl-settings-tabs .nav-link.active {
        background-color: var(--card-bg, #ffffff);
        color: var(--text-color, #0f172a);
        border-color: var(--border-color, #dee2e6) var(--border-color, #dee2e6) var(--card-bg, #ffffff);
    }
    .anl-settings-card > .card-body {
        padding: 1.35rem 1.5rem;
    }
    .anl-settings-card > .card-footer {
        padding: 1rem 1.5rem;
    }
    .anl-provider-status-card {
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 10px;
        background-color: var(--card-bg, #ffffff);
        padding: 1rem 1.15rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.85rem;
        height: 100%;
    }
    .anl-quick-paste {
        border: 1px dashed var(--border-color, #cbd5e1);
        border-radius: 10px;
        background-color: var(--code-bg, #f8fafc);
        padding: 1rem 1.15rem;
        margin-bottom: 1.5rem;
    }
    .anl-provider-panel {
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 10px;
        padding: 1.25rem;
        background-color: var(--card-bg, #ffffff);
        height: 100%;
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }
    .anl-provider-panel-head {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.65rem;
        padding-bottom: 0.85rem;
        border-bottom: 1px solid var(--border-color, #e2e8f0);
    }
    .anl-step-card {
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 8px;
        padding: 1rem;
        background-color: var(--code-bg, #f8fafc);
    }
    .anl-step-title {
        display: flex;
        align-items: center;
        gap: 0.55rem;
        font-weight: 600;
        font-size: 0.92rem;
        margin-bottom: 0.75rem;
    }
    .anl-step-num {
        width: 24px;
        height: 24px;
        border-radius: 50%;
        background-color: var(--bs-primary, #0d6efd);
        color: #fff;
        font-size: 0.78rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .anl-step-num--ym {
        background-color: #FC3F1D;
    }
    .anl-step-num--ga {
        background-color: #4285F4;
    }
    .anl-dropzone {
        position: relative;
        border: 2px dashed var(--border-color, #cbd5e1);
        border-radius: 8px;
        background-color: var(--card-bg, #ffffff);
        padding: 1.1rem 1rem;
        text-align: center;
        cursor: pointer;
        transition: border-color 0.15s ease, background-color 0.15s ease;
    }
    .anl-dropzone:hover,
    .anl-dropzone.is-dragover {
        border-color: #4285F4;
        background-color: rgba(66, 133, 244, 0.06);
    }
    .anl-dropzone.is-valid {
        border-color: #10B981;
        background-color: rgba(16, 185, 129, 0.06);
    }
    .anl-dropzone.is-invalid {
        border-color: #ef4444;
        background-color: rgba(239, 68, 68, 0.06);
    }
    .anl-dropzone input[type="file"] {
        position: absolute;
        inset: 0;
        opacity: 0;
        cursor: pointer;
        width: 100%;
        height: 100%;
    }
    .anl-details {
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 8px;
        background-color: var(--card-bg, #ffffff);
    }
    .anl-details > summary {
        padding: 0.7rem 0.95rem;
        font-size: 0.875rem;
        font-weight: 500;
        cursor: pointer;
        list-style: none;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        user-select: none;
    }
    .anl-details > summary::-webkit-details-marker {
        display: none;
    }
    .anl-details > summary::after {
        content: "+";
        font-weight: 700;
        font-size: 1rem;
        color: var(--text-muted, #64748b);
    }
    .anl-details[open] > summary::after {
        content: "−";
    }
    .anl-details[open] > summary {
        border-bottom: 1px solid var(--border-color, #e2e8f0);
    }
    .anl-details-body {
        padding: 0.95rem;
    }
    .anl-guide-list {
        padding-left: 1.2rem;
        margin-bottom: 0.75rem;
    }
    .anl-guide-list li {
        margin-bottom: 0.45rem;
        line-height: 1.45;
    }
    .anl-hint-box {
        background-color: var(--code-bg, #f8fafc);
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 8px;
        padding: 0.9rem 1rem;
    }
    .anl-copy-snippet {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 0.65rem 0.85rem;
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 8px;
        background-color: var(--card-bg, #ffffff);
        flex-wrap: wrap;
    }
    .anl-secret-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.4rem 0.75rem;
        margin-top: 0.45rem;
        font-size: 0.82rem;
    }
    .anl-secret-row code {
        word-break: break-all;
    }
    .anl-provider-bar {
        display: flex;
        height: 8px;
        border-radius: 4px;
        background-color: var(--border-color, #e2e8f0);
        overflow: hidden;
    }

    /* Dark mode support */
    [data-bs-theme="dark"] .anl-chart-tooltip {
        box-shadow: 0 10px 24px rgba(0, 0, 0, 0.45);
    }
    [data-bs-theme="dark"] .anl-insight-item,
    [data-bs-theme="dark"] .anl-quick-paste,
    [data-bs-theme="dark"] .anl-step-card,
    [data-bs-theme="dark"] .anl-hint-box,
    [data-bs-theme="dark"] .anl-code-preview {
        background-color: rgba(255, 255, 255, 0.03);
    }
    [data-bs-theme="dark"] .anl-dropzone {
        background-color: rgba(255, 255, 255, 0.02);
    }
    [data-bs-theme="dark"] .anl-badge-neutral {
        background-color: #1e293b !important;
        color: #e2e8f0 !important;
        border-color: #334155 !important;
    }
    [data-bs-theme="dark"] .anl-badge-up {
        background-color: rgba(16, 185, 129, 0.2) !important;
        color: #6ee7b7 !important;
        border-color: rgba(16, 185, 129, 0.35) !important;
    }
    [data-bs-theme="dark"] .anl-badge-down {
        background-color: rgba(239, 68, 68, 0.2) !important;
        color: #fca5a5 !important;
        border-color: rgba(239, 68, 68, 0.35) !important;
    }
    [data-bs-theme="dark"] .anl-badge-warn {
        background-color: rgba(245, 158, 11, 0.2) !important;
        color: #fcd34d !important;
        border-color: rgba(245, 158, 11, 0.35) !important;
    }
    [data-bs-theme="dark"] .anl-counter-item,
    [data-bs-theme="dark"] .anl-col-chip,
    [data-bs-theme="dark"] .anl-db-stat {
        background-color: rgba(255, 255, 255, 0.03);
        color: var(--text-color, #f1f5f9);
    }

    /* Responsive layout */
    @media (max-width: 767.98px) {
        .anl-card {
            margin-bottom: 1rem;
        }
        .anl-card > .card-header,
        .anl-card > .card-body,
        .anl-card > .card-footer,
        .anl-settings-card > .card-body,
        .anl-settings-card > .card-footer {
            padding: 1rem;
        }
        .anl-kpi-card > .card-body {
            padding: 0.95rem 1rem;
        }
        .anl-toolbar {
            padding: 0.8rem;
            margin-bottom: 1rem;
        }
        .anl-toolbar-row {
            flex-direction: column;
            align-items: stretch;
            gap: 0.7rem;
        }
        .anl-toolbar-group {
            width: 100%;
            flex-direction: column;
            align-items: stretch;
            gap: 0.55rem;
        }
        .anl-btn-group-full {
            display: flex;
            width: 100%;
        }
        .anl-btn-group-full > .btn {
            flex: 1 1 0;
            padding-left: 0.4rem;
            padding-right: 0.4rem;
            white-space: nowrap;
        }
        .anl-date-range {
            flex-wrap: wrap;
            width: 100%;
        }
        .anl-date-range input[type="date"] {
            flex: 1 1 130px;
            width: auto;
        }
        .anl-date-range .anl-date-sep {
            display: none;
        }
        .anl-toolbar-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            width: 100%;
        }
        .anl-toolbar-actions > .form-select {
            flex: 1 1 100%;
            width: 100% !important;
        }
        .anl-toolbar-actions > [data-anl-sync] {
            flex: 1 1 auto;
        }
        .anl-settings-tabs {
            padding: 0.75rem 1rem 0;
            flex-wrap: nowrap;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            white-space: nowrap;
            scrollbar-width: thin;
        }
        .anl-pills-scroll {
            flex-wrap: nowrap;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            width: 100%;
            padding-bottom: 0.25rem;
            scrollbar-width: thin;
        }
        .anl-provider-panel {
            padding: 1rem;
        }
        .anl-provider-status-card {
            flex-wrap: wrap;
            padding: 0.9rem 1rem;
        }
        .anl-content-filters {
            width: 100%;
        }
        .anl-content-filters > .form-select,
        .anl-content-filters > .form-control {
            flex: 1 1 160px;
            width: 100% !important;
        }
        .anl-table thead th,
        .anl-table tbody td {
            padding: 0.6rem 0.75rem;
        }
        .anl-table thead th:first-child,
        .anl-table tbody td:first-child {
            padding-left: 1rem;
        }
        .anl-table thead th:last-child,
        .anl-table tbody td:last-child {
            padding-right: 1rem;
        }
        .anl-card-footer-actions > .btn {
            flex: 1 1 100%;
            width: 100%;
        }
        .anl-chart-wrap {
            min-height: 185px;
        }
    }

    @media (max-width: 575.98px) {
        .anl-kpi-card .fs-3 {
            font-size: 1.35rem !important;
        }
        .anl-kpi-icon {
            width: 36px;
            height: 36px;
            font-size: 0.95rem;
        }
        .anl-date-range .btn {
            width: 100%;
            flex: 1 1 100%;
        }
        .anl-health-ring {
            width: 82px;
            height: 82px;
        }
        .anl-health-ring svg {
            width: 82px;
            height: 82px;
        }
    }
</style>
