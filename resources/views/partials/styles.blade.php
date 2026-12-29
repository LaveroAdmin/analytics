<style>
    .anl-card {
        margin-bottom: 0 !important;
        border-radius: 10px;
    }
    .anl-card > .card-header {
        padding: 0.9rem 1.25rem;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
    }
    .anl-card > .card-header .card-title {
        float: none !important;
        font-size: 1rem;
        font-weight: 600;
        line-height: 1.4;
        margin-bottom: 0;
    }
    .anl-card > .card-body {
        padding: 1.25rem;
    }
    .anl-card > .card-body.p-0 {
        padding: 0 !important;
    }
    .anl-kpi-card {
        margin-bottom: 0 !important;
        border-radius: 10px;
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .anl-kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.07);
    }
    .anl-kpi-card > .card-body {
        padding: 1.1rem 1.2rem;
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
    .anl-badge-ym {
        background-color: #FC3F1D !important;
        color: #fff !important;
    }
    .anl-badge-ga {
        background-color: #4285F4 !important;
        color: #fff !important;
    }
    .anl-badge-comb {
        background-color: #10B981 !important;
        color: #fff !important;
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
    }
    .anl-toolbar {
        background-color: var(--card-bg, #ffffff);
        border: 1px solid var(--border-color, #e2e8f0);
        border-radius: 10px;
        padding: 0.75rem 1rem;
    }
    .anl-chart-wrap {
        position: relative;
        width: 100%;
        min-height: 220px;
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
        padding: 0.5rem 0.75rem;
        font-size: 0.78rem;
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.14);
        min-width: 150px;
        display: none;
    }
    .anl-table thead th,
    .anl-table tbody td {
        padding: 0.7rem 0.85rem;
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
        padding: 0.7rem 0.85rem;
        border-radius: 8px;
        border: 1px solid var(--border-color, #e2e8f0);
        background-color: var(--code-bg, #f8fafc);
    }
    .anl-provider-bar {
        display: flex;
        height: 8px;
        border-radius: 4px;
        background-color: var(--border-color, #e2e8f0);
        overflow: hidden;
    }
    [data-bs-theme="dark"] .anl-chart-tooltip {
        box-shadow: 0 10px 24px rgba(0, 0, 0, 0.45);
    }
    [data-bs-theme="dark"] .anl-insight-item {
        background-color: rgba(255, 255, 255, 0.03);
    }
    @media (max-width: 767.98px) {
        .anl-card > .card-header,
        .anl-card > .card-body,
        .anl-kpi-card > .card-body {
            padding: 1rem;
        }
        .anl-table thead th:first-child,
        .anl-table tbody td:first-child {
            padding-left: 1rem;
        }
        .anl-table thead th:last-child,
        .anl-table tbody td:last-child {
            padding-right: 1rem;
        }
        .anl-toolbar-controls {
            flex-direction: column;
            align-items: stretch !important;
        }
    }
</style>
