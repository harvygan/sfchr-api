@extends('layouts.app')

@section('title', 'Employee Retention Requests')

@push('styles')
<style>
    #retentionManagerApproval {
        --retention-blue: #1769ff;
        --retention-ink: #172338;
        --retention-muted: #667085;
        --retention-border: #e2e8f0;
        padding: 22px 18px 30px;
    }

    #retentionManagerApproval .retention-manager-shell {
        overflow: hidden;
        border: 1px solid #e5ebf2;
        border-radius: 20px;
        background: #fff;
        box-shadow: 0 10px 32px rgba(15, 23, 42, .06);
    }

    #retentionManagerApproval .retention-manager-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        padding: 24px 26px 20px;
        border-bottom: 1px solid #e8edf3;
        background: linear-gradient(135deg, #fff 0%, #f8fbff 100%);
    }

    #retentionManagerApproval .retention-manager-title {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
    }

    #retentionManagerApproval .retention-manager-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 auto;
        width: 46px;
        height: 46px;
        border-radius: 13px;
        color: var(--retention-blue);
        background: #eaf2ff;
        font-size: 1.25rem;
    }

    #retentionManagerDetailsModal .retention-modal-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 44px;
        flex: 0 0 auto;
        border-radius: 13px;
        color: #0d6efd;
        background: #eef4ff;
        font-size: 1.2rem;
    }

    #retentionManagerApproval .retention-manager-eyebrow,
    #retentionManagerDetailsModal .retention-detail-eyebrow {
        display: block;
        margin-bottom: 3px;
        color: var(--retention-blue);
        font-size: .68rem;
        font-weight: 800;
        letter-spacing: .08em;
        text-transform: uppercase;
    }

    #retentionManagerApproval h1 {
        margin: 0;
        color: var(--retention-ink);
        font-size: 1.35rem;
        font-weight: 750;
    }

    #retentionManagerApproval .retention-manager-subtitle {
        margin: 4px 0 0;
        color: var(--retention-muted);
        font-size: .86rem;
    }

    #retentionManagerApproval .retention-manager-controls {
        display: flex;
        align-items: end;
        justify-content: space-between;
        gap: 16px;
        padding: 18px 26px;
        background: #fff;
    }

    #retentionManagerApproval .retention-manager-filter {
        width: min(280px, 100%);
    }

    #retentionManagerApproval .retention-manager-filter label {
        display: block;
        margin-bottom: 6px;
        color: #475569;
        font-size: .75rem;
        font-weight: 700;
    }

    #retentionManagerApproval .retention-manager-filter .form-select {
        min-height: 42px;
        border-color: #dbe3ed;
        border-radius: 10px;
    }

    #retentionManagerApproval .retention-manager-filter .select2-container {
        width: 100% !important;
    }

    #retentionManagerApproval .retention-manager-filter .select2-container--default .select2-selection--single {
        height: 42px;
        border-color: #dbe3ed;
        border-radius: 10px;
    }

    #retentionManagerApproval .retention-manager-filter .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 40px;
        padding-left: 12px;
    }

    #retentionManagerApproval .retention-manager-filter .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 40px;
        right: 6px;
    }

    #retentionManagerApproval .retention-manager-control-note {
        color: var(--retention-muted);
        font-size: .8rem;
    }

    #retentionManagerApproval .retention-manager-table-wrap {
        margin: 0 18px 18px;
        padding: 4px 14px 12px;
        border: 1px solid #e5ebf2;
        border-radius: 15px;
        background: #fbfdff;
    }

    #retentionManagerApproval .dataTables_wrapper {
        color: var(--retention-muted);
        font-size: .82rem;
    }

    #retentionManagerApproval .dataTables_wrapper .dataTables_length,
    #retentionManagerApproval .dataTables_wrapper .dataTables_filter {
        margin: 12px 0;
    }

    #retentionManagerApproval .dataTables_wrapper .dataTables_filter input,
    #retentionManagerApproval .dataTables_wrapper .dataTables_length select {
        min-height: 36px;
        border: 1px solid #dbe3ed;
        border-radius: 9px;
        background: #fff;
    }

    #retentionManagerApproval .dataTables_wrapper .dataTables_filter input {
        margin-left: 7px;
        padding: 6px 10px;
    }

    #retentionManagerApproval .table {
        margin-bottom: 0;
    }

    #retentionManagerApproval .table thead th {
        padding: 13px 12px;
        border-bottom: 1px solid #dce5ef;
        color: #52647b;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .04em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    #retentionManagerApproval .table tbody td {
        padding: 15px 12px;
        border-color: #edf1f5;
        color: #344054;
        vertical-align: middle;
    }

    #retentionManagerApproval .table tbody tr:hover {
        background: #f7faff;
    }

    #retentionManagerApproval .table tbody td:last-child,
    #retentionManagerApproval .table thead th:last-child {
        text-align: right;
    }

    #retentionManagerApproval .table .btn {
        border-radius: .375rem;
        font-weight: 400;
    }

    #retentionManagerApproval .badge,
    #retentionManagerDetailsModal .badge {
        border-radius: 999px;
        padding: .35em .65em;
        font-weight: 700;
    }

    #retentionManagerDetailsModal .retention-manager-details-dialog {
        max-width: 1040px;
    }

    #retentionManagerDetailsModal .modal-content,
    #retentionManagerRejectModal .modal-content {
        overflow: hidden;
        border: 0;
        border-radius: 20px;
        box-shadow: 0 24px 70px rgba(15, 23, 42, .22);
    }

    #retentionManagerDetailsModal .modal-header,
    #retentionManagerRejectModal .modal-header {
        padding: 22px 26px;
        border-bottom: 1px solid #e6ebf2;
        background: #fff;
    }

    #retentionManagerDetailsModal .retention-modal-title {
        display: flex;
        align-items: center;
        gap: 14px;
    }

    #retentionManagerDetailsModal .modal-title,
    #retentionManagerRejectModal .modal-title {
        color: var(--retention-ink);
        font-size: 1.3rem;
        font-weight: 600;
    }

    #retentionManagerDetailsModal .modal-header small {
        display: block;
        margin-top: 3px;
        color: var(--retention-muted);
        font-size: .88rem;
    }

    #retentionManagerDetailsModal .modal-body {
        padding: 22px 26px 26px;
        background: #f5f8fc;
    }

    #retentionManagerDetailsModal .retention-detail-overview {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        margin-bottom: 16px;
        padding: 18px 20px;
        border: 1px solid #dce7f5;
        border-radius: 16px;
        background: #eef5ff;
    }

    #retentionManagerDetailsModal .retention-detail-person {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    #retentionManagerDetailsModal .retention-detail-person-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 42px;
        height: 42px;
        flex: 0 0 auto;
        border-radius: 12px;
        color: #0d6efd;
        background: #fff;
        font-size: 1.1rem;
    }

    #retentionManagerDetailsModal .retention-detail-person-name {
        overflow: hidden;
        color: var(--retention-ink);
        font-size: 1.1rem;
        font-weight: 750;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    #retentionManagerDetailsModal .retention-detail-person-meta,
    #retentionManagerDetailsModal .retention-detail-reference {
        margin-top: 3px;
        color: var(--retention-muted);
        font-size: .82rem;
    }

    #retentionManagerDetailsModal .retention-detail-amount {
        text-align: right;
    }

    #retentionManagerDetailsModal .retention-detail-amount span,
    #retentionManagerDetailsModal .retention-detail-label {
        color: var(--retention-muted);
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .05em;
        text-transform: uppercase;
    }

    #retentionManagerDetailsModal .retention-detail-amount strong {
        display: block;
        margin-top: 3px;
        color: var(--retention-ink);
        font-size: 1.35rem;
    }

    #retentionManagerDetailsModal .retention-detail-panels {
        display: grid;
        grid-template-columns: minmax(0, 1.2fr) minmax(0, .8fr);
        gap: 16px;
    }

    #retentionManagerDetailsModal .retention-detail-card {
        overflow: hidden;
        border: 1px solid #e1e8f0;
        border-radius: 16px;
        background: #fff;
    }

    #retentionManagerDetailsModal .retention-detail-card--wide {
        grid-column: 1 / -1;
    }

    #retentionManagerDetailsModal .retention-detail-card-header {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 16px 18px;
        border-bottom: 1px solid #edf1f5;
        background: #fff;
    }

    #retentionManagerDetailsModal .retention-detail-card-header i {
        color: var(--retention-blue);
        font-size: 1.1rem;
    }

    #retentionManagerDetailsModal .retention-detail-card-header h6 {
        margin: 0;
        color: var(--retention-ink);
        font-size: 1rem;
        font-weight: 700;
    }

    #retentionManagerDetailsModal .retention-detail-card-header p {
        margin: 3px 0 0;
        color: var(--retention-muted);
        font-size: .8rem;
    }

    #retentionManagerDetailsModal .retention-detail-card-body {
        padding: 18px;
    }

    #retentionManagerDetailsModal .retention-detail-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px 24px;
    }

    #retentionManagerDetailsModal .retention-detail-item span {
        display: block;
        margin-bottom: 4px;
        color: var(--retention-muted);
        font-size: .76rem;
    }

    #retentionManagerDetailsModal .retention-detail-label {
        color: var(--retention-muted);
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .05em;
        text-transform: uppercase;
    }

    #retentionManagerDetailsModal .retention-detail-value {
        margin-top: 5px;
        color: #27364d;
        font-size: .96rem;
        font-weight: 600;
        line-height: 1.4;
    }

    #retentionManagerDetailsModal .retention-detail-note {
        margin-top: 16px;
        padding: 12px 14px;
        border: 1px solid #e1e8f0;
        border-radius: 12px;
        color: #475467;
        background: #f8fafc;
        font-size: .88rem;
        line-height: 1.45;
    }

    #retentionManagerDetailsModal .retention-detail-note strong {
        color: #27364d;
    }

    #retentionManagerDetailsModal .retention-detail-approval-list {
        display: grid;
        gap: 16px;
    }

    #retentionManagerDetailsModal .retention-detail-approval-item {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 14px;
    }

    #retentionManagerDetailsModal .retention-detail-approval-item .retention-detail-value {
        text-align: right;
    }

    #retentionManagerDetailsModal .retention-detail-item strong {
        display: block;
        color: #344054;
        font-size: .93rem;
        font-weight: 700;
    }

    #retentionManagerDetailsModal .retention-detail-value .badge,
    #retentionManagerDetailsModal .retention-detail-item .badge {
        display: inline-flex;
        width: auto;
        align-items: center;
        padding: 5px 10px;
        font-size: .78rem;
        line-height: 1.2;
    }

    #retentionManagerDetailsModal .retention-detail-purpose {
        margin: 0;
        color: #475467;
        font-size: .92rem;
        line-height: 1.6;
        white-space: pre-wrap;
    }

    #retentionManagerDetailsModal .modal-footer,
    #retentionManagerRejectModal .modal-footer {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        padding: 16px 26px;
        border-top: 1px solid #e6ebf2;
        background: #fff;
    }

    #retentionManagerDetailsModal .modal-footer .btn,
    #retentionManagerRejectModal .modal-footer .btn {
        border-radius: .375rem;
        font-weight: 400;
    }

    @media (max-width: 768px) {
        #retentionManagerApproval {
            padding: 14px 8px 22px;
        }

        #retentionManagerApproval .retention-manager-header,
        #retentionManagerApproval .retention-manager-controls,
        #retentionManagerDetailsModal .retention-detail-overview {
            align-items: flex-start;
            flex-direction: column;
        }

        #retentionManagerApproval .retention-manager-filter {
            width: 100%;
        }

        #retentionManagerApproval .retention-manager-table-wrap {
            margin: 0 8px 8px;
            padding: 4px 8px 10px;
        }

        #retentionManagerDetailsModal .modal-body,
        #retentionManagerDetailsModal .modal-header,
        #retentionManagerDetailsModal .modal-footer {
            padding-right: 16px;
            padding-left: 16px;
        }

        #retentionManagerDetailsModal .retention-detail-panels,
        #retentionManagerDetailsModal .retention-detail-grid {
            grid-template-columns: 1fr;
        }

        #retentionManagerDetailsModal .retention-detail-card--wide {
            grid-column: auto;
        }

        #retentionManagerDetailsModal .retention-detail-amount {
            text-align: left;
        }

        #retentionManagerDetailsModal .retention-detail-approval-item {
            flex-direction: column;
            gap: 3px;
        }

        #retentionManagerDetailsModal .retention-detail-approval-item .retention-detail-value {
            text-align: left;
        }

        #retentionManagerDetailsModal .modal-footer {
            flex-wrap: wrap;
        }
    }

    /* Keep the approval list on the same standard page shell as the other employee pages. */
    #retentionManagerApproval {
        padding: 0;
    }

    #retentionManagerApproval .retention-manager-filters {
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 14px;
        padding: 14px;
    }

    #retentionManagerApproval .table-search {
        width: min(280px, 100%);
    }

    @media (min-width: 769px) {
        #retentionManagerApproval > .card > .card-header {
            flex-wrap: nowrap !important;
        }

        #retentionManagerApproval .table-search {
            flex: 0 0 280px;
        }
    }

    #retentionManagerApproval #retentionManagerTable thead th,
    #retentionManagerApproval #retentionManagerStopTable thead th {
        white-space: nowrap;
    }

    #retentionManagerApproval .table thead th {
        padding: .5rem .6rem;
        background: #f8fafc;
        color: #212529;
        font-size: .875rem;
        font-weight: 700;
        letter-spacing: normal;
        text-transform: uppercase;
    }

    #retentionManagerApproval .table tbody td {
        padding: .5rem .6rem;
        color: #212529;
        font-size: 1rem;
    }

    #retentionManagerApproval .dataTables_wrapper {
        color: inherit;
        font-size: 1rem;
    }

    #retentionManagerApproval .dt-bottom {
        align-items: center;
        border-top: 1px solid rgba(15, 23, 42, .12);
        display: flex;
        gap: 1rem;
        justify-content: space-between;
        margin-top: 0 !important;
        padding: 14px 12px 0;
    }

    #retentionManagerApproval .dt-bottom .dataTables_length,
    #retentionManagerApproval .dt-bottom .dataTables_info,
    #retentionManagerApproval .dt-bottom .dataTables_paginate {
        margin: 0;
    }

    #retentionManagerApproval .retention-manager-tabs {
        border-bottom-color: #dee2e6;
    }

    #retentionManagerApproval .retention-manager-tabs .nav-link {
        color: #0d6efd;
    }

    #retentionManagerApproval .retention-manager-tabs .nav-link.active {
        color: #212529;
    }

    #retentionManagerApproval .retention-manager-notification-dot {
        background: #dc3545;
        border-radius: 50%;
        display: inline-block;
        height: 8px;
        margin-left: 6px;
        vertical-align: middle;
        width: 8px;
    }

    @media (max-width: 768px) {
        #retentionManagerApproval .dt-bottom {
            align-items: flex-start;
            flex-direction: column;
        }

        #retentionManagerApproval .table-search {
            width: 100%;
        }

    }

    /* Keep each approval table independently scrollable while its footer stays visible. */
    #retentionManagerApproval {
        display: flex;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
    }

    #retentionManagerApproval > .card {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
    }

    #retentionManagerApproval > .card > .card-body {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
    }

    #retentionManagerApproval .retention-manager-filters,
    #retentionManagerApproval .retention-manager-tabs {
        flex: 0 0 auto;
    }

    #retentionManagerApproval .retention-manager-tabs {
        margin-bottom: 14px !important;
        overflow-x: auto;
        flex-wrap: nowrap;
        white-space: nowrap;
    }

    #retentionManagerApproval .retention-manager-table-panel {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
    }

    #retentionManagerApproval .retention-manager-table-shell {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
        border: 1px solid #e5ebf2;
        border-radius: 15px;
        background: #fff;
    }

    #retentionManagerApproval .retention-manager-table-responsive {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
    }

    #retentionManagerApproval .retention-manager-table-scroll {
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

    #retentionManagerApproval .retention-manager-table-shell .dataTables_wrapper,
    #retentionManagerApproval .retention-manager-table-shell .dt-scroll {
        display: flex;
        flex-direction: column;
        width: max-content;
        min-width: 100%;
        overflow: visible;
    }

    #retentionManagerApproval .retention-manager-table-shell table {
        table-layout: auto;
        width: max-content !important;
        min-width: 1100px !important;
        margin: 0 !important;
        border-collapse: separate;
        border-spacing: 0;
    }

    #retentionManagerApproval #retentionManagerStopTable {
        min-width: 1250px !important;
    }

    #retentionManagerApproval .retention-manager-table-shell th,
    #retentionManagerApproval .retention-manager-table-shell td {
        padding: .65rem .75rem;
        vertical-align: middle;
        white-space: nowrap;
    }

    #retentionManagerApproval .retention-manager-table-shell th {
        position: sticky;
        top: 0;
        z-index: 30;
        background: #f8fafc;
        background-clip: padding-box;
        box-shadow: inset 0 -1px 0 rgba(15, 23, 42, .08);
    }

    #retentionManagerApproval .retention-manager-table-shell td {
        background: #fff;
    }

    #retentionManagerApproval .retention-manager-table-shell tbody tr:hover td {
        background: #f8fafc;
    }

    #retentionManagerApproval .retention-manager-table-shell .btn {
        min-height: 34px;
        white-space: nowrap;
    }

    #retentionManagerApproval .dt-bottom-host {
        flex: 0 0 auto;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow: hidden;
        border-top: 1px solid rgba(15, 23, 42, .08);
        background: #fff;
    }

    #retentionManagerApproval .dt-bottom-host:empty {
        display: none;
    }

    #retentionManagerApproval .dt-bottom {
        display: grid;
        grid-template-columns: max-content 1fr max-content;
        align-items: center;
        width: 100%;
        box-sizing: border-box;
        column-gap: 16px;
        row-gap: 8px;
        margin: 0 !important;
        padding: 8px 10px;
        border: 0;
    }

    #retentionManagerApproval .dt-footer__label {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        margin: 0;
        color: #374151;
        font-size: 13px;
        font-weight: 500;
        white-space: nowrap;
    }

    #retentionManagerApproval .dt-footer__select {
        width: 70px;
        min-width: 70px;
        height: 38px;
        padding: 0 30px 0 12px;
        border: 1px solid rgba(15, 23, 42, .14);
        border-radius: 8px;
        background-color: #fff;
        box-shadow: none !important;
        font-size: 14px;
        font-weight: 500;
    }

    #retentionManagerApproval .dt-footer__info {
        min-width: 0;
        color: #374151;
        font-size: 14px;
        font-weight: 500;
        text-align: center;
        white-space: nowrap;
    }

    #retentionManagerApproval .dt-footer__paginate {
        display: flex;
        align-items: center;
        justify-self: end;
        gap: 4px;
        white-space: nowrap;
    }

    #retentionManagerApproval .dt-page-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 34px;
        height: 38px;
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

    #retentionManagerApproval .dt-page-btn:hover:not(.is-disabled):not(.is-active),
    #retentionManagerApproval .dt-page-btn.is-active {
        border-color: rgba(15, 23, 42, .14);
        background: #f8fafc;
        color: #111827;
    }

    #retentionManagerApproval .dt-page-btn.is-disabled {
        cursor: not-allowed;
        opacity: .45;
    }

    /* Keep the tabs on one horizontal line without creating a vertical scrollbar. */
    #retentionManagerApproval .retention-manager-tabs {
        position: relative;
        display: flex;
        align-items: stretch;
        min-width: 0;
        padding: 0;
        margin-bottom: 14px !important;
        border-bottom: 0 !important;
        overflow-x: auto !important;
        overflow-y: hidden !important;
        flex-wrap: nowrap;
        white-space: nowrap;
        scrollbar-width: none;
        -ms-overflow-style: none;
    }

    #retentionManagerApproval .retention-manager-tabs::-webkit-scrollbar {
        display: none;
    }

    #retentionManagerApproval .retention-manager-tabs .nav-item {
        position: relative;
        z-index: 1;
        display: flex;
        flex: 0 0 auto;
    }

    #retentionManagerApproval .retention-manager-tabs .nav-link {
        display: block;
        border: 1px solid transparent;
        border-radius: .375rem .375rem 0 0;
        color: #0d6efd;
        background: transparent;
        box-shadow: none !important;
    }

    #retentionManagerApproval .retention-manager-tabs .nav-link:focus {
        outline: none !important;
        box-shadow: none !important;
    }

    #retentionManagerApproval .retention-manager-tabs .nav-link.active {
        position: relative;
        z-index: 2;
        margin-bottom: -1px;
        border-color: #dee2e6 #dee2e6 #fff !important;
        color: #212529;
        background: #fff;
    }

    #retentionManagerApproval .retention-manager-tabs::after {
        position: absolute;
        right: 0;
        bottom: 0;
        left: 0;
        z-index: 0;
        height: 1px;
        content: '';
        pointer-events: none;
        background: #dee2e6;
    }

    #retentionManagerApproval .retention-manager-tabs .nav-link.active::after {
        position: absolute;
        right: -1px;
        bottom: -2px;
        left: -1px;
        height: 2px;
        content: '';
        pointer-events: none;
        background: #fff;
    }

    /* The table owns its scrollbars; the page and tab strip do not. */
    #retentionManagerApproval .retention-manager-table-scroll {
        overflow-x: auto;
        overflow-y: auto;
    }

    #retentionManagerApproval .retention-manager-table-shell .dataTables_wrapper,
    #retentionManagerApproval .retention-manager-table-shell .dt-container,
    #retentionManagerApproval .retention-manager-table-shell .dt-scroll {
        width: max-content;
        min-width: 100%;
        max-width: none;
        overflow: visible;
    }

    /* Fill the available panel width, then overflow horizontally only when
       the viewport is narrower than the table's readable minimum width. */
    #retentionManagerApproval .retention-manager-table-shell table {
        width: 100% !important;
        min-width: 1100px !important;
        table-layout: auto;
    }

    #retentionManagerApproval #retentionManagerStopTable {
        min-width: 1250px !important;
    }

    @media (max-width: 767.98px) {
        #retentionManagerApproval > .card > .card-body {
            padding: .75rem !important;
        }

        #retentionManagerApproval .dt-bottom {
            grid-template-columns: 1fr;
        }

        #retentionManagerApproval .dt-footer__info {
            text-align: left;
        }

        #retentionManagerApproval .dt-footer__paginate {
            justify-self: start;
        }
    }
