@extends('layouts.app')

@section('title', 'Payables')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing-list-pages.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing-list-pages.css')) }}">
<style>
    #payablesSearch{
        width:280px !important;
    }

    .payables-summary-card{
        border:1px solid rgba(15,23,42,.08);
        border-radius:14px;
        background:linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
        box-shadow:0 10px 26px rgba(15,23,42,.08);
        overflow:hidden;
    }

    .payables-summary-card .card-body{
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:10px;
        padding:10px 12px;
    }

    .payables-summary-label{
        display:block;
        color:#64748b;
        font-size:.7rem;
        font-weight:700;
        letter-spacing:.04em;
        text-transform:uppercase;
        margin-bottom:3px;
    }

    .payables-summary-value{
        margin:0;
        font-size:1.05rem;
        font-weight:800;
        color:#0f172a;
        line-height:1.1;
    }

    .payables-summary-icon{
        width:32px;
        height:32px;
        border-radius:10px;
        display:grid;
        place-items:center;
        font-size:.85rem;
        color:#1d4ed8;
        background:rgba(37,99,235,.12);
        flex:0 0 auto;
    }

    .payables-summary-card.is-loan .payables-summary-icon{
        color:#7c3aed;
        background:rgba(124,58,237,.12);
    }

    .payables-summary-card.is-cash .payables-summary-icon{
        color:#0f766e;
        background:rgba(13,148,136,.12);
    }

    .payables-summary-card.is-total .payables-summary-icon{
        color:#c2410c;
        background:rgba(249,115,22,.12);
    }

    .payables-summary-card.is-paid .payables-summary-icon{
        color:#15803d;
        background:rgba(34,197,94,.12);
    }

    .payables-summary-card.is-balance .payables-summary-icon{
        color:#be123c;
        background:rgba(244,63,94,.12);
    }

    #payablesTable{
        width:100% !important;
        margin:0 !important;
    }

    #payablesTable th,
    #payablesTable td{
        white-space:nowrap;
        vertical-align:middle;
        font-size:.92rem;
    }

    #payablesTable tbody td:nth-child(2){
        white-space:normal;
        min-width:220px;
    }

    #payablesTable tbody td:nth-child(8),
    #payablesTable tbody td:nth-child(9){
        text-align:center;
    }

    .payable-detail-stat{
        border:1px solid rgba(15,23,42,.08);
        border-radius:14px;
        background:linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
        padding:14px 16px;
        height:100%;
    }

    .payable-detail-stat .label{
        color:#64748b;
        font-size:.78rem;
        font-weight:700;
        text-transform:uppercase;
        letter-spacing:.04em;
        margin-bottom:6px;
    }

    .payable-detail-stat .value{
        font-size:1.05rem;
        font-weight:800;
        color:#0f172a;
    }

    .payable-detail-table{
        border:1px solid rgba(15,23,42,.08);
        border-radius:14px;
        background:#fff;
        padding:14px;
        margin-top:16px;
    }

    .payable-detail-table h6{
        margin-bottom:12px;
    }

    .payables-overview-header {
        display:flex;
        align-items:flex-end;
        justify-content:space-between;
        gap:16px;
        margin:0 0 10px;
    }

    .payables-overview-header h6 {
        margin:0;
        color:#172338;
        font-size:1rem;
        font-weight:700;
    }

    .payables-overview-header small {
        color:#667085;
    }

    .payables-page-header {
        padding:18px 20px 16px;
        border:1px solid rgba(15,23,42,.08);
        border-radius:16px;
        background:#fff;
        box-shadow:0 8px 24px rgba(15,23,42,.06);
    }

    .payables-page-header h5 {
        margin:0;
        color:#172338;
        font-size:1.3rem;
        font-weight:700;
    }

    .payables-page-header p {
        margin:4px 0 0;
        color:#667085;
    }

    .payables-summary-grid {
        margin-top:14px;
    }

    .payables-summary-grid .payables-summary-card {
        height:100%;
    }

    #payableDetailsModal .modal-dialog,
    #payableAdditionalDeductionModal .modal-dialog,
    #payableCompanyLoanAdditionalModal .modal-dialog {
        max-width:1120px;
    }

    #payableDetailsModal .modal-content,
    #payableAdditionalDeductionModal .modal-content,
    #payableCompanyLoanAdditionalModal .modal-content {
        border-radius:18px;
    }

    #payableDetailsModal .modal-footer,
    #payableAdditionalDeductionModal .modal-footer,
    #payableCompanyLoanAdditionalModal .modal-footer {
        justify-content:flex-end;
        gap:8px;
    }

    @media (max-width: 575.98px){
        #payablesSearch{
            width:100%;
        }

        .payables-page-header {
            padding:14px !important;
        }

    }
    /* Retention-style payables layout. */
    #employeePayablesPage {
        display: flex;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
    }

    #employeePayablesPage > .card {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
        border: 0 !important;
        border-radius: .75rem !important;
        background: #fff;
        box-shadow: 0 2px 6px rgba(0, 0, 0, .05) !important;
    }

    #employeePayablesPage > .card > .card-body {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
        padding: 1rem !important;
        background: #fff;
    }

    #employeePayablesPage .payables-page-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        min-height: unset;
        padding: 14px 20px !important;
        border: 0;
        border-bottom: 1px solid #e5eaf0 !important;
        border-radius: 0;
        background: #fff;
        box-shadow: none;
    }

    #employeePayablesPage .payables-page-header h5 {
        color: #172338;
        font-size: 1.35rem;
    }

    #employeePayablesPage .payables-summary-grid {
        margin-top: 14px;
    }

    #employeePayablesPage .payables-summary-card {
        position: relative;
        isolation: isolate;
        min-height: 122px;
        overflow: hidden;
        border: 0;
        border-radius: 18px;
        color: #fff;
        background: linear-gradient(135deg, #3730a3 0%, #9333ea 100%);
        box-shadow: 0 12px 24px rgba(55, 48, 163, .2);
        transition: transform .2s ease, box-shadow .2s ease;
    }

    #employeePayablesPage .payables-summary-card::before,
    #employeePayablesPage .payables-summary-card::after {
        position: absolute;
        z-index: 0;
        content: '';
        pointer-events: none;
    }

    #employeePayablesPage .payables-summary-card::before {
        right: -32px;
        bottom: -66px;
        width: 190px;
        height: 190px;
        border: 28px solid rgba(255, 255, 255, .1);
        border-radius: 50%;
    }

    #employeePayablesPage .payables-summary-card::after {
        top: -62px;
        right: 24px;
        width: 112px;
        height: 112px;
        border-radius: 34px;
        background: rgba(255, 255, 255, .08);
        transform: rotate(30deg);
    }

    #employeePayablesPage .payables-summary-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 16px 30px rgba(15, 23, 42, .2);
    }

    #employeePayablesPage .payables-summary-card .card-body {
        position: relative;
        z-index: 1;
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        min-height: 122px;
        padding: 18px;
    }

    #employeePayablesPage .payables-summary-label {
        max-width: 78%;
        margin-bottom: 8px;
        color: rgba(255, 255, 255, .78);
        font-size: .72rem;
        font-weight: 700;
        letter-spacing: .06em;
    }

    #employeePayablesPage .payables-summary-value {
        color: #fff;
        font-size: 1.45rem;
    }

    #employeePayablesPage .payables-summary-icon {
        position: absolute;
        right: 16px;
        bottom: 14px;
        display: grid;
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

    #employeePayablesPage .payables-summary-card.is-cash { background: linear-gradient(135deg, #047857 0%, #14b8a6 100%); box-shadow: 0 12px 24px rgba(4, 120, 87, .2); }
    #employeePayablesPage .payables-summary-card.is-total { background: linear-gradient(135deg, #0f766e 0%, #0ea5e9 100%); box-shadow: 0 12px 24px rgba(14, 116, 144, .2); }
    #employeePayablesPage .payables-summary-card.is-paid { background: linear-gradient(135deg, #047857 0%, #22c55e 100%); box-shadow: 0 12px 24px rgba(21, 128, 61, .2); }
    #employeePayablesPage .payables-summary-card.is-balance { background: linear-gradient(135deg, #db2777 0%, #fb7185 100%); box-shadow: 0 12px 24px rgba(190, 24, 93, .2); }

    #employeePayablesPage .payables-table-card {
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

    #employeePayablesPage .payables-table-responsive {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
    }

    #employeePayablesPage .payables-table-scroll {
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

    #employeePayablesPage .payables-table-card .dataTables_wrapper,
    #employeePayablesPage .payables-table-card .dt-container,
    #employeePayablesPage .payables-table-card .dt-scroll {
        display: block;
        width: max-content;
        min-width: 100%;
        overflow: visible;
    }

    #employeePayablesPage .payables-table-card .dataTables_wrapper,
    #employeePayablesPage .payables-table-card .dt-container {
        display: flex;
        flex-direction: column;
    }

    #employeePayablesPage #payablesTable {
        min-width: 1200px;
        table-layout: auto;
        border-collapse: separate;
        border-spacing: 0;
        width: 100% !important;
        margin: 0 !important;
    }

    #employeePayablesPage .payables-table-scroll table.dataTable th,
    #employeePayablesPage .payables-table-scroll table.dataTable td {
        white-space: nowrap;
        vertical-align: middle;
    }

    #employeePayablesPage .payables-table-scroll thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        background: #f8f9fa;
    }

    #employeePayablesPage .payables-table-footer {
        display: flex;
        flex: 0 0 auto;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        width: 100%;
        box-sizing: border-box;
        min-height: 58px;
        padding: .75rem;
        border-top: 1px solid rgba(15, 23, 42, .12);
    }

    #employeePayablesPage .payables-table-footer-length { min-width: 210px; }
    #employeePayablesPage .payables-table-footer-length label,
    #employeePayablesPage .payables-table-footer-length span { white-space: nowrap; }
    #employeePayablesPage .payables-table-footer-length select {
        width: 70px;
        min-width: 70px;
        height: 38px;
        padding: .375rem 1.75rem .375rem .75rem;
        font-size: .95rem;
    }
    #employeePayablesPage .payables-table-footer-info {
        flex: 1;
        color: #374151;
        text-align: center;
        white-space: nowrap;
    }
    #employeePayablesPage .payables-table-footer-pagination {
        display: flex;
        align-items: center;
        gap: .25rem;
        margin-left: auto;
        white-space: nowrap;
    }
    #employeePayablesPage .payables-table-footer-pagination button {
        min-width: 34px;
        height: 36px;
        padding: .25rem .6rem;
        border: 1px solid transparent;
        border-radius: .375rem;
        background: transparent;
        color: #64748b;
    }
    #employeePayablesPage .payables-table-footer-pagination button:hover:not(:disabled),
    #employeePayablesPage .payables-table-footer-pagination button.active {
        border-color: #dbe3ec;
        background: #f8fafc;
        color: #1e293b;
    }
    #employeePayablesPage .payables-table-footer-pagination button:disabled {
        cursor: not-allowed;
        opacity: .45;
    }
    #employeePayablesPage .dataTables_wrapper .dataTables_empty {
        padding: 1.25rem;
    }

    #employeePayablesPage #payablesTable th,
    #employeePayablesPage #payablesTable td {
        padding: 10px 12px;
        white-space: nowrap;
        vertical-align: middle;
    }

    #employeePayablesPage #payablesTable thead th {
        border-bottom: 1px solid #d7e0e9;
        background: #f8fafc;
        color: #172338;
        font-size: .70rem;
        font-weight: 800;
        letter-spacing: .025em;
    }

    #employeePayablesPage #payablesTable tbody td {
        border-bottom: 1px solid #edf0f4;
        color: #344054;
        font-size: .82rem;
    }

    #employeePayablesPage #payablesTable tbody tr:hover td { background: #f8fbff; }
    #employeePayablesPage #payablesTable tbody td:nth-child(2) { min-width: 220px; white-space: normal; }

    #employeePayablesPage .retention-table-actions {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        gap: .35rem;
        white-space: nowrap;
    }

    #employeePayablesPage .retention-table-action-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        padding: 0;
        border-radius: .4rem;
    }

    #payableDetailsModal .modal-dialog { max-width: 1320px; }
    #payableDetailsModal .modal-content,
    #payableAdditionalDeductionModal .modal-content,
    #payableCompanyLoanAdditionalModal .modal-content { overflow: hidden; border: 0; border-radius: 18px; }
    #payableDetailsModal .modal-header,
    #payableAdditionalDeductionModal .modal-header,
    #payableCompanyLoanAdditionalModal .modal-header { min-height: 82px; padding: 20px 26px; border-bottom: 1px solid #e5eaf0; background: #fff; }
    #payableDetailsModal .modal-body,
    #payableAdditionalDeductionModal .modal-body,
    #payableCompanyLoanAdditionalModal .modal-body { padding: 20px 24px 24px; background: #f3f6fa; }
    #payableDetailsModal .modal-footer,
    #payableAdditionalDeductionModal .modal-footer,
    #payableCompanyLoanAdditionalModal .modal-footer { min-height: 72px; padding: 14px 26px; border-top: 1px solid #e5eaf0; background: #fff; }

    #payableDetailsModal .payable-detail-hero {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        margin-bottom: 16px;
        padding: 18px 22px;
        border: 1px solid #dbe8f8;
        border-radius: 16px;
        background: linear-gradient(135deg, #edf5ff 0%, #fff 72%);
    }

    #payableDetailsModal .payable-detail-hero-main { display: flex; align-items: center; gap: 14px; min-width: 0; }
    #payableDetailsModal .payable-detail-hero-icon,
    #payableAdditionalDeductionModal .filing-modal-title-icon,
    #payableCompanyLoanAdditionalModal .filing-modal-title-icon { display: inline-flex; flex: 0 0 auto; align-items: center; justify-content: center; width: 48px; height: 48px; border-radius: 14px; color: #1769ff; background: #eaf2ff; font-size: 1.25rem; }
    #payableDetailsModal .payable-detail-eyebrow { margin-bottom: 4px; color: #55708f; font-size: .74rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
    #payableDetailsModal .payable-detail-hero h4 { margin: 0 0 2px; color: #172033; font-size: 1.18rem; font-weight: 750; }
    #payableDetailsModal .payable-detail-hero p { margin: 0; color: #64748b; }
    #payableDetailsModal .payable-detail-hero-amount { flex: 0 0 auto; text-align: right; }
    #payableDetailsModal .payable-detail-hero-amount span { display: block; color: #55708f; font-size: .74rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
    #payableDetailsModal .payable-detail-hero-amount strong { display: block; margin-top: 5px; color: #172033; font-size: 1.45rem; }
    #payableDetailsModal .payable-detail-panels { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(300px, .8fr); gap: 18px; align-items: stretch; }
    #payableDetailsModal .payable-detail-panel { overflow: hidden; border: 1px solid #e2e8f0; border-radius: 14px; background: #fff; }
    #payableDetailsModal .payable-detail-panel-header { display: flex; align-items: center; gap: 11px; padding: 16px 20px; border-bottom: 1px solid #e2e8f0; background: #fbfdff; }
    #payableDetailsModal .payable-detail-panel-icon { display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; border-radius: 9px; color: #1769ff; background: #eaf2ff; }
    #payableDetailsModal .payable-detail-panel-header h6 { margin: 0; color: #172033; font-size: 1rem; font-weight: 700; }
    #payableDetailsModal .payable-detail-panel-header p { margin: 2px 0 0; color: #64748b; font-size: .82rem; }
    #payableDetailsModal .payable-detail-panel-body { padding: 20px; }
    #payableDetailsModal .payable-detail-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px 24px; }
    #payableDetailsModal .payable-detail-label { margin-bottom: 5px; color: #64748b; font-size: .76rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
    #payableDetailsModal .payable-detail-text { min-height: 22px; color: #172033; font-size: .98rem; font-weight: 600; }
    #payableDetailsModal .payable-detail-value--amount .payable-detail-text { color: #1769ff; font-size: 1.05rem; }
    #payableDetailsModal .payable-detail-frequency { margin-top: 18px; color: #64748b; font-size: .86rem; }
    #payableDetailsModal .payable-detail-frequency strong { color: #344054; }
    #payableDetailsModal .payable-detail-note { margin: 16px 0; padding: 12px 14px; border: 1px solid #cfe0ff; border-radius: 12px; color: #46639a; background: #eef5ff; }
    #payableDetailsModal .payable-detail-note i { margin-right: 6px; }
    #payableDetailsModal .payable-detail-table { overflow: hidden; margin-top: 16px; padding: 0; border: 1px solid #e2e8f0; border-radius: 14px; background: #fff; }
    #payableDetailsModal .payable-detail-table-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 15px 18px; border-bottom: 1px solid #e2e8f0; background: #fbfdff; }
    #payableDetailsModal .payable-detail-table-heading h6 { margin: 0; color: #172033; font-weight: 700; }
    #payableDetailsModal .payable-detail-table-heading i { color: #1769ff; }
    #payableDetailsModal .payable-detail-table .table-responsive { margin: 0; border: 0; border-radius: 0; }
    #payableDetailsModal .payable-detail-table table { min-width: 760px; margin: 0; }
    #payableDetailsModal .payable-detail-table th { background: #f8fafc; color: #475569; font-size: .72rem; letter-spacing: .04em; text-transform: uppercase; white-space: nowrap; }
    #payableDetailsModal .payable-detail-table td,
    #payableDetailsModal .payable-detail-table th { padding: 10px 11px; vertical-align: middle; border-color: #e2e8f0; }

    #payableCompanyLoanAdditionalModal .company-loan-additional-summary { margin-bottom: 20px; padding: 17px 18px; border: 1px solid #dfe7f1; border-radius: 14px; background: #fff; }
    #payableCompanyLoanAdditionalModal .company-loan-additional-metrics { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; }
    #payableCompanyLoanAdditionalModal .company-loan-additional-metric-label { color: #667085; font-size: .72rem; font-weight: 800; letter-spacing: .045em; text-transform: uppercase; }
    #payableCompanyLoanAdditionalModal .company-loan-additional-metric-value { margin-top: 5px; color: #243248; font-size: 1.04rem; font-weight: 700; }
    #payableCompanyLoanAdditionalModal .company-loan-additional-form-row { row-gap: 18px !important; }

    @media (max-width: 768px) {
        #employeePayablesPage .payables-table-footer {
            align-items: flex-start !important;
            flex-direction: column;
        }
        #employeePayablesPage .payables-table-footer-info { text-align: left; }
        #employeePayablesPage .payables-table-footer-pagination { margin-left: 0; }
    }

    @media (max-width: 991.98px) {
        #payableDetailsModal .payable-detail-panels { grid-template-columns: 1fr; }
    }

    @media (max-width: 575.98px) {
        #employeePayablesPage .payables-page-header { align-items: stretch; flex-direction: column; padding: 16px 2px; }
        #employeePayablesPage .payables-page-header #payablesSearch { width: 100% !important; }
        #payableDetailsModal .modal-header,
        #payableAdditionalDeductionModal .modal-header,
        #payableCompanyLoanAdditionalModal .modal-header { padding: 16px; }
        #payableDetailsModal .modal-body,
        #payableAdditionalDeductionModal .modal-body,
        #payableCompanyLoanAdditionalModal .modal-body { padding: 16px; }
        #payableDetailsModal .payable-detail-hero { align-items: flex-start; flex-direction: column; }
        #payableDetailsModal .payable-detail-hero-amount { text-align: left; }
        #payableDetailsModal .payable-detail-grid { grid-template-columns: 1fr; gap: 16px; }
        #payableCompanyLoanAdditionalModal .company-loan-additional-metrics { grid-template-columns: 1fr; gap: 12px; }
    }
