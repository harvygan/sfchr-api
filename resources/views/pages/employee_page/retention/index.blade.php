@extends('layouts.app')

@section('title', 'Retention / Savings')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
    #employeeRetentionPage .retention-summary-grid { margin-top: 14px; }
    #employeeRetentionPage .retention-summary-grid .retention-summary-card { height: 100%; }
    #employeeRetentionPage .retention-summary-card {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        border: 0;
        border-radius: 18px;
        color: #fff;
        background: linear-gradient(135deg, #3730a3 0%, #9333ea 100%);
        box-shadow: 0 12px 24px rgba(55, 48, 163, .2);
        transition: transform .2s ease, box-shadow .2s ease;
    }
    #employeeRetentionPage .retention-summary-card::before,
    #employeeRetentionPage .retention-summary-card::after {
        position: absolute;
        z-index: 0;
        content: '';
        pointer-events: none;
    }
    #employeeRetentionPage .retention-summary-card::before {
        right: -32px;
        bottom: -66px;
        width: 190px;
        height: 190px;
        border: 28px solid rgba(255, 255, 255, .1);
        border-radius: 50%;
    }
    #employeeRetentionPage .retention-summary-card::after {
        top: -62px;
        right: 24px;
        width: 112px;
        height: 112px;
        border-radius: 34px;
        background: rgba(255, 255, 255, .08);
        transform: rotate(30deg);
    }
    #employeeRetentionPage .retention-summary-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 16px 30px rgba(15, 23, 42, .2);
    }
    #employeeRetentionPage .retention-summary-card .card-body {
        position: relative;
        z-index: 1;
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 10px;
        min-height: 122px;
        padding: 18px;
    }
    #employeeRetentionPage .retention-summary-card .card-body > div:first-child {
        position: relative;
        z-index: 1;
    }
    #employeeRetentionPage .retention-summary-label {
        display: block;
        max-width: 78%;
        margin-bottom: 8px;
        color: rgba(255, 255, 255, .78);
        font-size: .72rem;
        font-weight: 700;
        letter-spacing: .06em;
        text-transform: uppercase;
    }
    #employeeRetentionPage .retention-summary-value {
        margin: 0;
        color: #fff;
        font-size: 1.45rem;
        font-weight: 800;
        line-height: 1.1;
    }
    #employeeRetentionPage .retention-summary-icon {
        display: grid;
        position: absolute;
        right: 16px;
        bottom: 14px;
        z-index: 0;
        place-items: center;
        width: 66px;
        height: 66px;
        color: rgba(255, 255, 255, .45);
        background: rgba(255, 255, 255, .14);
        border: 1px solid rgba(255, 255, 255, .16);
        border-radius: 22px;
        font-size: 2rem;
        transform: rotate(-10deg);
    }
    #employeeRetentionPage .retention-summary-card.is-schedule {
        background: linear-gradient(135deg, #047857 0%, #14b8a6 100%);
        box-shadow: 0 12px 24px rgba(4, 120, 87, .2);
    }
    #employeeRetentionPage .retention-summary-card.is-month-end {
        background: linear-gradient(135deg, #0f766e 0%, #0ea5e9 100%);
        box-shadow: 0 12px 24px rgba(14, 116, 144, .2);
    }
    #employeeRetentionPage .retention-summary-card.is-active {
        background: linear-gradient(135deg, #047857 0%, #22c55e 100%);
        box-shadow: 0 12px 24px rgba(21, 128, 61, .2);
    }
    #employeeRetentionPage .retention-summary-card.is-pending {
        background: linear-gradient(135deg, #d97706 0%, #fbbf24 100%);
        box-shadow: 0 12px 24px rgba(217, 119, 6, .2);
    }
    #employeeRetentionPage .retention-summary-card.is-withdrawn {
        background: linear-gradient(135deg, #db2777 0%, #fb7185 100%);
        box-shadow: 0 12px 24px rgba(190, 24, 93, .2);
    }
    #employeeRetentionPage {
        display: flex;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
    }

    #employeeRetentionPage > .card {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
    }

    #employeeRetentionPage > .card > .card-body {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
    }

    #employeeRetentionPage #retentionSummary,
    #employeeRetentionPage #retentionTabs {
        flex: 0 0 auto;
    }

    #employeeRetentionPage #retentionTransactionsTable { min-width: 980px; }
    #employeeRetentionPage #retentionWithdrawalsTable { min-width: 980px; }
    #employeeRetentionPage #retentionProjectedTable { min-width: 1200px; }
    #employeeRetentionPage #retentionAuthorizationsTable { min-width: 1450px !important; }
    #employeeRetentionPage .retention-table-scroll table.dataTable th,
    #employeeRetentionPage .retention-table-scroll table.dataTable td {
        white-space: nowrap;
        vertical-align: middle;
    }
    #employeeRetentionPage .retention-table-scroll table.dataTable thead th {
        padding: 12px 14px;
        color: #172033;
        background: #f7f9fb;
        border-bottom: 1px solid #dfe5ec;
        font-size: .76rem;
        font-weight: 700;
        line-height: 1.25;
    }
    #employeeRetentionPage .retention-table-scroll table.dataTable tbody td {
        padding: 12px 14px;
        border-color: #edf1f5;
    }
    #employeeRetentionPage .retention-table-scroll table.dataTable tbody tr:nth-child(even) td {
        background: #fcfcfd;
    }
    #employeeRetentionPage .retention-table-scroll table.dataTable tbody tr:hover td {
        background: #f5f9ff;
    }
    #employeeRetentionPage #retentionTransactionsTable tbody td:nth-child(4),
    #employeeRetentionPage #retentionTransactionsTable tbody td:nth-child(5),
    #employeeRetentionPage #retentionWithdrawalsTable tbody td:nth-child(2),
    #employeeRetentionPage #retentionWithdrawalsTable tbody td:nth-child(3),
    #employeeRetentionPage #retentionProjectedTable tbody td:nth-child(4),
    #employeeRetentionPage #retentionProjectedTable tbody td:nth-child(5),
    #employeeRetentionPage #retentionProjectedTable tbody td:nth-child(6),
    #employeeRetentionPage #retentionAuthorizationsTable tbody td:nth-child(3),
    #employeeRetentionPage #retentionAuthorizationsTable tbody td:nth-child(7),
    #employeeRetentionPage #retentionAuthorizationsTable tbody td:nth-child(8) {
        text-align: right;
        font-variant-numeric: tabular-nums;
    }
    #employeeRetentionPage #retentionTransactionsTable thead th:last-child,
    #employeeRetentionPage #retentionTransactionsTable tbody td:last-child {
        min-width: 300px;
        max-width: 520px;
        white-space: normal;
        line-height: 1.45;
    }
    #employeeRetentionPage .retention-table-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        background: #f8f9fa;
    }
    #employeeRetentionPage .retention-table-card {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
        border: 1px solid #e9ecef;
        border-radius: .75rem;
        background: #fff;
    }
    #employeeRetentionPage .retention-table-responsive {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
    }
    #employeeRetentionPage .retention-table-scroll {
        position: relative;
        display: block;
        flex: 1 1 0;
        width: 100%;
        height: 0;
        min-width: 0;
        min-height: 0;
        overflow-x: auto;
        overflow-y: auto;
        scrollbar-gutter: stable;
        -webkit-overflow-scrolling: touch;
    }
    #employeeRetentionPage .retention-table-card .dataTables_wrapper,
    #employeeRetentionPage .retention-table-card .dt-container,
    #employeeRetentionPage .retention-table-card .dt-scroll {
        display: block;
        width: max-content;
        min-width: 100%;
        overflow: visible;
    }
    #employeeRetentionPage .retention-table-card .dataTables_wrapper,
    #employeeRetentionPage .retention-table-card .dt-container {
        display: flex;
        flex-direction: column;
    }
    #employeeRetentionPage .retention-table-card table {
        table-layout: auto;
        border-collapse: separate;
        border-spacing: 0;
        width: 100% !important;
        margin: 0 !important;
    }
    #employeeRetentionPage .retention-table-footer {
        display: grid;
        flex: 0 0 auto;
        grid-template-columns: max-content minmax(0, 1fr) max-content;
        align-items: center;
        column-gap: 16px;
        row-gap: 8px;
        width: 100%;
        box-sizing: border-box;
    }
    #employeeRetentionPage .retention-page-search { width: 225px; }
    #employeeRetentionPage .retention-table-actions {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        gap: .35rem;
        white-space: nowrap;
    }
    #employeeRetentionPage .retention-table-action-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        padding: 0;
        border-radius: .4rem;
    }
    #employeeRetentionPage #retentionAuthorizationsTable th:last-child,
    #employeeRetentionPage #retentionAuthorizationsTable td:last-child {
        text-align: right;
    }
    #employeeRetentionPage .retention-table-footer-length { min-width: 210px; }
    #employeeRetentionPage .retention-table-footer-length label,
    #employeeRetentionPage .retention-table-footer-length span { white-space: nowrap; }
    #employeeRetentionPage .retention-table-footer-length select {
        width: 70px;
        min-width: 70px;
        height: 38px;
        padding: .375rem 1.75rem .375rem .75rem;
        font-size: .95rem;
    }
    #employeeRetentionPage .retention-table-footer {
        min-height: 60px;
        padding: 9px 12px;
        border-top: 1px solid #e5ebf2;
        background: #fff;
    }
    #employeeRetentionPage .retention-table-footer-info {
        min-width: 0;
        text-align: center;
        color: #374151;
        font-size: 14px;
        font-weight: 500;
        white-space: nowrap;
    }
    #employeeRetentionPage .retention-table-footer-pagination {
        display: flex;
        align-items: center;
        justify-self: end;
        gap: .25rem;
        white-space: nowrap;
    }
    #employeeRetentionPage .retention-table-footer-pagination button {
        display: inline-flex;
        min-width: 36px;
        height: 38px;
        align-items: center;
        justify-content: center;
        padding: 0 10px;
        border: 1px solid transparent;
        border-radius: 8px;
        background: #fff;
        color: #475569;
        font-size: 14px;
        font-weight: 500;
        line-height: 1;
        cursor: pointer;
    }
    #employeeRetentionPage .retention-table-footer-pagination button:hover:not(:disabled),
    #employeeRetentionPage .retention-table-footer-pagination button.active {
        border-color: #1769ff;
        background: #1769ff;
        color: #fff;
    }
    #employeeRetentionPage .retention-table-footer-pagination button:disabled {
        cursor: not-allowed;
        opacity: .45;
    }
    #employeeRetentionPage .dataTables_wrapper .dataTables_empty {
        padding: 22px 16px !important;
        color: #64748b;
        text-align: center;
        white-space: normal !important;
    }
    @media (max-width: 768px) {
        #employeeRetentionPage .retention-table-footer {
            grid-template-columns: 1fr;
            justify-items: center;
        }
        #employeeRetentionPage .retention-table-footer-info { text-align: center; }
        #employeeRetentionPage .retention-table-footer-pagination { justify-self: center; }
        #employeeRetentionPage .retention-page-search { width: min(225px, 100%); }
    }

    #employeeRetentionPage #retentionTabs {
        display: flex;
        position: relative;
        z-index: 3;
        align-items: stretch;
        width: 100%;
        min-height: 48px;
        height: auto;
        margin-bottom: 14px;
        border-bottom: 0 !important;
        overflow-x: auto;
        overflow-y: hidden;
        flex-wrap: nowrap;
        white-space: nowrap;
        scrollbar-width: none;
        -ms-overflow-style: none;
    }

    #employeeRetentionPage #retentionTabs .nav-item {
        position: relative;
        z-index: 1;
        display: flex;
        flex: 0 0 auto;
    }

    #employeeRetentionPage #retentionTabs .nav-link {
        border: 1px solid transparent;
        border-radius: .375rem .375rem 0 0;
        display: block;
        color: #0d6efd;
        background: transparent;
    }

    #employeeRetentionPage #retentionTabs::-webkit-scrollbar {
        display: none;
    }

    /* Keep the tab baseline and selected tab edge matched to the current theme. */
    #employeeRetentionPage #retentionTabs {
        border-bottom-color: var(--theme-border);
    }
    #employeeRetentionPage #retentionTabs .nav-link.active {
        position: relative;
        z-index: 2;
        border-color: var(--theme-border) var(--theme-border) var(--theme-surface) !important;
        color: var(--theme-primary);
        background: var(--theme-surface);
        margin-bottom: -1px;
    }

    /* Draw one controlled baseline behind the tabs. */
    #employeeRetentionPage #retentionTabs::after {
        position: absolute;
        right: 0;
        bottom: 0;
        left: 0;
        z-index: 0;
        height: 1px;
        content: '';
        pointer-events: none;
        background: var(--theme-border);
    }

    /* Hide that baseline underneath the selected tab. */
    #employeeRetentionPage #retentionTabs .nav-link.active::after {
        position: absolute;
        right: -1px;
        bottom: -2px;
        left: -1px;
        height: 2px;
        content: '';
        pointer-events: none;
        background: var(--theme-surface);
    }

    #employeeRetentionPage .tab-content {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
        position: relative;
        z-index: 1;
        overflow: hidden;
    }

    #employeeRetentionPage .tab-content > .tab-pane.show.active {
        display: flex !important;
        flex: 1 1 auto;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
    }

    #retentionAuthorizationDetailsModal .modal-dialog { max-width: 1320px; }
    #retentionAuthorizationDetailsModal .modal-content {
        overflow: hidden;
        border: 0;
        border-radius: 18px;
    }
    #retentionAuthorizationDetailsModal .modal-header {
        padding: 22px 26px;
        background: #fff;
    }
    #retentionAuthorizationDetailsModal .modal-body {
        padding: 18px 22px 24px;
        background: #f3f6fa;
    }
    #retentionAuthorizationDetailsModal .modal-footer {
        padding: 14px 26px;
        background: #fff;
    }
    #retentionAuthorizationDetailsModal .retention-details-modal-title,
    #retentionAuthorizationDetailsModal .retention-details-card-heading {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    #retentionAuthorizationDetailsModal .retention-details-modal-icon,
    #retentionAuthorizationDetailsModal .retention-details-card-icon {
        display: inline-flex;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 44px;
        color: #1769ff;
        background: #eaf2ff;
        border-radius: 12px;
    }
    #retentionAuthorizationDetailsModal .retention-details-card-icon {
        width: 34px;
        height: 34px;
        border-radius: 9px;
    }
    #retentionAuthorizationDetailsModal .retention-details-modal-title h4 {
        margin: 0;
        color: #172033;
        font-size: 1.35rem;
        font-weight: 700;
    }
    #retentionAuthorizationDetailsModal .retention-details-modal-title small,
    #retentionAuthorizationDetailsModal .retention-details-card-subtitle {
        display: block;
        margin-top: 2px;
        color: #64748b;
        font-size: .82rem;
    }
    #retentionAuthorizationDetailsModal .retention-details-hero {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 14px;
        padding: 18px 20px;
        background: linear-gradient(135deg, #edf5ff 0%, #fff 72%);
        border: 1px solid #dbe8f8;
        border-radius: 16px;
    }
    #retentionAuthorizationDetailsModal .retention-details-hero-main {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
    }
    #retentionAuthorizationDetailsModal .retention-details-avatar {
        display: inline-flex;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        width: 52px;
        height: 52px;
        color: #fff;
        background: #1769ff;
        border-radius: 14px;
        font-size: 1.15rem;
    }
    #retentionAuthorizationDetailsModal .retention-details-eyebrow {
        margin-bottom: 3px;
        color: #55708f;
        font-size: .74rem;
        font-weight: 700;
        letter-spacing: .08em;
        text-transform: uppercase;
    }
    #retentionAuthorizationDetailsModal .retention-details-person-name {
        margin: 0 0 1px;
        color: #172033;
        font-size: 1.08rem;
        font-weight: 750;
        line-height: 1.25;
    }
    #retentionAuthorizationDetailsModal .retention-details-reference {
        margin: 0;
        color: #172033;
        font-size: 1.25rem;
        font-weight: 700;
    }
    #retentionAuthorizationDetailsModal .retention-details-meta,
    #retentionAuthorizationDetailsModal .retention-details-hero-status small {
        color: #64748b;
        font-size: .86rem;
    }
    #retentionAuthorizationDetailsModal .retention-details-hero-status {
        display: flex;
        flex: 0 0 auto;
        flex-direction: column;
        align-items: flex-end;
        gap: 5px;
        text-align: right;
    }
    #retentionAuthorizationDetailsModal .retention-details-info-label {
        margin-bottom: 5px;
        color: #64748b;
        font-size: .78rem;
        font-weight: 600;
    }
    #retentionAuthorizationDetailsModal .retention-details-content-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.2fr) minmax(300px, .8fr);
        gap: 18px;
        align-items: start;
        margin-bottom: 18px;
    }
    #retentionAuthorizationDetailsModal .retention-details-content-grid .retention-details-card {
        height: 100%;
        margin-bottom: 0;
    }
    #retentionAuthorizationDetailsModal .retention-details-card {
        overflow: hidden;
        margin-bottom: 18px;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
    }
    #retentionAuthorizationDetailsModal .retention-details-card-header {
        display: flex;
        align-items: center;
        gap: 11px;
        padding: 16px 20px;
        background: #fbfdff;
        border-bottom: 1px solid #e2e8f0;
    }
    #retentionAuthorizationDetailsModal .retention-details-card-title {
        margin: 0;
        color: #172033;
        font-size: 1rem;
        font-weight: 700;
    }
    #retentionAuthorizationDetailsModal .retention-details-card-body { padding: 20px; }
    #retentionAuthorizationDetailsModal .retention-details-info-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px 24px;
    }
    #retentionAuthorizationDetailsModal .retention-details-info-item--wide { grid-column: 1 / -1; }
    #retentionAuthorizationDetailsModal .retention-details-info-value {
        min-height: 22px;
        color: #172033;
        font-size: .94rem;
        font-weight: 600;
    }