</style>
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/approval_others_pagination.css') }}?v={{ filemtime(public_path('assets/css/employee_page/approval_others_pagination.css')) }}">
@endpush

@section('content')
<div class="page-section" id="retentionManagerApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold" id="retentionManagerTitle">Retention Authorization Requests</h5>
                <small class="text-muted">Review employee-filed retention savings requests assigned to you.</small>
            </div>
            <input
                type="text"
                id="retentionManagerSearch"
                class="form-control form-control-sm table-search"
                placeholder="Search retention requests..."
                autocomplete="off"
            >
        </div>

        <div class="card-body p-3">
            <div class="retention-manager-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="retentionManagerStatus">Status</label>
                        <select class="form-select" id="retentionManagerStatus">
                            <option value="pending">Pending</option>
                            <option value="all">All Status</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Disapproved</option>
                        </select>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs retention-manager-tabs mb-3" role="tablist">
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link active" id="retentionManagerRequestsTab" role="tab" aria-selected="true">
                        Retention Requests
                        <span class="retention-manager-notification-dot d-none" id="retentionManagerRequestsDot" aria-hidden="true"></span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link" id="retentionManagerStopTab" role="tab" aria-selected="false">
                        Stop Requests
                        <span class="retention-manager-notification-dot d-none" id="retentionManagerStopDot" aria-hidden="true"></span>
                    </button>
                </li>
            </ul>

            <div class="retention-manager-table-panel" id="retentionManagerMainTableView">
                <div class="retention-manager-table-shell">
                    <div class="retention-manager-table-responsive">
                        <div class="retention-manager-table-scroll">
                            <table class="table table-hover align-middle mb-0 w-100" id="retentionManagerTable">
                                <thead class="table-light text-uppercase small">
                                    <tr>
                                        <th width="220">Reference</th>
                                        <th width="220">Employee</th>
                                        <th width="160">Amount</th>
                                        <th width="160">Type</th>
                                        <th>Duration</th>
                                        <th width="140">Status</th>
                                        <th width="130" class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="dt-bottom-host" data-table-host="retentionManagerTable" data-page-window="adjacent"></div>
                </div>
            </div>

            <div class="d-none retention-manager-table-panel" id="retentionManagerStopView">
                <div class="retention-manager-table-shell">
                    <div class="retention-manager-table-responsive">
                        <div class="retention-manager-table-scroll">
                            <table class="table table-hover align-middle mb-0 w-100" id="retentionManagerStopTable">
                                <thead class="table-light text-uppercase small">
                                    <tr>
                                        <th width="180">Reference</th>
                                        <th width="220">Employee</th>
                                        <th width="180">Retention</th>
                                        <th width="140">Amount</th>
                                        <th>Reason</th>
                                        <th width="180">Requested</th>
                                        <th width="140">Status</th>
                                        <th width="180" class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="dt-bottom-host" data-table-host="retentionManagerStopTable" data-page-window="adjacent"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionManagerDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable retention-manager-details-dialog">
        <div class="modal-content border-0">
            <div class="modal-header">
                <div class="retention-modal-title">
                    <span class="retention-modal-icon"><i class="bi bi-file-earmark-text"></i></span>
                    <div>
                        <h5 class="modal-title fw-semibold mb-0">Retention Request Details</h5>
                        <small>Review the request information before taking action.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="retentionManagerDetailsBody"></div>
            <div class="modal-footer approval-decision-footer" id="retentionManagerDetailsFooter"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="retentionManagerRejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="retentionManagerRejectForm">
            <div class="modal-header"><h5 class="modal-title fw-semibold mb-0">Disapprove Retention Request</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <input type="hidden" id="retentionManagerRejectId">
                <label class="form-label" for="retentionManagerRejectReason">Disapproval Reason</label>
                <textarea class="form-control" id="retentionManagerRejectReason" rows="4" required></textarea>
            </div>
            <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Close</button><button class="btn btn-danger" type="submit">Disapprove</button></div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.retentionManagerApprovalConfig = {
    routes: {
        list: @json(route('employee_page.approval.retention_requests.list')),
        show: @json(route('employee_page.approval.retention_requests.show', ['id' => '__ID__'])),
        approve: @json(route('employee_page.approval.retention_requests.approve', ['id' => '__ID__'])),
        reject: @json(route('employee_page.approval.retention_requests.reject', ['id' => '__ID__']))
        ,stopList: @json(route('employee_page.approval.retention_requests.stop_requests.list'))
        ,stopApprove: @json(route('employee_page.approval.retention_requests.stop_requests.approve',['id'=>'__ID__']))
        ,stopReject: @json(route('employee_page.approval.retention_requests.stop_requests.reject',['id'=>'__ID__']))
    },
    permissions: {
        approve: @json(auth()->user()?->can('operations manager retention approvals approve') ?? false),
        reject: @json(auth()->user()?->can('operations manager retention approvals reject') ?? false)
    },
    csrfToken: @json(csrf_token())
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/employee_page/approval/retention_requests/retention_requests.js') }}?v={{ filemtime(public_path('js/employee_page/approval/retention_requests/retention_requests.js')) }}"></script>
@endpush
