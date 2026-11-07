@extends('layouts.app')

@section('title', 'Retention Requests')

@push('styles')
<style>
    #retentionRequestSearch {
        width: 280px;
        min-width: 280px;
    }

    .retention-request-filters,
    .retention-request-panel {
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        padding: 14px;
    }

    .retention-section {
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        padding: 16px;
        background: #fff;
    }

    .retention-section-title {
        font-size: .78rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: #475569;
        margin-bottom: 12px;
    }

    .retention-request-modal-dialog {
        width: 100%;
        max-width: min(94vw, 1240px);
    }

    #retentionRequestModal .modal-content {
        border: 0;
        border-radius: 18px;
        overflow: hidden;
        box-shadow: 0 24px 70px rgba(15, 23, 42, .22);
    }

    #retentionRequestModal .modal-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid #e6ebf2;
        background: #fff;
    }

    #retentionRequestModal .modal-header .modal-title {
        color: #172033;
        font-size: 1.2rem;
    }

    #retentionRequestModal .modal-body {
        padding: 1.25rem 1.5rem;
        background: #f4f7fb;
    }

    #retentionRequestModal .modal-footer {
        padding: .9rem 1.5rem;
        border-top: 1px solid #e6ebf2;
        background: #fff;
    }

    #retentionRequestModal .select2-container {
        width: 100% !important;
    }

    #retentionRequestModal .select2-container--default .select2-selection--single {
        min-height: 38px;
        height: 38px;
        border-color: #dbe3ed;
        border-radius: .55rem;
        background: #fff;
    }

    #retentionRequestModal .select2-container--default .select2-selection--single .select2-selection__rendered {
        padding-left: .75rem;
        color: #334155;
        line-height: 36px;
    }

    #retentionRequestModal .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 36px;
        right: .25rem;
    }

    #retentionRequestModal .select2-container--default.select2-container--focus .select2-selection--single,
    #retentionRequestModal .select2-container--default.select2-container--open .select2-selection--single {
        border-color: #86b7fe;
        box-shadow: 0 0 0 .2rem rgba(13, 110, 253, .1);
    }

    .retention-details-dialog {
        width: 100%;
        max-width: min(94vw, 1120px);
    }

    #retentionRequestDetailsModal .modal-content {
        border: 0;
        border-radius: 20px;
        overflow: hidden;
        box-shadow: 0 24px 70px rgba(15, 23, 42, .22);
    }

    #retentionRequestDetailsModal .modal-header {
        padding: 20px 24px;
        border-bottom: 1px solid #e6ebf2;
        background: #fff;
    }

    .retention-details-title {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .retention-details-title-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 42px;
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: #eaf2ff;
        color: #1769ff;
        font-size: 1.05rem;
    }

    #retentionRequestDetailsModal .modal-title {
        color: #172033;
        font-size: 1.18rem;
    }

    .retention-details-title small {
        display: block;
        margin-top: 3px;
        color: #64748b;
        font-size: .82rem;
    }

    #retentionRequestDetailsModal .modal-body {
        padding: 18px 22px 22px;
        background: #f4f7fb;
    }

    .retention-details-card {
        margin-bottom: 14px;
        overflow: hidden;
        border: 1px solid #e1e8f0;
        border-radius: 16px;
        background: #fff;
    }

    .retention-details-card:last-child {
        margin-bottom: 0;
    }

    .retention-details-card-header {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 14px 18px;
        border-bottom: 1px solid #edf1f5;
        background: #fbfdff;
    }

    .retention-details-card-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 34px;
        width: 34px;
        height: 34px;
        border-radius: 10px;
        background: #eaf2ff;
        color: #1769ff;
    }

    .retention-details-card-title {
        margin: 0;
        color: #172033;
        font-size: .98rem;
        font-weight: 700;
    }

    .retention-details-card-subtitle {
        display: block;
        margin-top: 2px;
        color: #64748b;
        font-size: .78rem;
    }

    .retention-details-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0 22px;
        padding: 2px 18px 6px;
    }

    .retention-details-item {
        min-width: 0;
        padding: 13px 0;
        border-bottom: 1px solid #edf1f5;
    }

    .retention-details-item--wide {
        grid-column: 1 / -1;
    }

    .retention-details-item-label {
        display: block;
        margin-bottom: 4px;
        color: #64748b;
        font-size: .75rem;
    }

    .retention-details-item-value {
        color: #172033;
        font-size: .9rem;
        font-weight: 650;
        line-height: 1.4;
        overflow-wrap: anywhere;
    }

    .retention-details-card--request-summary .retention-details-card-title {
        color: #1769ff;
    }

    .retention-details-card--request-summary .retention-details-item:nth-child(6) .retention-details-item-value {
        color: #1769ff;
        font-size: 1rem;
    }

    #retentionRequestDetailsModal .retention-details-audit {
        padding-bottom: 4px;
    }

    #retentionRequestDetailsModal .retention-details-audit .retention-request-history {
        margin: 0 18px 14px;
    }

    #retentionRequestDetailsModal .retention-details-audit .table {
        margin-bottom: 0;
        font-size: .82rem;
    }

    #retentionRequestDetailsModal .modal-footer {
        padding: 14px 24px;
        border-top: 1px solid #e6ebf2;
        background: #fff;
    }

    #retentionRequestDetailsModal .retention-detail-hero {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        margin-bottom: 14px;
        padding: 18px 20px;
        border: 1px solid #dbe7f5;
        border-radius: 16px;
        background: linear-gradient(135deg, #eff6ff 0%, #f8fbff 58%, #ffffff 100%);
    }

    #retentionRequestDetailsModal .retention-detail-identity {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    #retentionRequestDetailsModal .retention-detail-avatar {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 46px;
        width: 46px;
        height: 46px;
        border-radius: 13px;
        background: #1769ff;
        color: #fff;
        font-size: 1.1rem;
    }

    #retentionRequestDetailsModal .retention-detail-eyebrow {
        display: block;
        margin-bottom: 3px;
        color: #2563eb;
        font-size: .7rem;
        font-weight: 800;
        letter-spacing: .08em;
        text-transform: uppercase;
    }

    #retentionRequestDetailsModal .retention-detail-name {
        margin: 0;
        color: #172033;
        font-size: 1.05rem;
        font-weight: 750;
    }

    #retentionRequestDetailsModal .retention-detail-meta,
    #retentionRequestDetailsModal .retention-detail-reference {
        display: block;
        margin-top: 3px;
        color: #64748b;
        font-size: .78rem;
    }

    #retentionRequestDetailsModal .retention-detail-status {
        display: flex;
        flex: 0 0 auto;
        flex-direction: column;
        align-items: flex-end;
        gap: 6px;
    }

    #retentionRequestDetailsModal .retention-detail-highlights {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 10px;
        margin-bottom: 14px;
    }

    #retentionRequestDetailsModal .retention-detail-highlight {
        min-width: 0;
        padding: 13px 14px;
        border: 1px solid #e1e8f0;
        border-radius: 12px;
        background: #fff;
    }

    #retentionRequestDetailsModal .retention-detail-highlight span,
    #retentionRequestDetailsModal .retention-detail-highlight small {
        display: block;
        color: #64748b;
        font-size: .72rem;
    }

    #retentionRequestDetailsModal .retention-detail-highlight strong {
        display: block;
        margin-top: 4px;
        overflow-wrap: anywhere;
        color: #172033;
        font-size: .92rem;
        line-height: 1.3;
    }

    #retentionRequestDetailsModal .retention-detail-highlight small {
        margin-top: 3px;
        color: #94a3b8;
    }

    #retentionRequestDetailsModal .retention-detail-layout {
        display: grid;
        grid-template-columns: minmax(0, 1.6fr) minmax(275px, .9fr);
        gap: 14px;
        align-items: start;
    }

    #retentionRequestDetailsModal .retention-detail-panel {
        overflow: hidden;
        margin-bottom: 14px;
        border: 1px solid #e1e8f0;
        border-radius: 15px;
        background: #fff;
    }

    #retentionRequestDetailsModal .retention-detail-panel:last-child {
        margin-bottom: 0;
    }

    #retentionRequestDetailsModal .retention-detail-panel-header {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 13px 16px;
        border-bottom: 1px solid #edf1f5;
        background: #fbfdff;
    }

    #retentionRequestDetailsModal .retention-detail-panel-header i {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 30px;
        height: 30px;
        border-radius: 9px;
        background: #eaf2ff;
        color: #1769ff;
    }

    #retentionRequestDetailsModal .retention-detail-panel-header strong {
        display: block;
        color: #172033;
        font-size: .92rem;
    }

    #retentionRequestDetailsModal .retention-detail-panel-header small {
        display: block;
        margin-top: 2px;
        color: #64748b;
        font-size: .74rem;
    }

    #retentionRequestDetailsModal .retention-detail-panel-body {
        padding: 4px 16px 10px;
    }

    #retentionRequestDetailsModal .retention-detail-fields {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0 20px;
    }

    #retentionRequestDetailsModal .retention-detail-field {
        min-width: 0;
        padding: 11px 0;
        border-bottom: 1px solid #edf1f5;
    }

    #retentionRequestDetailsModal .retention-detail-field--wide {
        grid-column: 1 / -1;
    }

    #retentionRequestDetailsModal .retention-detail-field-label {
        display: block;
        margin-bottom: 4px;
        color: #64748b;
        font-size: .72rem;
    }

    #retentionRequestDetailsModal .retention-detail-field-value {
        color: #172033;
        font-size: .86rem;
        font-weight: 650;
        line-height: 1.4;
        overflow-wrap: anywhere;
    }

    #retentionRequestDetailsModal .retention-detail-field-value--muted {
        color: #94a3b8;
        font-weight: 500;
    }

    #retentionRequestDetailsModal .retention-detail-note {
        margin: 12px 16px 16px;
        padding: 10px 12px;
        border: 1px solid #bfdbfe;
        border-radius: 10px;
        background: #eff6ff;
        color: #1e3a8a;
        font-size: .78rem;
        line-height: 1.45;
    }

    #retentionRequestDetailsModal .retention-detail-pill {
        display: inline-flex;
        align-items: center;
        min-height: 24px;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: .7rem;
        font-weight: 700;
    }

    #retentionRequestDetailsModal .retention-detail-pill--success { background: #dcfce7; color: #166534; }
    #retentionRequestDetailsModal .retention-detail-pill--warning { background: #fef3c7; color: #92400e; }
    #retentionRequestDetailsModal .retention-detail-pill--danger { background: #fee2e2; color: #991b1b; }
    #retentionRequestDetailsModal .retention-detail-pill--secondary { background: #e2e8f0; color: #475569; }

    #retentionRequestDetailsModal .retention-detail-timeline {
        padding: 4px 16px 12px;
    }

    #retentionRequestDetailsModal .retention-detail-timeline-item {
        position: relative;
        display: grid;
        grid-template-columns: 16px minmax(0, 1fr);
        gap: 10px;
        padding: 10px 0;
    }

    #retentionRequestDetailsModal .retention-detail-timeline-item:not(:last-child)::after {
        position: absolute;
        top: 27px;
        bottom: -10px;
        left: 7px;
        width: 1px;
        background: #dbe3ed;
        content: '';
    }

    #retentionRequestDetailsModal .retention-detail-timeline-dot {
        position: relative;
        z-index: 1;
        width: 15px;
        height: 15px;
        margin-top: 2px;
        border: 3px solid #dbeafe;
        border-radius: 50%;
        background: #2563eb;
    }

    #retentionRequestDetailsModal .retention-detail-timeline-title {
        display: flex;
        justify-content: space-between;
        gap: 8px;
        color: #172033;
        font-size: .78rem;
        font-weight: 700;
    }

    #retentionRequestDetailsModal .retention-detail-timeline-meta {
        margin-top: 3px;
        color: #64748b;
        font-size: .72rem;
        line-height: 1.4;
    }

    #retentionRequestDetailsModal .retention-detail-audit {
        margin-top: 14px;
        border: 1px solid #e1e8f0;
        border-radius: 12px;
        background: #fff;
    }

    #retentionRequestDetailsModal .retention-detail-audit summary {
        cursor: pointer;
        padding: 11px 14px;
        color: #475569;
        font-size: .78rem;
        font-weight: 700;
    }

    #retentionRequestDetailsModal .retention-detail-audit .retention-request-history {
        margin: 0 12px 12px;
    }

    #retentionRequestDetailsModal .retention-detail-audit .table {
        margin-bottom: 0;
        font-size: .74rem;
    }

    @media (max-width: 767.98px) {
        #retentionRequestDetailsModal .modal-header,
        #retentionRequestDetailsModal .modal-body,
        #retentionRequestDetailsModal .modal-footer {
            padding-left: 16px;
            padding-right: 16px;
        }

        .retention-details-grid {
            grid-template-columns: 1fr;
            gap: 0;
        }

        .retention-details-item--wide {
            grid-column: auto;
        }

        #retentionRequestDetailsModal .retention-detail-hero {
            align-items: flex-start;
            flex-direction: column;
        }

        #retentionRequestDetailsModal .retention-detail-status {
            align-items: flex-start;
        }

        #retentionRequestDetailsModal .retention-detail-highlights,
        #retentionRequestDetailsModal .retention-detail-layout,
        #retentionRequestDetailsModal .retention-detail-fields {
            grid-template-columns: 1fr;
        }

        #retentionRequestDetailsModal .retention-detail-field--wide {
            grid-column: auto;
        }
    }

    .retention-readonly {
        min-height: 38px;
        border-radius: 9px;
        background: #f8fafc;
        border: 1px solid #e5e7eb;
        padding: 8px 10px;
        color: #0f172a;
    }

    .retention-summary-card {
        position: sticky;
        top: 12px;
        color: #172033;
        background: #fff;
        border: 1px solid #dfe7f1;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 8px 24px rgba(15, 23, 42, .06);
    }

    .retention-summary-header {
        padding: 1.15rem 1.2rem;
        background: linear-gradient(135deg, #eff6ff, #f8fbff);
        border-bottom: 1px solid #e2eaf4;
    }

    .retention-summary-eyebrow {
        display: block;
        margin-bottom: .25rem;
        color: #2563eb;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .08em;
        text-transform: uppercase;
    }

    .retention-summary-header h5 {
        margin: 0;
        color: #172033;
        font-size: 1.08rem;
        font-weight: 750;
    }

    .retention-summary-header p {
        margin: .35rem 0 0;
        color: #64748b;
        font-size: .82rem;
        line-height: 1.45;
    }

    .retention-summary-body {
        padding: 1.1rem 1.2rem 1.2rem;
    }

    .retention-summary-employee {
        display: flex;
        align-items: center;
        gap: .75rem;
        margin-bottom: 1rem;
        padding-bottom: 1rem;
        border-bottom: 1px solid #e8edf3;
    }

    .retention-summary-avatar {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 42px;
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: #e8f1ff;
        color: #1769e0;
        font-size: 1.1rem;
    }

    .retention-summary-employee-label {
        display: block;
        margin-bottom: .15rem;
        color: #64748b;
        font-size: .72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
    }

    .retention-summary-employee-name {
        display: block;
        color: #172033;
        font-size: .98rem;
        font-weight: 750;
        line-height: 1.25;
    }

    .retention-summary-employee-meta {
        display: block;
        margin-top: .18rem;
        color: #64748b;
        font-size: .8rem;
    }

    .retention-summary-group {
        margin-bottom: 1rem;
    }

    .retention-summary-group:last-of-type {
        margin-bottom: 0;
    }

    .retention-summary-group-title {
        margin-bottom: .25rem;
        color: #475569;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .06em;
        text-transform: uppercase;
    }

    .retention-summary-line {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        align-items: baseline;
        border-bottom: 1px solid #edf1f5;
        padding: .55rem 0;
        color: #64748b;
        font-size: .82rem;
    }

    .retention-summary-line strong {
        max-width: 62%;
        color: #172033;
        font-size: .84rem;
        font-weight: 700;
        line-height: 1.35;
    }

    .retention-summary-note {
        margin-top: 1rem;
        padding: .8rem .85rem;
        border: 1px solid #bfdbfe;
        border-radius: 10px;
        background: #eff6ff;
        color: #1e3a8a;
        font-size: .8rem;
        line-height: 1.45;
    }

    .retention-calculation-preview {
        margin-top: 1rem;
        padding: .9rem;
        border: 1px solid #bfdbfe;
        border-radius: 12px;
        background: #f8fbff;
    }

    .retention-calculation-heading {
        display: flex;
        align-items: center;
        gap: .55rem;
        margin-bottom: .75rem;
        color: #1d4ed8;
    }

    .retention-calculation-heading i {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        border-radius: 8px;
        background: #dbeafe;
    }

    .retention-calculation-heading strong {
        display: block;
        color: #172033;
        font-size: .84rem;
    }

    .retention-calculation-heading small {
        display: block;
        margin-top: .1rem;
        color: #64748b;
        font-size: .72rem;
    }

    .retention-calculation-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .55rem;
    }

    .retention-calculation-item {
        padding: .55rem .6rem;
        border: 1px solid #e2eaf4;
        border-radius: 8px;
        background: #fff;
    }

    .retention-calculation-item span {
        display: block;
        color: #64748b;
        font-size: .7rem;
    }

    .retention-calculation-item strong {
        display: block;
        margin-top: .15rem;
        color: #172033;
        font-size: .85rem;
    }

    .retention-calculation-source {
        margin: .7rem 0 0;
        color: #64748b;
        font-size: .72rem;
        line-height: 1.4;
    }

    .retention-policy-modal .modal-content {
        border: 0;
        border-radius: 1rem;
        overflow: hidden;
    }

    .retention-policy-modal-dialog {
        width: 100%;
        max-width: min(92vw, 1450px);
    }

    .retention-policy-modal .modal-header {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid #e5e7eb;
        background: #fff;
    }

    .retention-policy-modal .modal-body {
        padding: 1.25rem 1.5rem;
        background: #f8fafc;
    }

    .retention-policy-modal .modal-footer {
        padding: .85rem 1.5rem;
        background: #fff;
        border-top: 1px solid #e5e7eb;
    }

    .retention-policy-modal-heading {
        display: flex;
        align-items: center;
        gap: .75rem;
    }

    .retention-policy-modal-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: #e8f1ff;
        color: #1769e0;
        font-size: 1.2rem;
    }

    .retention-policy-modal-heading h5 {
        margin: 0;
        color: #172033;
        font-weight: 700;
    }

    .retention-policy-modal-heading p {
        margin: .15rem 0 0;
        color: #64748b;
        font-size: .88rem;
    }

    .retention-policy-card {
        height: 100%;
        border: 1px solid #e2e8f0;
        border-radius: .85rem;
        background: #fff;
        overflow: hidden;
    }

    .retention-policy-card-header {
        padding: 1rem 1.1rem;
        border-bottom: 1px solid #e5e7eb;
        background: #fbfdff;
    }

    .retention-policy-card-header h6 {
        margin: 0;
        color: #172033;
        font-weight: 700;
    }

    .retention-policy-card-header small {
        display: block;
        margin-top: .2rem;
        color: #64748b;
    }

    .retention-policy-card-body {
        padding: 1.1rem;
    }

    .retention-policy-card .form-label {
        color: #475569;
        font-size: .85rem;
        font-weight: 600;
    }

    .retention-policy-card .form-control,
    .retention-policy-card .select2-container .select2-selection--single {
        min-height: 40px;
        height: 40px;
        border-color: #dbe3ed;
        border-radius: .55rem;
    }

    .retention-policy-card .select2-container {
        width: 100% !important;
    }

    .retention-policy-card .select2-container .select2-selection__rendered {
        line-height: 38px;
        padding-left: .75rem;
    }

    .retention-policy-card .select2-container .select2-selection__arrow {
        height: 38px;
        right: .25rem;
    }

    .retention-policy-table-wrap {
        overflow-x: auto;
        border: 1px solid #e5e7eb;
        border-radius: .65rem;
    }

    .retention-policy-table-wrap table {
        width: 100%;
        min-width: 0;
        table-layout: fixed;
        margin-bottom: 0;
    }

    .retention-policy-table-wrap th {
        color: #475569;
        font-size: .75rem;
        letter-spacing: .03em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .retention-policy-table-wrap td,
    .retention-policy-table-wrap th {
        padding: .7rem .75rem;
        vertical-align: middle;
    }

    .retention-policy-table-wrap td:nth-child(1),
    .retention-policy-table-wrap td:nth-child(2) {
        white-space: normal;
        overflow-wrap: anywhere;
    }

    .retention-policy-table-wrap td:last-child,
    .retention-policy-table-wrap th:last-child {
        width: 125px;
        white-space: nowrap;
    }

    @media (max-width: 767.98px) {
        .retention-request-modal-dialog {
            max-width: 96vw;
        }

        .retention-summary-card {
            position: static;
        }

        .retention-calculation-grid {
            grid-template-columns: 1fr;
        }

        .retention-policy-modal-dialog {
            max-width: 96vw;
        }

        .retention-policy-table-wrap table {
            min-width: 610px;
        }
    }

    @media (max-width: 575.98px) {
        #retentionRequestSearch {
            width: 100%;
            min-width: 0;
        }
    }