#retentionAuthorizationDetailsModal .retention-details-table-wrap {
    max-height: 280px;
    overflow-x: auto;
    overflow-y: auto;
    padding: 0;
}
#retentionAuthorizationDetailsModal .retention-details-table-wrap--actual {
    max-height: 220px;
}
    #retentionAuthorizationDetailsModal .retention-details-table {
        min-width: 900px;
        margin: 0;
        border-collapse: separate;
        border-spacing: 0;
    }
#retentionAuthorizationDetailsModal .retention-details-table thead {
    position: sticky;
    top: 0;
    z-index: 2;
}
#retentionAuthorizationDetailsModal .retention-details-table th {
    position: sticky !important;
    top: 0 !important;
    z-index: 3;
    color: #475569;
    background: #f8fafc;
    background-clip: padding-box;
        font-size: .72rem;
        letter-spacing: .04em;
        text-transform: uppercase;
        white-space: nowrap;
    }
    #retentionAuthorizationDetailsModal .retention-details-table td,
    #retentionAuthorizationDetailsModal .retention-details-table th {
        padding: 10px 11px;
        vertical-align: middle;
        border-color: #e2e8f0;
    }
    #retentionAuthorizationDetailsModal .retention-details-empty {
        padding: 24px 12px;
        color: #94a3b8;
        text-align: center;
    }
    @media (max-width: 900px) {
        #retentionAuthorizationDetailsModal .retention-details-content-grid { grid-template-columns: 1fr; }
    }
    @media (max-width: 575.98px) {
        #retentionAuthorizationDetailsModal .retention-details-hero {
            align-items: flex-start;
            flex-direction: column;
        }
        #retentionAuthorizationDetailsModal .retention-details-hero-status {
            align-items: flex-start;
            text-align: left;
        }
        #retentionAuthorizationDetailsModal .retention-details-info-grid { grid-template-columns: 1fr; }
        #retentionAuthorizationDetailsModal .retention-details-info-item--wide { grid-column: auto; }
    }

    #retentionStopRequestModal .modal-dialog { max-width: 1120px; }
    #retentionStopRequestModal .modal-content {
        overflow: hidden;
        border: 0;
        border-radius: 20px;
        box-shadow: 0 24px 70px rgba(15, 23, 42, .22);
    }
    #retentionStopRequestModal .modal-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 22px 26px;
        background: #fff;
        border-bottom: 1px solid #e7edf4;
    }
    #retentionStopRequestModal .retention-stop-modal-title {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }
    #retentionStopRequestModal .retention-stop-modal-icon,
    #retentionStopRequestModal .retention-stop-card-icon {
        display: inline-flex;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 44px;
        color: #1769ff;
        background: #eaf2ff;
        border-radius: 12px;
    }
    #retentionStopRequestModal .retention-stop-card-icon {
        width: 34px;
        height: 34px;
        border-radius: 9px;
    }
    #retentionStopRequestModal .retention-stop-eyebrow {
        display: block;
        margin-bottom: 2px;
        color: #55708f;
        font-size: .74rem;
        font-weight: 700;
        letter-spacing: .08em;
        text-transform: uppercase;
    }
    #retentionStopRequestModal .modal-title {
        margin: 0;
        color: #172033;
        font-size: 1.3rem;
        font-weight: 700;
    }
    #retentionStopRequestModal .retention-stop-modal-title small {
        display: block;
        margin-top: 2px;
        color: #64748b;
        font-size: .82rem;
    }
    #retentionStopRequestModal .modal-body {
        padding: 18px 22px 24px;
        background: #f3f6fa;
    }
    #retentionStopRequestModal .retention-stop-card {
        overflow: hidden;
        margin-bottom: 16px;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
    }
    #retentionStopRequestModal .retention-stop-card-header {
        display: flex;
        align-items: center;
        gap: 11px;
        padding: 14px 18px;
        background: #fbfdff;
        border-bottom: 1px solid #e2e8f0;
    }
    #retentionStopRequestModal .retention-stop-card-header h6 {
        margin: 0;
        color: #172033;
        font-size: 1rem;
        font-weight: 700;
    }
    #retentionStopRequestModal .retention-stop-card-header small {
        display: block;
        margin-top: 2px;
        color: #64748b;
        font-size: .82rem;
    }
    #retentionStopRequestModal .retention-stop-summary-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0 22px;
        padding: 4px 18px 10px;
    }
    #retentionStopRequestModal .retention-stop-summary-grid .retention-stop-summary-item {
        padding: 13px 0;
        border-bottom: 1px solid #edf1f5;
    }
    #retentionStopRequestModal .retention-stop-summary-grid .retention-stop-summary-item:nth-last-child(-n + 2) {
        border-bottom: 0;
    }
    #retentionStopRequestModal .retention-stop-hero {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 14px;
        padding: 18px 20px;
        background: linear-gradient(135deg, #edf5ff 0%, #fff 72%);
        border: 1px solid #dbe8f8;
        border-radius: 16px;
    }
    #retentionStopRequestModal .retention-stop-hero-main {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
    }
    #retentionStopRequestModal .retention-stop-avatar {
        display: inline-flex;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        width: 52px;
        height: 52px;
        color: #fff;
        background: #1769ff;
        border-radius: 14px;
        font-size: 1.15rem;
    }
    #retentionStopRequestModal .retention-stop-person-name,
    #retentionStopRequestModal .retention-stop-reference {
        color: #172033;
        font-weight: 700;
    }
    #retentionStopRequestModal .retention-stop-person-name {
        font-size: 1.08rem;
        line-height: 1.25;
    }
    #retentionStopRequestModal .retention-stop-reference {
        font-size: 1.25rem;
    }
    #retentionStopRequestModal .retention-stop-meta,
    #retentionStopRequestModal .retention-stop-hero-status small {
        color: #64748b;
        font-size: .86rem;
    }
    #retentionStopRequestModal .retention-stop-hero-status {
        display: flex;
        flex: 0 0 auto;
        flex-direction: column;
        align-items: flex-end;
        gap: 5px;
        text-align: right;
    }
    #retentionStopRequestModal .retention-stop-status-pill {
        display: inline-flex;
        align-items: center;
        min-height: 28px;
        padding: 4px 11px;
        color: #fff;
        background: #20a36a;
        border-radius: 999px;
        font-size: .78rem;
        font-weight: 700;
        text-transform: capitalize;
    }
    #retentionStopRequestModal .retention-stop-summary-label {
        margin-bottom: 4px;
        color: #64748b;
        font-size: .78rem;
        font-weight: 600;
    }
    #retentionStopRequestModal .retention-stop-summary-value {
        min-height: 22px;
        color: #172033;
        font-size: .94rem;
        font-weight: 600;
    }
    #retentionStopRequestModal .retention-stop-form-body { padding: 18px; }
    #retentionStopRequestModal .form-label {
        margin-bottom: .45rem;
        color: #334155;
        font-size: .88rem;
        font-weight: 600;
    }
    #retentionStopRequestModal textarea {
        min-height: 120px;
        resize: vertical;
    }
    #retentionStopRequestModal .retention-stop-confirmation {
        display: flex;
        gap: .7rem;
        align-items: flex-start;
        margin-top: 16px;
        padding: 13px 14px;
        color: #475569;
        background: #fffaf0;
        border: 1px solid #fde68a;
        border-radius: 10px;
    }
    #retentionStopRequestModal .retention-stop-confirmation .form-check-input {
        flex: 0 0 auto;
        margin-top: .2rem;
    }
    #retentionStopRequestModal .retention-stop-confirmation .form-check-label {
        font-size: .88rem;
        line-height: 1.5;
    }
    #retentionStopRequestModal .modal-footer {
        display: flex;
        justify-content: flex-end;
        gap: .5rem;
        padding: 14px 26px;
        background: #fff;
        border-top: 1px solid #e2e8f0;
    }
    #retentionStopRequestModal #retentionStopSubmitButton {
        color: #fff;
        background: #f59e0b;
        border-color: #f59e0b;
    }
    #retentionStopRequestModal #retentionStopSubmitButton:hover,
    #retentionStopRequestModal #retentionStopSubmitButton:focus {
        color: #fff;
        background: #d97706;
        border-color: #d97706;
    }
    @media (max-width: 700px) {
        #retentionStopRequestModal .retention-stop-summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        #retentionStopRequestModal .retention-stop-summary-grid .retention-stop-summary-item:nth-last-child(-n + 2) { border-bottom: 1px solid #edf1f5; }
        #retentionStopRequestModal .retention-stop-summary-grid .retention-stop-summary-item:last-child { border-bottom: 0; }
    }
    @media (max-width: 575.98px) {
        #retentionStopRequestModal .modal-header,
        #retentionStopRequestModal .modal-footer { padding-left: 18px; padding-right: 18px; }
        #retentionStopRequestModal .modal-body { padding: 14px; }
        #retentionStopRequestModal .retention-stop-summary-grid { grid-template-columns: 1fr; gap: 14px; padding: 16px; }
        #retentionStopRequestModal .retention-stop-summary-grid .retention-stop-summary-item { border-bottom: 1px solid #edf1f5; }
        #retentionStopRequestModal .retention-stop-summary-grid .retention-stop-summary-item:last-child { border-bottom: 0; }
        #retentionStopRequestModal .retention-stop-hero { align-items: flex-start; flex-direction: column; }
        #retentionStopRequestModal .retention-stop-hero-status { align-items: flex-start; text-align: left; }
        #retentionStopRequestModal .modal-footer { flex-wrap: wrap; }
        #retentionStopRequestModal .modal-footer .btn { flex: 1 1 auto; }
    }