</style>
@endpush

@section('content')
<div class="page-section" id="employeePayablesPage">
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2 payables-page-header">
            <div>
                <h5 class="mb-0 fw-semibold">Employee Payables</h5>
                <small class="text-muted">Monitor loans, cash advances, employee charges, and scheduled payroll deductions.</small>
            </div>
            <input type="text" class="form-control table-search" id="payablesSearch" placeholder="Search payables...">
        </div>
        <div class="card-body">
    <div class="row g-3 mb-3 payables-summary-grid" id="payablesSummary">
        <div class="col-12 col-sm-6 col-xl">
            <div class="card payables-summary-card is-loan">
                <div class="card-body">
                    <div>
                        <small class="payables-summary-label">Company Loans</small>
                        <h5 class="payables-summary-value" id="sumLoan">0.00</h5>
                    </div>
                    <div class="payables-summary-icon"><i class="bi bi-bank"></i></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card payables-summary-card is-cash">
                <div class="card-body">
                    <div>
                        <small class="payables-summary-label">Cash Advance</small>
                        <h5 class="payables-summary-value" id="sumCashAdvance">0.00</h5>
                    </div>
                    <div class="payables-summary-icon"><i class="bi bi-cash-stack"></i></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card payables-summary-card is-loan">
                <div class="card-body"><div><small class="payables-summary-label">Government Loan</small><h5 class="payables-summary-value" id="sumGovernmentLoan">0.00</h5></div><div class="payables-summary-icon"><i class="bi bi-building"></i></div></div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card payables-summary-card is-loan">
                <div class="card-body"><div><small class="payables-summary-label">Account Charge</small><h5 class="payables-summary-value" id="sumAccountCharge">0.00</h5></div><div class="payables-summary-icon"><i class="bi bi-receipt"></i></div></div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card payables-summary-card is-total">
                <div class="card-body">
                    <div>
                        <small class="payables-summary-label">Total Payable</small>
                        <h5 class="payables-summary-value" id="sumTotalPayable">0.00</h5>
                    </div>
                    <div class="payables-summary-icon"><i class="bi bi-wallet2"></i></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card payables-summary-card is-paid">
                <div class="card-body">
                    <div>
                        <small class="payables-summary-label">Total Paid</small>
                        <h5 class="payables-summary-value" id="sumPaid">0.00</h5>
                    </div>
                    <div class="payables-summary-icon"><i class="bi bi-check2-circle"></i></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl">
            <div class="card payables-summary-card is-balance">
                <div class="card-body">
                    <div>
                        <small class="payables-summary-label">Remaining Balance</small>
                        <h5 class="payables-summary-value" id="sumBalance">0.00</h5>
                    </div>
                    <div class="payables-summary-icon"><i class="bi bi-hourglass-split"></i></div>
                </div>
            </div>
        </div>
    </div>

            <div class="payables-table-card employee-standard-table-shell">
                <div class="payables-table-responsive">
                    <div class="payables-table-scroll">
                        <table class="table table-hover align-middle mb-0 w-100" id="payablesTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th style="width:140px;">Type</th>
                                    <th style="min-width:220px;">Deduction</th>
                                    <th style="width:130px;" class="text-end">Approved</th>
                                    <th style="width:130px;" class="text-end">Paid</th>
                                    <th style="width:130px;" class="text-end">Balance</th>
                                    <th style="width:130px;" class="text-end">Per Payroll</th>
                                    <th style="width:160px;">Next Deduction</th>
                                    <th style="width:140px;" class="text-center">Status</th>
                                    <th style="width:130px;" class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <div class="dt-bottom-host" data-table-host="payablesTable" data-page-window="adjacent"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade employee-filing-modal" id="payableDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-semibold"><i class="bi bi-receipt-cutoff me-2 text-primary"></i>Payable Details</h5>
                    <small class="text-muted">Review the deduction schedule, payment history, and audit trail.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-4" id="payableDetailsBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Close</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade employee-filing-modal" id="payableAdditionalDeductionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="payableAdditionalDeductionForm">
            <div class="modal-header">
                <div class="filing-modal-title">
                    <div class="filing-modal-title-icon"><i class="bi bi-plus-circle"></i></div>
                    <div><h5 class="modal-title fw-semibold" id="payableAdditionalModalTitle">Request Additional Recurring Deduction</h5><small id="payableAdditionalModalDescription">Submit an adjustment to a future recurring payroll deduction.</small></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                @csrf
                <input type="hidden" id="payableAdditionalId">
                <input type="hidden" id="payableAdditionalType" value="cash_advance">
                <div class="alert alert-info small" id="payableAdditionalModalAlert">The approved amount replaces the recurring addition from the selected scheduled cutoff forward.</div>
                <div class="filing-form-section">
                    <div class="filing-section-title">Adjustment details</div>
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label" for="payableAdditionalAmount">Amount</label><input type="number" min="0.01" step="0.01" name="requested_amount" id="payableAdditionalAmount" class="form-control" required></div>
                        <div class="col-md-6"><label class="form-label" id="payableAdditionalEffectiveLabel" for="payableAdditionalEffectiveCutoff">Effective cutoff</label><select name="requested_effective_cutoff" id="payableAdditionalEffectiveCutoff" class="form-select" required><option value="">Select an available cutoff</option></select></div>
                        <div class="col-12"><label class="form-label" for="payableAdditionalReason">Reason</label><textarea name="employee_reason" id="payableAdditionalReason" class="form-control" required rows="3" placeholder="Explain why this additional deduction is needed"></textarea></div>
                        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="authorization_confirmed" value="1" id="payableAdditionalAuthorization" required><label class="form-check-label" for="payableAdditionalAuthorization">I authorize this recurring salary deduction.</label></div></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Close</button><button class="btn btn-primary" type="submit"><i class="bi bi-send me-1"></i> Submit Request</button></div>
        </form>
    </div>