</style>
<link rel="stylesheet" href="{{ asset('css/transaction/retention_requests.css') }}?v={{ filemtime(public_path('css/transaction/retention_requests.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/shared/utility_filter_grid.css') }}?v={{ filemtime(public_path('assets/css/shared/utility_filter_grid.css')) }}">
@endpush

@section('content')
<div class="page-section retention-request-page" id="retentionRequestsPage">
    <div class="card border-0 shadow-sm retention-request-page-card">
        <div class="card-header bg-white d-flex justify-content-between align-items-center gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Retention Authorization Requests</h5>
                <small class="text-muted">Create formal employee authorization requests before payroll retention can become active.</small>
            </div>
            <div class="retention-request-header-tools d-flex justify-content-end align-items-center gap-2 flex-wrap">
                @can('transaction retention percentage policies manage')
                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#retentionMinimumModal">
                    <i class="bi bi-percent me-1"></i> Retention Minimum
                </button>
                @endcan
                @can('transaction retention requests create')
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#retentionRequestModal">
                    <i class="bi bi-plus-circle"></i> New Retention Request
                </button>
                @endcan
                <input type="text" class="form-control form-control-sm table-search" id="retentionRequestSearch" placeholder="Search retention requests...">
            </div>
        </div>
        <div class="card-body">
            <div class="retention-request-filters mb-3">
                <div class="retention-request-filter-grid hrmis-utility-filter-grid hrmis-utility-filter-grid--6">
                    <div class="retention-request-filter-field">
                        <label class="form-label fw-semibold mb-1">Status</label>
                        <select class="form-select retention-request-filter-select2" id="retentionRequestStatus">
                            <option value="all">All</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Disapproved</option>
                            <option value="cancelled">Cancelled</option>
                            <option value="completed">Completed</option>
                            <option value="stopped">Stopped</option>
                        </select>
                    </div>
                    <div class="retention-request-filter-field">
                        <label class="form-label fw-semibold mb-1">Date From</label>
                        <input type="date" class="form-control" id="retentionRequestDateFrom" value="{{ now()->subMonth()->format('Y-m-d') }}">
                    </div>
                    <div class="retention-request-filter-field">
                        <label class="form-label fw-semibold mb-1">Date To</label>
                        <input type="date" class="form-control" id="retentionRequestDateTo" value="{{ now()->format('Y-m-d') }}">
                    </div>
                    <div class="retention-request-filter-field">
                        <label class="form-label fw-semibold mb-1" for="retentionRequestBranch">Branch</label>
                        <select class="form-select retention-request-filter-select2" id="retentionRequestBranch">
                            <option value="">All Branches</option>
                            @foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="retention-request-filter-field">
                        <label class="form-label fw-semibold mb-1" for="retentionRequestDepartment">Department</label>
                        <select class="form-select retention-request-filter-select2" id="retentionRequestDepartment">
                            <option value="">All Departments</option>
                            @foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach
                        </select>
                    </div>
                    <button type="button" class="btn btn-outline-secondary hrmis-filter-reset" id="retentionRequestResetFilters">Reset Filters</button>
                </div>
            </div>

            <ul class="nav nav-tabs retention-request-tabs mb-3" role="tablist">
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link active" id="retentionRequestsTab" role="tab" aria-selected="true">
                        Retention Requests
                    </button>
                </li>
                @can('transaction retention stop requests view')
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link" id="retentionStopTab" role="tab" aria-selected="false">
                        Stop Requests
                        <span class="retention-request-notification-dot d-none" id="retentionStopDot" aria-label="New stop requests"></span>
                    </button>
                </li>
                @endcan
            </ul>

            <div class="retention-request-table-shell" id="retentionRequestsTableShell">
                <div class="retention-request-table-responsive">
                    <div class="retention-request-table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="retentionRequestsTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th>Ref. No.</th>
                                    <th>Employee</th>
                                    <th>Deduction Amount</th>
                                    <th>Status</th>
                                    <th>Created Date</th>
                                    <th>Approval Date</th>
                                    <th>Created By</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="retentionRequestsTable" data-page-window="adjacent"></div>
            </div>
            <div class="d-none" id="retentionStopView">
                <div class="retention-request-table-shell">
                    <div class="retention-request-table-responsive">
                        <div class="retention-request-table-scroll">
                            <table class="table table-hover align-middle mb-0 w-100" id="retentionStopTable">
                                <thead class="table-light text-uppercase small"><tr><th>Reference</th><th>Employee</th><th>Retention</th><th>Authorized</th><th>Deduction</th><th>Reason</th><th>Requested</th><th>Actions</th></tr></thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="dt-bottom-host" data-table-host="retentionStopTable" data-page-window="adjacent"></div>
                </div>
            </div>
        </div>
    </div>