</style>
@endpush

@section('content')
<div class="page-section" id="employeeRetentionPage">
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Retention / Employee Savings</h5>
                <small class="text-muted">View your savings balance, payroll deductions, and withdrawal requests.</small>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input type="search" class="form-control form-control-sm retention-page-search" id="retentionGlobalSearch" placeholder="Search retention..." aria-label="Search retention">
                <a href="{{ route('employee_page.retention_approvals.index') }}" class="btn btn-outline-primary btn-sm">
                    Review Authorizations
                </a>
                <a href="{{ route('employee_page.filling.retention_withdrawal.index') }}" class="btn btn-primary btn-sm">
                    <i class="bi bi-cash-coin"></i> Request Withdrawal
                </a>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-3 retention-summary-grid" id="retentionSummary">
                <div class="col-12 col-sm-6 col-xl">
                    <div class="card retention-summary-card is-balance">
                        <div class="card-body">
                            <div>
                                <small class="retention-summary-label">Total Retention Balance</small>
                                <h5 class="retention-summary-value" id="retentionBalance">0.00</h5>
                            </div>
                            <div class="retention-summary-icon"><i class="bi bi-wallet2"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-xl">
                    <div class="card retention-summary-card is-schedule">
                        <div class="card-body">
                            <div>
                                <small class="retention-summary-label">Configured 15th Deduction</small>
                                <h5 class="retention-summary-value" id="retentionExpected15th">0.00</h5>
                            </div>
                            <div class="retention-summary-icon"><i class="bi bi-calendar2-week"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-xl">
                    <div class="card retention-summary-card is-schedule is-month-end">
                        <div class="card-body">
                            <div>
                                <small class="retention-summary-label">Configured Month-End Deduction</small>
                                <h5 class="retention-summary-value" id="retentionExpectedMonthEnd">0.00</h5>
                            </div>
                            <div class="retention-summary-icon"><i class="bi bi-calendar2-month"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-xl">
                    <div class="card retention-summary-card is-active">
                        <div class="card-body">
                            <div>
                                <small class="retention-summary-label">Active Authorizations</small>
                                <h5 class="retention-summary-value" id="retentionActiveAuthorizations">0</h5>
                            </div>
                            <div class="retention-summary-icon"><i class="bi bi-check2-circle"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-xl">
                    <div class="card retention-summary-card is-pending">
                        <div class="card-body">
                            <div>
                                <small class="retention-summary-label">Pending Requests</small>
                                <h5 class="retention-summary-value" id="retentionPending">0</h5>
                            </div>
                            <div class="retention-summary-icon"><i class="bi bi-hourglass-split"></i></div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-xl">
                    <div class="card retention-summary-card is-withdrawn">
                        <div class="card-body">
                            <div>
                                <small class="retention-summary-label">Total Withdrawn</small>
                                <h5 class="retention-summary-value" id="retentionWithdrawn">0.00</h5>
                            </div>
                            <div class="retention-summary-icon"><i class="bi bi-arrow-down-circle"></i></div>
                        </div>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs" id="retentionTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#retentionTransactionsPane" type="button">Transactions</button>
                </li>
                <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#retentionAuthorizationsPane" type="button">Retention Authorizations</button></li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#retentionWithdrawalsPane" type="button">Withdrawal Requests</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#retentionProjectedPane" type="button">Deduction Schedule</button>
                </li>
            </ul>

            <div class="tab-content pt-3">
                <div class="tab-pane fade show active" id="retentionTransactionsPane">
                    <div class="retention-table-card">
                        <div class="retention-table-responsive">
                            <div class="retention-table-scroll">
                                <table class="table table-hover align-middle mb-0 w-100" id="retentionTransactionsTable">
                                    <thead class="table-light text-uppercase small">
                                        <tr>
                                            <th style="width: 180px;">Date</th>
                                            <th style="width: 170px;">Type</th>
                                            <th style="width: 260px;">Payroll Month / Cut-off</th>
                                            <th style="width: 150px;">Amount</th>
                                            <th style="width: 170px;">Running Balance</th>
                                            <th style="min-width: 420px;">Remarks</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="retention-table-footer">
                            <div class="retention-table-footer-length" data-retention-table-length="retentionTransactionsTable"></div>
                            <div class="retention-table-footer-info" data-retention-table-info="retentionTransactionsTable"></div>
                            <div class="retention-table-footer-pagination" data-retention-table-pagination="retentionTransactionsTable"></div>
                        </div>
                    </div>
                </div>
                <div class="tab-pane fade" id="retentionWithdrawalsPane">
                    <div class="retention-table-card">
                        <div class="retention-table-responsive">
                            <div class="retention-table-scroll">
                                <table class="table table-hover align-middle mb-0 w-100" id="retentionWithdrawalsTable">
                                    <thead class="table-light text-uppercase small">
                                        <tr>
                                            <th style="width: 180px;">Request Date</th>
                                            <th style="width: 180px;">Requested Amount</th>
                                            <th style="width: 180px;">Balance At Request</th>
                                            <th style="width: 140px;">Status</th>
                                            <th style="min-width: 320px;">Reason</th>
                                            <th style="min-width: 320px;">Disapproval Reason</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="retention-table-footer">
                            <div class="retention-table-footer-length" data-retention-table-length="retentionWithdrawalsTable"></div>
                            <div class="retention-table-footer-info" data-retention-table-info="retentionWithdrawalsTable"></div>
                            <div class="retention-table-footer-pagination" data-retention-table-pagination="retentionWithdrawalsTable"></div>
                        </div>
                    </div>
                </div>
                <div class="tab-pane fade" id="retentionProjectedPane">
                    <div class="retention-table-card">
                        <div class="retention-table-responsive">
                            <div class="retention-table-scroll">
                                <table class="table table-hover align-middle mb-0 w-100" id="retentionProjectedTable">
                                    <thead class="table-light text-uppercase small"><tr><th style="width: 80px;">No.</th><th style="width: 180px;">Payroll Date</th><th style="width: 220px;">Cut-off</th><th style="width: 180px;">Semi-Monthly</th><th style="width: 180px;">Monthly</th><th style="width: 250px;">Total Projected Deduction</th><th style="width: 200px;">Active Authorizations</th><th style="width: 140px;">Status</th></tr></thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="retention-table-footer">
                            <div class="retention-table-footer-length" data-retention-table-length="retentionProjectedTable"></div>
                            <div class="retention-table-footer-info" data-retention-table-info="retentionProjectedTable"></div>
                            <div class="retention-table-footer-pagination" data-retention-table-pagination="retentionProjectedTable"></div>
                        </div>
                    </div>
                </div>
                <div class="tab-pane fade" id="retentionAuthorizationsPane">
                    <div class="retention-table-card">
                        <div class="retention-table-responsive">
                            <div class="retention-table-scroll">
                                <table class="table table-hover align-middle mb-0 w-100" id="retentionAuthorizationsTable">
                                    <thead class="table-light text-uppercase small"><tr><th style="width: 190px;">Reference</th><th style="width: 170px;">Source</th><th style="width: 180px;">Authorized</th><th style="width: 220px;">Deduction</th><th style="width: 180px;">Coverage</th><th style="min-width: 320px;">Deduction Weeks</th><th style="width: 150px;">Contributed</th><th style="width: 150px;">Remaining</th><th style="width: 130px;">Status</th><th style="width: 120px;">Action</th></tr></thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="retention-table-footer">
                            <div class="retention-table-footer-length" data-retention-table-length="retentionAuthorizationsTable"></div>
                            <div class="retention-table-footer-info" data-retention-table-info="retentionAuthorizationsTable"></div>
                            <div class="retention-table-footer-pagination" data-retention-table-pagination="retentionAuthorizationsTable"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="retentionAuthorizationDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div class="retention-details-modal-title">
                    <div class="retention-details-modal-icon"><i class="fas fa-piggy-bank" aria-hidden="true"></i></div>
                    <div>
                        <h4 class="modal-title">Retention Authorization Details</h4>
                        <small>Review the authorization, deduction schedule, and payroll activity.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="retentionAuthorizationDetailsBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1" aria-hidden="true"></i>Close
                </button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="retentionStopRequestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="retentionStopRequestForm">
            <div class="modal-header">
                <div class="retention-stop-modal-title">
                    <div class="retention-stop-modal-icon"><i class="fas fa-pause-circle" aria-hidden="true"></i></div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Request to Stop Retention</h4>
                        <small>Submit a request to stop future payroll deductions.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="retentionStopRequestError" class="alert alert-danger d-none"></div>
                <input type="hidden" id="retentionStopSettingId" name="retention_setting_id">
                <div id="retentionStopAuthorizationSummary"></div>
                <section class="retention-stop-card">
                    <div class="retention-stop-card-header">
                        <div class="retention-stop-card-icon"><i class="fas fa-comment-alt" aria-hidden="true"></i></div>
                        <div>
                            <h6>Stop request details</h6>
                            <small>Provide the reason and confirm that you understand the approval process.</small>
                        </div>
                    </div>
                    <div class="retention-stop-form-body">
                        <label for="retentionStopReason" class="form-label">Reason for stopping <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="retentionStopReason" name="stop_reason" rows="4" maxlength="2000" required></textarea>
                        <div class="invalid-feedback" id="retentionStopReasonError"></div>
                        <div class="retention-stop-confirmation">
                            <input class="form-check-input" type="checkbox" value="1" id="retentionStopConfirmed" name="confirmed" required>
                            <div>
                                <label class="form-check-label" for="retentionStopConfirmed">
                                    I understand that Retention deductions will continue until this Stop Retention Request is approved by the selected Operations Manager and HR.
                                </label>
                                <div class="invalid-feedback" id="retentionStopConfirmedError"></div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Cancel</button>
                <button type="submit" class="btn btn-warning" id="retentionStopSubmitButton"><i class="fas fa-pause-circle me-1" aria-hidden="true"></i>Submit Stop Request</button>
            </div>
        </form>
    </div>
</div>

@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        summary: @json(route('employee_page.retention.summary')),
        transactions: @json(route('employee_page.retention.transactions')),
        withdrawals: @json(route('employee_page.retention.withdrawals'))
        ,breakdown: @json(route('employee_page.retention.breakdown'))
        ,authorizations: @json(route('employee_page.retention.authorizations'))
        ,authorizationDetails: @json(route('employee_page.retention.authorization_details',['id'=>'__ID__']))
        ,requestAuthorizationDetails: @json(route('employee_page.retention.request_authorization_details',['id'=>'__ID__']))
        ,requestStop: @json(route('employee_page.retention.request_stop',['id'=>'__ID__']))
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/employee_page/retention/retention.js') }}?v={{ filemtime(public_path('js/employee_page/retention/retention.js')) }}"></script>
@endpush