</div>
<div class="modal fade employee-filing-modal" id="payableCompanyLoanAdditionalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="payableCompanyLoanAdditionalForm">
            @csrf
            <input type="hidden" id="payableCompanyLoanAdditionalId">
            <div class="modal-header">
                <div class="filing-modal-title">
                    <div class="filing-modal-title-icon"><i class="bi bi-plus-circle"></i></div>
                    <div><h5 class="modal-title fw-semibold mb-1">Additional Company Loan Deduction</h5><small>Your request goes directly to HR for review.</small></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="company-loan-additional-summary">
                    <div class="company-loan-additional-metrics">
                        <div><div class="company-loan-additional-metric-label">Outstanding balance</div><div class="company-loan-additional-metric-value" id="payableCompanyLoanAdditionalBalance">PHP 0.00</div></div>
                        <div><div class="company-loan-additional-metric-label">Base deduction per payroll</div><div class="company-loan-additional-metric-value" id="payableCompanyLoanAdditionalBase">PHP 0.00</div></div>
                        <div><div class="company-loan-additional-metric-label">Current additional amount</div><div class="company-loan-additional-metric-value" id="payableCompanyLoanAdditionalCurrent">PHP 0.00</div></div>
                    </div>
                </div>
                <div class="row g-3 company-loan-additional-form-row">
                    <div class="col-md-6"><label class="form-label fw-semibold" for="payableCompanyLoanAdditionalAmount">Additional deduction per payroll</label><div class="input-group"><span class="input-group-text">PHP</span><input type="number" min="0.01" step="0.01" name="requested_amount" id="payableCompanyLoanAdditionalAmount" class="form-control" required></div></div>
                    <div class="col-md-6"><label class="form-label" for="payableCompanyLoanAdditionalPeriod">First deduction period</label><select class="form-select" id="payableCompanyLoanAdditionalPeriod" name="requested_effective_period" required><option value="">Loading available payroll periods…</option></select></div>
                    <div class="col-12"><label class="form-label fw-semibold" for="payableCompanyLoanAdditionalReason">Reason</label><textarea name="employee_reason" id="payableCompanyLoanAdditionalReason" class="form-control" required rows="4" maxlength="4000" placeholder="Explain why you are requesting an additional deduction"></textarea></div>
                    <div class="col-12"><div class="form-check p-3 border rounded-3 bg-white"><input class="form-check-input" type="checkbox" name="authorization_confirmed" value="1" id="payableCompanyLoanAdditionalAuthorization" required><label class="form-check-label" for="payableCompanyLoanAdditionalAuthorization">I authorize this additional amount to be deducted from my payroll starting in the selected period, if approved by HR.</label></div></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="payableCompanyLoanAdditionalSubmit"><i class="bi bi-send me-1"></i> Submit to HR</button></div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script>
window.pageConfig = {
    routes: {
        list: @json(route('employee_page.payables.list')),
        show: @json(route('employee_page.payables.show', ['id' => '__ID__'])),
        showLoan: @json(route('employee_page.payables.show_loan', ['id' => '__ID__'])),
        showGovernmentLoan: @json(route('employee_page.payables.show_government_loan', ['id' => '__ID__'])),
        additionalDeduction: @json(route('employee_page.payables.additional_deduction', ['id' => '__ID__'])),
        additionalDeductionCutoffs: @json(route('employee_page.payables.additional_deduction_cutoffs', ['id' => '__ID__'])),
        companyLoanAdditionalDeduction: @json(route('employee_page.filling.company_loans.additional_deduction', ['id' => '__ID__'])),
        companyLoanAdditionalDeductionCutoffs: @json(route('employee_page.filling.company_loans.additional_deduction_cutoffs', ['id' => '__ID__']))
    },
    canRequestCompanyLoanAdditionalDeduction: @json($canRequestCompanyLoanAdditionalDeduction ?? false)
};
</script>
<script src="{{ asset('js/employee_page/payables/payables.js') }}?v={{ filemtime(public_path('js/employee_page/payables/payables.js')) }}"></script>
@endpush