</div>

@can('transaction retention percentage policies manage')
<div class="modal fade retention-policy-modal" id="retentionMinimumModal" tabindex="-1" aria-labelledby="retentionMinimumModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable retention-policy-modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <div class="retention-policy-modal-heading">
                    <span class="retention-policy-modal-icon"><i class="bi bi-percent"></i></span>
                    <div>
                        <h5 id="retentionMinimumModalLabel">Retention Minimum</h5>
                        <p>Configure the minimum retention percentage used for payroll deductions.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-lg-5">
                        <section class="retention-policy-card">
                            <div class="retention-policy-card-header">
                                <h6>Default minimum percentage</h6>
                                <small>Used when no Branch + Department override is configured.</small>
                            </div>
                            <div class="retention-policy-card-body">
                                <form id="retentionMinimumFallbackForm">
                                    @csrf
                                    <label class="form-label" for="retentionMinimumFallbackInput">Fallback minimum</label>
                                    <div class="input-group mb-3">
                                        <input class="form-control" type="number" id="retentionMinimumFallbackInput" name="minimum_percentage" min="0.0001" max="100" step="0.0001" value="{{ $retentionMinimumFallback ? number_format((float) $retentionMinimumFallback->minimum_percentage, 4, '.', '') : '' }}" required>
                                        <span class="input-group-text">%</span>
                                    </div>
                                    <button type="submit" class="btn btn-primary" id="retentionMinimumFallbackSave">
                                        <i class="bi bi-save2 me-1"></i> Save Default
                                    </button>
                                </form>
                                <div class="small text-muted mt-3">The configured value is applied to employees without an exact Branch + Department rule.</div>
                            </div>
                        </section>
                    </div>
                    <div class="col-lg-7">
                        <section class="retention-policy-card">
                            <div class="retention-policy-card-header">
                                <h6>Branch + Department overrides</h6>
                                <small>An override takes precedence over the default minimum percentage.</small>
                            </div>
                            <div class="retention-policy-card-body">
                                <form id="retentionMinimumOverrideForm" class="row g-3 align-items-end">
                                    @csrf
                                    <div class="col-md-5">
                                        <label class="form-label" for="retentionMinimumBranch">Branch</label>
                                        <select class="form-select retention-minimum-select2" id="retentionMinimumBranch" name="branch_id" required>
                                            <option value="">Select branch</option>
                                            @foreach($retentionMinimumBranches as $branch)
                                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-7">
                                        <label class="form-label" for="retentionMinimumDepartment">Department</label>
                                        <select class="form-select retention-minimum-select2" id="retentionMinimumDepartment" name="department_id" required>
                                            <option value="">Select department</option>
                                            @foreach($retentionMinimumDepartments as $department)
                                                <option value="{{ $department->id }}" data-branch="{{ $department->combranch }}">{{ $department->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label" for="retentionMinimumOverrideInput">Minimum percentage</label>
                                        <div class="input-group">
                                            <input class="form-control" type="number" id="retentionMinimumOverrideInput" name="minimum_percentage" min="0.0001" max="100" step="0.0001" required>
                                            <span class="input-group-text">%</span>
                                        </div>
                                    </div>
                                    <div class="col-md-7 d-flex gap-2">
                                        <button type="submit" class="btn btn-outline-primary" id="retentionMinimumOverrideSave">
                                            <i class="bi bi-save2 me-1"></i> Save Override
                                        </button>
                                        <button type="button" class="btn btn-outline-secondary" id="retentionMinimumOverrideNew">Clear</button>
                                    </div>
                                </form>

                                <div class="retention-policy-table-wrap mt-4">
                                    <table class="table table-sm align-middle">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Branch</th>
                                                <th>Department</th>
                                                <th>Minimum</th>
                                                <th>Status</th>
                                                <th class="text-end">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($retentionMinimumOverrides as $override)
                                                <tr>
                                                    <td>{{ $retentionMinimumBranches->firstWhere('id', $override->branch_id)?->name ?? '-' }}</td>
                                                    <td>{{ $retentionMinimumDepartments->firstWhere('id', $override->department_id)?->name ?? '-' }}</td>
                                                    <td>{{ number_format((float) $override->minimum_percentage, 4) }}%</td>
                                                    <td><span class="badge {{ $override->enabled ? 'bg-success' : 'bg-secondary' }}">{{ $override->enabled ? 'Active' : 'Disabled' }}</span></td>
                                                    <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger js-delete-retention-minimum" data-id="{{ $override->id }}"><i class="bi bi-trash3 me-1"></i> Remove</button></td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="5" class="text-muted text-center py-3">No Branch + Department overrides configured.</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </section>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Close</button>
            </div>
        </div>
    </div>
</div>
@endcan

<div class="modal fade" id="retentionRequestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog retention-request-modal-dialog modal-dialog-scrollable">
        <form class="modal-content" id="retentionRequestForm">
            @csrf
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-semibold">Create Retention Authorization Request</h5>
                    <small class="text-muted">This creates a pending request. Payroll deductions start only after employee approval.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-lg-8">
                        <div class="retention-section mb-3">
                            <div class="retention-section-title">1. Employee Information</div>
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold">Employee</label>
                                    <select class="form-select" id="retentionEmployeeSelect" name="employee_id" required></select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Employee Code</label>
                                    <div class="retention-readonly" id="employeeCodePreview">-</div>
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label fw-semibold">Employee Name</label>
                                    <div class="retention-readonly" id="employeeNamePreview">-</div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Department</label>
                                    <div class="retention-readonly" id="departmentPreview">-</div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Position</label>
                                    <div class="retention-readonly" id="positionPreview">-</div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Date Hired</label>
                                    <div class="retention-readonly" id="dateHiredPreview">-</div>
                                </div>
                            </div>
                        </div>

                        <div class="retention-section mb-3">
                            <div class="retention-section-title">2. Retention Details</div>
                            <div class="row g-3">
                                <div class="col-md-6"><label class="form-label fw-semibold">Deduction Method</label><select class="form-select" id="deductionMethod" name="deduction_method" required><option value="fixed_amount">Amount per Cut-off</option><option value="percentage">Percentage of Gross Income per Cut-off</option></select></div>
                                <div class="col-md-6" id="adminRetentionFixedGroup"><label class="form-label fw-semibold" id="adminRetentionFixedLabel">Amount per Cut-off</label><input type="number" class="form-control" id="deductionAmount" name="deduction_amount" min="0.01" step="0.01"></div>
                                <div class="col-md-6 d-none" id="adminRetentionPercentageGroup"><label class="form-label fw-semibold" id="adminRetentionPercentageLabel">Percentage of Gross Income per Cut-off</label><div class="input-group"><input type="number" class="form-control" id="deductionPercentage" name="deduction_percentage" min="0.0001" max="100" step="0.0001"><span class="input-group-text">%</span></div></div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="retentionType">Retention Type <span class="text-danger">*</span></label>
                                    <select class="form-select" id="retentionType" name="retention_type" required>
                                        <option value="">Select Retention Type</option>
                                        <option value="mandatory">Mandatory</option>
                                        <option value="discretionary">Discretionary</option>
                                    </select>
                                </div>
                                <div class="col-md-6" id="adminRetentionApproverGroup">
                                    <label class="form-label fw-semibold">Department Approver</label>
                                    <input type="hidden" name="department_approver_employee_id" id="departmentApproverEmployeeId">
                                    <input type="hidden" id="retentionAdminApproverDate" value="{{ now()->toDateString() }}"><div class="department-approver-preview" data-department-approver data-department-approver-type="retention" data-employee-selector="#retentionEmployeeSelect" data-from-selector="#retentionAdminApproverDate" data-to-selector="#retentionAdminApproverDate" data-preview-route="{{ route('approval.department-approver-preview') }}">
                                        <div class="small text-muted mb-1" data-approver-mode></div><input type="text" class="form-control bg-light" data-approver-display value="Choose an employee to resolve the Department approver." readonly>
                                    </div>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label fw-semibold">Purpose</label>
                                    <textarea class="form-control" id="purpose" name="purpose" rows="3" required placeholder="State the business reason and employee authorization context."></textarea>
                                </div>
                            </div>
                        </div>

                        <div class="retention-section mb-3">
                            <div class="retention-section-title">3. Payment Schedule</div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="adminRetentionAutoStartPeriod">Start Period</label>
                                    <input type="hidden" name="auto_start_period" value="0">
                                    <div class="form-check form-switch mb-2 retention-start-period-switch">
                                        <input class="form-check-input" type="checkbox" name="auto_start_period" value="1" id="adminRetentionAutoStartPeriod" checked>
                                        <label class="form-check-label" for="adminRetentionAutoStartPeriod">Use automatic Start Period <small>Recommended for current payroll processing.</small></label>
                                    </div>
                                    <div class="row g-2 d-none retention-manual-start-fields" id="adminRetentionManualStartFields">
                                        <div class="col-sm-6"><label class="form-label small" for="adminRetentionStartMonth">Start Month</label><input type="month" class="form-control" name="start_month" id="adminRetentionStartMonth"></div>
                                        <div class="col-sm-6"><label class="form-label small" id="adminRetentionStartPeriodLabel" for="adminRetentionStartPayPeriod">Start Cut-off</label><select class="form-select" name="start_pay_period" id="adminRetentionStartPayPeriod"></select></div>
                                        <div class="col-12"><small class="retention-manual-start-note"><i class="bi bi-info-circle" aria-hidden="true"></i> Manual mode is intended for historical or testing records.</small></div>
                                    </div>
                                    <input class="form-control" id="adminRetentionStartCutoff" value="Calculated from employee payroll state" readonly>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="retentionCoverageType">Retention Coverage</label>
                                    <select class="form-select" id="retentionCoverageType" name="payroll_coverage_type" required>
                                        <option value="cutoff">Regular Cut-off</option>
                                        <option value="weekly">Weekly</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="deductionFrequency">Deduction Frequency</label>
                                    <div id="retentionAtomicFrequencyOptions" class="d-flex gap-3 flex-wrap mb-2">
                                        <label class="form-check"><input class="form-check-input retention-regular-frequency" type="checkbox" name="regular_periods[]" value="1"> 15th Cut-off</label>
                                        <label class="form-check"><input class="form-check-input retention-regular-frequency" type="checkbox" name="regular_periods[]" value="2"> 30th Cut-off</label>
                                    </div>
                                    <input type="hidden" id="deductionFrequency" name="deduction_frequency" value="semi_monthly">
                                    <input type="hidden" id="weeklyDeductionFrequency" name="deduction_frequency" value="weekly" disabled>
                                </div>
                                <div class="col-md-6 d-none" id="weeklyDeductionWeeksPanel">
                                    <label class="form-label fw-semibold d-block">Deduction Weeks</label>
                                    <div class="d-flex flex-wrap gap-3 align-items-center">
                                        @foreach ([1 => '1st Week', 2 => '2nd Week', 3 => '3rd Week', 4 => '4th Week'] as $week => $label)
                                            <label class="form-check mb-0">
                                                <input class="form-check-input weekly-period-checkbox" type="checkbox" name="weekly_periods[]" value="{{ $week }}" id="adminWeeklyPeriod{{ $week }}">
                                                <span class="form-check-label">{{ $label }}</span>
                                            </label>
                                        @endforeach
                                        <label class="form-check mb-0">
                                            <input class="form-check-input" type="checkbox" id="adminSelectAllWeeklyPeriods">
                                            <span class="form-check-label">Select All Weeks</span>
                                        </label>
                                    </div>
                                </div>
                                <div class="col-md-6"><label class="form-label fw-semibold">End Month</label><input type="month" class="form-control" id="adminRetentionEndMonth" required><input type="hidden" name="end_month" id="adminRetentionEndMonthValue"><input type="hidden" name="end_year" id="adminRetentionEndYearValue"></div>
                                <div class="col-md-3"><label class="form-label fw-semibold" id="adminRetentionEndPeriodLabel">End Cut-off</label><select class="form-select" name="end_pay_period" id="adminRetentionEndCutoff" required><option value="1">15th of the Month</option><option value="2">30th of the Month</option></select></div>
                                <div class="col-md-3 d-flex align-items-end"><button type="button" class="btn btn-outline-primary w-100" id="btnAdminRetentionCalculate"><i class="fas fa-calculator me-1"></i>Calculate</button></div>
                                <div class="col-12"><div class="alert alert-info mt-2 mb-0 d-none" id="mandatoryRetentionNotice">This Mandatory Retention will activate immediately and does not require approval.</div></div>
                            </div>
                        </div>

                    </div>

                    <div class="col-lg-4">
                        <aside class="retention-summary-card" aria-live="polite">
                            <div class="retention-summary-header">
                                <span class="retention-summary-eyebrow">Before you submit</span>
                                <h5>Confirmation preview</h5>
                                <p>Review the employee and payroll deduction plan that will be submitted.</p>
                            </div>
                            <div class="retention-summary-body">
                                <div id="retentionRequestPreview"></div>
                                <div class="retention-calculation-preview d-none" id="adminRetentionSchedulePreview"></div>
                                <div class="retention-summary-note" id="retentionWorkflowNotice">
                                    This request will remain pending until the employee acknowledges it. Payroll deductions will not start before approval.
                                </div>
                            </div>
                        </aside>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary" id="saveRetentionRequestBtn">Create Retention</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="retentionRequestDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable retention-details-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <div class="retention-details-title">
                    <div class="retention-details-title-icon"><i class="fas fa-file-alt" aria-hidden="true"></i></div>
                    <div>
                        <h5 class="modal-title fw-semibold mb-0">Retention Request Details</h5>
                        <small>Review the request, employee information, schedule, and approval history.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="retentionRequestDetailsBody"></div>
            <div class="modal-footer justify-content-between">
                @can('transaction retention direct stop')
                <button type="button" class="btn btn-outline-danger d-none" id="retentionRequestDetailsStopButton">
                    <i class="fas fa-ban me-1" aria-hidden="true"></i>Stop Retention
                </button>
                @endcan
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1" aria-hidden="true"></i>Close
                </button>
            </div>
        </div>
    </div>
</div>

@can('transaction retention direct stop')
<div class="modal fade" id="retentionDirectStopModal" tabindex="-1" aria-labelledby="retentionDirectStopModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="retentionDirectStopForm">
            @csrf
            <input type="hidden" id="retentionDirectStopRequestId" name="request_id">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-semibold" id="retentionDirectStopModalLabel">
                        <i class="fas fa-ban text-danger me-2" aria-hidden="true"></i>Stop Retention
                    </h5>
                    <small class="text-muted">Direct administrative action for an active Retention authorization.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning d-flex gap-2 align-items-start">
                    <i class="fas fa-exclamation-triangle mt-1" aria-hidden="true"></i>
                    <div>
                        Stopping this Retention will prevent future deductions for this authorization. Previously collected Retention and released payroll records will remain unchanged.
                        <div class="small mt-2">Any generated but unreleased payroll containing this authorization must be reviewed through the existing payroll correction or release workflow.</div>
                    </div>
                </div>

                <div class="row g-3 mb-3" id="retentionDirectStopSummary">
                    <div class="col-md-6"><div class="small text-muted">Employee</div><div class="fw-semibold" id="retentionDirectStopEmployee">-</div></div>
                    <div class="col-md-6"><div class="small text-muted">Retention reference number</div><div class="fw-semibold" id="retentionDirectStopReference">-</div></div>
                    <div class="col-md-6"><div class="small text-muted">Deduction method</div><div id="retentionDirectStopMethod">-</div></div>
                    <div class="col-md-6"><div class="small text-muted">Deduction amount / percentage</div><div id="retentionDirectStopAmount">-</div></div>
                    <div class="col-md-6"><div class="small text-muted">Deduction frequency</div><div id="retentionDirectStopFrequency">-</div></div>
                    <div class="col-md-6"><div class="small text-muted">Current Retention status</div><div id="retentionDirectStopStatus">-</div></div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold" for="retentionDirectStopReason">Mandatory Stop Reason <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="retentionDirectStopReason" name="stop_reason" rows="5" maxlength="2000" required placeholder="Enter the administrative reason for stopping this Retention..."></textarea>
                    <div class="invalid-feedback" id="retentionDirectStopReasonError"></div>
                </div>

                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="retentionDirectStopConfirmed" name="confirmed" value="1" required>
                    <label class="form-check-label" for="retentionDirectStopConfirmed">I confirm that I want to stop this Retention authorization immediately.</label>
                    <div class="invalid-feedback" id="retentionDirectStopConfirmedError"></div>
                </div>
                <div class="alert alert-danger d-none mt-3 mb-0" id="retentionDirectStopError" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger" id="retentionDirectStopSubmitButton">
                    <i class="fas fa-ban me-1" aria-hidden="true"></i>Confirm Stop Retention
                </button>
            </div>
        </form>
    </div>
</div>
@endcan
@endsection

@push('scripts')
<script>
window.pageConfig = {
    filterState: { userId: @json(auth()->id()), context: 'backoffice', pageKey: 'utilities.transaction.retention_requests' },
    routes: {
        list: @json(route('transaction.retention_requests.list')),
        show: @json(route('transaction.retention_requests.show', ['id' => '__ID__'])),
        store: @json(route('transaction.retention_requests.store')),
        preview: @json(route('transaction.retention_requests.preview')),
        cancel: @json(route('transaction.retention_requests.cancel', ['id' => '__ID__'])),
        directStop: @json(route('transaction.retention_requests.direct_stop', ['id' => '__ID__'])),
        print: @json(route('transaction.retention_requests.print', ['id' => '__ID__'])),
        employees: @json(route('transaction.retention_requests.employees'))
        ,stopList: @json(route('transaction.retention_requests.stop_requests.list'))
        ,stopApprove: @json(route('transaction.retention_requests.stop_requests.approve',['id'=>'__ID__']))
        ,stopReject: @json(route('transaction.retention_requests.stop_requests.reject',['id'=>'__ID__']))
        ,retentionMinimumFallback: @json(route('setup.retention-percentage-policies.fallback'))
        ,retentionMinimumOverride: @json(route('setup.retention-percentage-policies.override'))
        ,retentionMinimumDeleteOverride: @json(url('setup/retention-percentage-policies/overrides'))
    },
    permissions: {
        create: @json(auth()->user()?->can('transaction retention requests create') ?? false),
        cancel: @json(auth()->user()?->can('transaction retention requests cancel') ?? false),
        directStop: @json(auth()->user()?->can('transaction retention direct stop') ?? false),
        print: @json(auth()->user()?->can('transaction retention requests view') ?? false)
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/shared/filter_state.js') }}?v={{ filemtime(public_path('js/shared/filter_state.js')) }}"></script>
<script src="{{ asset('js/transaction/retention_requests.js') }}?v={{ filemtime(public_path('js/transaction/retention_requests.js')) }}"></script>
@endpush
