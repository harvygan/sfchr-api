@extends('layouts.app')

@section('title', 'Cash Advance Management')

@push('styles')
<style>
    #adminCashAdvanceSearch{
        width:280px;
        min-width:280px;
    }

    #additionalRequestSearch{
        width:240px;
        min-width:200px;
    }

    .cash-advance-page-toolbar{
        display:flex;
        align-items:center;
        justify-content:flex-end;
        gap:.5rem;
        flex-wrap:wrap;
    }

    .cash-advance-page-toolbar .form-control{
        height:38px;
    }

    #cashAdvanceAdminPage{
        display:flex;
        flex-direction:column;
        min-width:0;
        min-height:clamp(460px, calc(100vh - 350px), 860px);
    }

    #cashAdvancePageShell .card-header{
        flex:0 0 auto;
        min-height:76px;
        padding:1rem 1.25rem;
        border-bottom:1px solid var(--bs-border-color);
    }

    #cashAdvancePageShell .card-header > div:first-child{
        min-width:0;
        flex:1 1 auto;
    }

    #cashAdvancePageShell .card-header .btn{
        min-height:38px;
        padding:0 14px;
        display:inline-flex;
        align-items:center;
        gap:6px;
        white-space:nowrap;
    }

    #cashAdvancePageTitle:focus{
        outline:none;
        box-shadow:none;
    }

    .admin-cash-advance-filters{
        display:grid;
        grid-template-columns:repeat(3, minmax(0, 260px));
        gap:.85rem 1rem;
        justify-content:start;
        background:#f8fafc;
        border:1px solid rgba(15,23,42,.08);
        border-radius:12px;
        padding:.85rem 1rem;
        margin-bottom:1rem;
    }

    .admin-cash-advance-filters .cash-advance-filter-field{
        min-width:0;
    }

    .admin-cash-advance-filters .form-select,
    .admin-cash-advance-filters .form-control{
        height:38px;
    }

    .admin-cash-advance-filters .form-label{
        display:block;
        margin-bottom:.35rem !important;
        color:#475569;
        font-size:.85rem;
        font-weight:600;
    }

    .admin-cash-advance-filters .select2-container .select2-selection--single{
        height:38px !important;
        border:1px solid #dee2e6 !important;
        border-radius:8px !important;
        display:flex !important;
        align-items:center !important;
        background:#fff !important;
    }

    .admin-cash-advance-filters .select2-container--default .select2-selection--single .select2-selection__rendered{
        line-height:36px !important;
        padding-left:12px !important;
        padding-right:32px !important;
    }

    .admin-cash-advance-filters .select2-container--default .select2-selection--single .select2-selection__arrow{
        height:36px !important;
        right:8px !important;
    }

    @media (max-width: 991.98px){
        #cashAdvancePageShell .cash-advance-page-toolbar{
            width:100%;
            justify-content:flex-end;
        }

        .admin-cash-advance-filters{
            grid-template-columns:repeat(2, minmax(0, 260px));
        }
    }

    @media (max-width: 767.98px){
        #cashAdvancePageShell .card-header{
            align-items:flex-start !important;
            flex-direction:column;
        }

        #cashAdvancePageShell .cash-advance-page-toolbar{
            width:100%;
            justify-content:flex-start;
        }

        .admin-cash-advance-filters{
            grid-template-columns:1fr;
        }
    }

    @media (max-width: 575.98px){
        #adminCashAdvanceSearch{
            width:100%;
            min-width:0;
        }
        #additionalRequestSearch{
            width:100%;
            min-width:0;
        }
        .cash-advance-page-toolbar{
            width:100%;
            justify-content:flex-start;
        }
    }

    #cashAdvanceSetupModal .modal-dialog{
        max-width:1280px;
    }

    #cashAdvanceSetupModal .modal-content{
        border-radius:18px;
        overflow:hidden;
    }

    #cashAdvanceSetupModal .modal-header{
        padding:22px 26px;
    }

    #cashAdvanceSetupModal .modal-body{
        background:#f8fafc;
        padding:20px 26px;
    }

    #cashAdvanceSetupModal .setup-modal-title,
    #cashAdvanceSetupModal .setup-card-heading{
        align-items:center;
        display:flex;
        gap:12px;
    }

    #cashAdvanceSetupModal .setup-modal-icon,
    #cashAdvanceSetupModal .setup-card-icon{
        align-items:center;
        background:#eaf2ff;
        border-radius:12px;
        color:#1769ff;
        display:inline-flex;
        flex:0 0 auto;
        height:44px;
        justify-content:center;
        width:44px;
    }

    #cashAdvanceSetupModal .setup-card-icon{
        border-radius:10px;
        height:36px;
        width:36px;
    }

    #cashAdvanceSetupModal .setup-card{
        background:#fff;
        border:1px solid rgba(15,23,42,.08);
        border-radius:14px;
        height:100%;
        overflow:hidden;
    }

    #cashAdvanceSetupModal .setup-card-header{
        background:#fbfdff;
        border-bottom:1px solid rgba(15,23,42,.08);
        padding:16px 18px;
    }

    #cashAdvanceSetupModal .setup-card-body{
        padding:18px;
    }

    #cashAdvanceSetupModal .setup-help{
        background:#f8fafc;
        border:1px solid rgba(15,23,42,.08);
        border-radius:10px;
        color:#64748b;
        font-size:.9rem;
        line-height:1.5;
        padding:12px;
    }

    #cashAdvanceSetupModal .setup-option{
        align-items:center;
        background:#f8fafc;
        border:1px solid #e2e8f0;
        border-radius:10px;
        display:flex;
        gap:8px;
        min-height:44px;
        padding:10px 12px;
    }

    #cashAdvanceSetupModal .setup-purpose-table-wrap{
        max-height:340px;
        overflow:auto;
    }

    #cashAdvanceSetupModal .setup-purpose-table-wrap thead th{
        background:#f8fafc;
        position:sticky;
        top:0;
        white-space:nowrap;
        z-index:1;
    }

    #cashAdvanceSetupModal .modal-footer{
        background:#fff;
        padding:14px 26px;
    }

    #adminCashAdvanceDetailsModal .modal-dialog{
        max-width:1240px;
    }

    #adminCashAdvanceDetailsModal .modal-content{
        border:0;
        border-radius:18px;
        overflow:hidden;
    }

    #adminCashAdvanceDetailsModal .modal-header{
        background:#fff;
        padding:22px 26px;
    }

    #adminCashAdvanceDetailsModal .modal-body{
        background:#f8fafc;
        padding:20px 26px;
    }

    #adminCashAdvanceDetailsModal .modal-footer{
        background:#fff;
        padding:14px 26px;
    }

    #adminCashAdvanceDetailsModal .details-modal-title,
    #adminCashAdvanceDetailsModal .details-section-heading{
        align-items:center;
        display:flex;
        gap:12px;
    }

    #adminCashAdvanceDetailsModal .details-modal-icon,
    #adminCashAdvanceDetailsModal .details-section-icon{
        align-items:center;
        background:#eaf2ff;
        border-radius:12px;
        color:#1769ff;
        display:inline-flex;
        flex:0 0 auto;
        height:44px;
        justify-content:center;
        width:44px;
    }

    #adminCashAdvanceDetailsModal .details-section-icon{
        border-radius:10px;
        height:36px;
        width:36px;
    }

    #adminCashAdvanceDetailsModal .details-section{
        background:#fff;
        border:1px solid rgba(15,23,42,.08);
        border-radius:14px;
        margin-bottom:16px;
        overflow:hidden;
    }

    #adminCashAdvanceDetailsModal .details-section:last-child{
        margin-bottom:0;
    }

    #adminCashAdvanceDetailsModal .details-section-header{
        background:#fbfdff;
        border-bottom:1px solid rgba(15,23,42,.08);
        padding:16px 18px;
    }

    #adminCashAdvanceDetailsModal .details-section-body{
        padding:18px;
    }

    #adminCashAdvanceDetailsModal .details-summary-grid{
        display:grid;
        gap:18px 24px;
        grid-template-columns:repeat(4,minmax(0,1fr));
    }

    #adminCashAdvanceDetailsModal .details-field--wide{
        grid-column:span 2;
    }

    #adminCashAdvanceDetailsModal .details-field-label{
        color:#64748b;
        font-size:.84rem;
        margin-bottom:4px;
    }

    #adminCashAdvanceDetailsModal .details-field-value{
        color:#172033;
        font-size:1rem;
        font-weight:600;
        min-height:24px;
    }

    #adminCashAdvanceDetailsModal .details-field-value--muted{
        color:#94a3b8;
        font-weight:500;
    }

    #adminCashAdvanceDetailsModal .details-note{
        background:#f8fafc;
        border:1px solid #e2e8f0;
        border-radius:10px;
        color:#64748b;
        font-size:.9rem;
        line-height:1.5;
        margin-top:18px;
        padding:12px 14px;
    }

    #adminCashAdvanceDetailsModal .details-table-wrap{
        max-height:360px;
        overflow:auto;
    }

    #adminCashAdvanceDetailsModal .details-table{
        margin-bottom:0;
        min-width:900px;
    }

    #adminCashAdvanceDetailsModal .details-table th{
        background:#f8fafc;
        color:#475569;
        font-size:.76rem;
        letter-spacing:.03em;
        position:sticky;
        text-transform:uppercase;
        top:0;
        white-space:nowrap;
        z-index:1;
    }

    #adminCashAdvanceDetailsModal .details-table td,
    #adminCashAdvanceDetailsModal .details-table th{
        border-color:#e2e8f0;
        padding:11px 12px;
        vertical-align:middle;
    }

    #adminCashAdvanceDetailsModal .details-empty{
        color:#94a3b8;
        padding:22px 12px;
        text-align:center;
    }

    #reviewAdditionalDeductionModal .modal-dialog{
        max-width:920px;
    }

    #reviewAdditionalDeductionModal .modal-content,
    #rejectAdditionalDeductionModal .modal-content{
        border:0;
        border-radius:18px;
        overflow:hidden;
    }

    #reviewAdditionalDeductionModal .modal-header,
    #rejectAdditionalDeductionModal .modal-header{
        background:#fff;
        padding:22px 26px;
    }

    #reviewAdditionalDeductionModal .modal-body,
    #rejectAdditionalDeductionModal .modal-body{
        background:#f3f6fa;
        padding:20px 26px 24px;
    }

    #reviewAdditionalDeductionModal .modal-footer,
    #rejectAdditionalDeductionModal .modal-footer{
        align-items:center;
        background:#fff;
        gap:8px;
        padding:14px 26px;
    }

    #approveCashAdvanceModal .cash-advance-approval-dialog{
        max-width:1120px;
    }

    #approveCashAdvanceModal .modal-content{
        border:0;
        border-radius:20px;
        overflow:hidden;
        box-shadow:0 24px 70px rgba(15,23,42,.22);
    }

    #approveCashAdvanceModal .modal-header{
        background:#fff;
        border-bottom:1px solid #e7edf4;
        padding:22px 26px;
    }

    #approveCashAdvanceModal .approval-modal-title{
        align-items:center;
        display:flex;
        gap:14px;
    }

    #approveCashAdvanceModal .approval-modal-icon,
    #approveCashAdvanceModal .approval-card-icon{
        align-items:center;
        background:#eaf2ff;
        border-radius:13px;
        color:#1769ff;
        display:inline-flex;
        flex:0 0 auto;
        height:44px;
        justify-content:center;
        width:44px;
    }

    #approveCashAdvanceModal .approval-card-icon{
        border-radius:10px;
        height:36px;
        width:36px;
    }

    #approveCashAdvanceModal .approval-modal-title small,
    #approveCashAdvanceModal .approval-card-heading small{
        color:#667085;
        display:block;
        font-size:.86rem;
        margin-top:3px;
    }

    #approveCashAdvanceModal .modal-title{
        color:#172338;
        font-size:1.3rem;
    }

    #approveCashAdvanceModal .modal-body{
        background:#f5f8fc;
        padding:22px 26px 26px;
    }

    #approveCashAdvanceModal .cash-advance-approval-summary{
        background:#eef5ff;
        border:1px solid #d8e7fb;
        border-radius:16px;
        margin-bottom:16px;
        padding:18px 20px;
    }

    #approveCashAdvanceModal .approval-summary-top{
        align-items:center;
        display:flex;
        gap:14px;
        justify-content:space-between;
    }

    #approveCashAdvanceModal .approval-summary-employee{
        align-items:center;
        display:flex;
        gap:12px;
        min-width:0;
    }

    #approveCashAdvanceModal .approval-summary-avatar{
        align-items:center;
        background:#fff;
        border-radius:12px;
        color:#1769ff;
        display:inline-flex;
        flex:0 0 auto;
        font-size:1.1rem;
        height:42px;
        justify-content:center;
        width:42px;
    }

    #approveCashAdvanceModal .approval-summary-eyebrow,
    #approveCashAdvanceModal .approval-summary-label,
    #approveCashAdvanceModal .approval-field-label{
        color:#667085;
        font-size:.72rem;
        font-weight:800;
        letter-spacing:.05em;
        text-transform:uppercase;
    }

    #approveCashAdvanceModal .approval-summary-name{
        color:#172338;
        font-size:1.08rem;
        font-weight:700;
        margin-top:2px;
    }

    #approveCashAdvanceModal .approval-summary-request-id{
        color:#667085;
        font-size:.82rem;
        margin-top:2px;
    }

    #approveCashAdvanceModal .approval-summary-amount{
        text-align:right;
    }

    #approveCashAdvanceModal .approval-summary-amount strong{
        color:#1769ff;
        display:block;
        font-size:2rem;
        font-weight:800;
        line-height:1.1;
        margin-top:4px;
    }

    #approveCashAdvanceModal .approval-summary-grid{
        border-top:1px solid rgba(23,105,255,.16);
        display:grid;
        gap:16px 22px;
        grid-template-columns:repeat(4,minmax(0,1fr));
        margin-top:16px;
        padding-top:16px;
    }

    #approveCashAdvanceModal .approval-summary-value{
        color:#27364d;
        font-size:.92rem;
        font-weight:600;
        line-height:1.4;
        margin-top:4px;
    }

    #approveCashAdvanceModal .approval-summary-value--muted{
        color:#667085;
        font-weight:500;
    }

    #approveCashAdvanceModal .cash-advance-approval-layout{
        display:grid;
        gap:16px;
        grid-template-columns:minmax(0,1fr) minmax(0,1fr);
    }

    #approveCashAdvanceModal .cash-advance-approval-card{
        background:#fff;
        border:1px solid #e1e8f0;
        border-radius:16px;
        margin-bottom:16px;
        overflow:hidden;
    }

    #approveCashAdvanceModal .cash-advance-approval-card--full{
        grid-column:1 / -1;
    }

    #approveCashAdvanceModal .approval-card-heading{
        align-items:flex-start;
        display:flex;
        gap:10px;
        padding:16px 18px;
    }

    #approveCashAdvanceModal .approval-card-heading h6{
        color:#172338;
        font-size:1rem;
        font-weight:700;
        margin:0;
    }

    #approveCashAdvanceModal .approval-card-body{
        border-top:1px solid #edf1f5;
        padding:18px;
    }

    #approveCashAdvanceModal .approval-field-grid{
        display:grid;
        gap:16px;
        grid-template-columns:repeat(2,minmax(0,1fr));
    }

    #approveCashAdvanceModal .approval-field{
        min-width:0;
    }

    #approveCashAdvanceModal .approval-field--full{
        grid-column:1 / -1;
    }

    #approveCashAdvanceModal .approval-field-label{
        display:block;
        margin-bottom:7px;
    }

    #approveCashAdvanceModal .approval-field .form-control,
    #approveCashAdvanceModal .approval-field .select2-container .select2-selection--single{
        min-height:42px;
        border-color:#d7e0e9;
        border-radius:11px;
    }

    #approveCashAdvanceModal .approval-field .form-control{
        padding:10px 12px;
    }

    #approveCashAdvanceModal .approval-field .select2-container{
        width:100% !important;
    }

    #approveCashAdvanceModal .approval-field .select2-container--default .select2-selection--single{
        align-items:center;
        display:flex;
    }

    #approveCashAdvanceModal .approval-field .select2-container--default .select2-selection--single .select2-selection__rendered{
        line-height:40px;
        padding-left:12px;
    }

    #approveCashAdvanceModal .approval-field .select2-container--default .select2-selection--single .select2-selection__arrow{
        height:40px;
    }

    #approveCashAdvanceModal .approval-period-box{
        background:#f8fafc;
        border:1px solid #e1e8f0;
        border-radius:12px;
        padding:12px 14px;
    }

    #approveCashAdvanceModal .approval-period-box > .d-flex{
        gap:8px;
        flex-wrap:wrap;
    }

    #approveCashAdvanceModal .approval-period-box .approval-field-label{
        font-size:.66rem;
        line-height:1.2;
    }

    #approveCashAdvanceModal .approval-period-options{
        display:flex;
        flex-wrap:wrap;
        gap:8px;
    }

    #approveCashAdvanceModal .approval-period-options .form-check{
        align-items:center;
        background:#fff;
        border:1px solid #dfe7ef;
        border-radius:9px;
        display:flex;
        gap:7px;
        margin:0;
        min-height:38px;
        padding:8px 10px;
        white-space:nowrap;
    }

    #approveCashAdvanceModal .approval-period-options .form-check-input{
        float:none;
        margin:0;
        position:static;
    }

    #approveCashAdvanceModal .approval-select-all{
        align-items:center;
        color:#1769ff;
        display:inline-flex;
        font-size:.8rem;
        font-weight:600;
        gap:5px;
        margin-left:auto;
        white-space:nowrap;
    }

    #approveCashAdvanceModal .approval-schedule-grid{
        display:grid;
        gap:12px;
        grid-template-columns:repeat(2,minmax(0,1fr));
    }

    #approveCashAdvanceModal .approval-schedule-field .approval-field-label{
        font-size:.66rem;
        line-height:1.2;
        margin-bottom:5px;
    }

    #approveCashAdvanceModal .approval-schedule-field .form-control{
        background:#f8fafc;
        color:#27364d;
        font-size:.82rem;
        font-weight:600;
        min-height:40px;
        overflow:hidden;
        padding:8px 10px;
        text-overflow:ellipsis;
        white-space:nowrap;
    }

    #approveCashAdvanceModal .cash-advance-approval-preview{
        background:#eef6ff;
        border:1px solid #d8e7fb;
        border-radius:12px;
        color:#475467;
        font-size:.82rem;
        line-height:1.45;
        margin:16px 0 0;
        padding:12px 14px;
    }

    #approveCashAdvanceModal .modal-footer{
        align-items:center;
        background:#fff;
        border-top:1px solid #e7edf4;
        gap:8px;
        padding:16px 26px;
    }

    @media (max-width: 767.98px){
        #approveCashAdvanceModal .modal-body,
        #approveCashAdvanceModal .modal-header,
        #approveCashAdvanceModal .modal-footer{padding-left:16px;padding-right:16px;}
        #approveCashAdvanceModal .approval-summary-top{align-items:flex-start;flex-direction:column;}
        #approveCashAdvanceModal .approval-summary-amount{text-align:left;}
        #approveCashAdvanceModal .approval-summary-grid,
        #approveCashAdvanceModal .cash-advance-approval-layout,
        #approveCashAdvanceModal .approval-field-grid,
        #approveCashAdvanceModal .approval-schedule-grid{grid-template-columns:1fr;}
        #approveCashAdvanceModal .approval-field--full,
        #approveCashAdvanceModal .cash-advance-approval-card--full{grid-column:auto;}
    }

    .additional-review-title{
        align-items:center;
        display:flex;
        gap:12px;
    }

    .additional-review-title-icon,
    .additional-review-card-icon{
        align-items:center;
        background:#eaf2ff;
        border-radius:12px;
        color:#1769ff;
        display:inline-flex;
        flex:0 0 auto;
        height:44px;
        justify-content:center;
        width:44px;
    }

    .additional-review-card-icon{
        border-radius:10px;
        height:36px;
        width:36px;
    }

    .additional-review-summary,
    .additional-review-card{
        background:#fff;
        border:1px solid #e2e8f0;
        border-radius:14px;
        overflow:hidden;
    }

    .additional-review-summary{
        align-items:center;
        display:flex;
        flex-wrap:wrap;
        gap:14px;
        margin-bottom:14px;
        padding:16px 18px;
    }

    .additional-review-summary-icon{
        align-items:center;
        background:#eef6ff;
        border-radius:12px;
        color:#1769ff;
        display:inline-flex;
        flex:0 0 auto;
        font-size:1.15rem;
        height:44px;
        justify-content:center;
        width:44px;
    }

    .additional-review-summary-label,
    .additional-review-field-label,
    .additional-review-card-subtitle{
        color:#64748b;
        font-size:.8rem;
    }

    .additional-review-summary-name{
        color:#172033;
        font-size:1.05rem;
        font-weight:700;
    }

    .additional-review-summary-meta{
        color:#64748b;
        font-size:.86rem;
        margin-top:2px;
    }

    .additional-review-summary-amount{
        color:#1769ff;
        font-size:1.15rem;
        font-weight:700;
        margin-left:auto;
        text-align:right;
        white-space:nowrap;
    }

    .additional-review-summary-amount small{
        color:#64748b;
        display:block;
        font-size:.76rem;
        font-weight:500;
    }

    .additional-review-card-header{
        align-items:center;
        background:#fbfdff;
        border-bottom:1px solid #e2e8f0;
        display:flex;
        gap:11px;
        padding:14px 16px;
    }

    .additional-review-card-title{
        color:#172033;
        font-size:1rem;
        font-weight:700;
        margin:0;
    }

    .additional-review-card-subtitle{
        display:block;
        margin-top:2px;
    }

    .additional-review-card-body{
        padding:18px;
    }

    .additional-review-field-label{
        display:block;
        font-weight:600;
        margin-bottom:6px;
    }

    .additional-review-field-help{
        color:#94a3b8;
        font-size:.78rem;
        margin-top:6px;
    }

    #reviewAdditionalDeductionModal .form-control,
    #reviewAdditionalDeductionModal .form-select,
    #rejectAdditionalDeductionModal .form-control{
        border-color:#dbe3ed;
        border-radius:9px;
        min-height:42px;
    }

    #reviewAdditionalDeductionModal textarea.form-control,
    #rejectAdditionalDeductionModal textarea.form-control{
        min-height:110px;
    }

    #reviewAdditionalDeductionModal .select2-container{
        width:100% !important;
    }

    #reviewAdditionalDeductionModal .select2-container--default .select2-selection--single{
        align-items:center;
        border:1px solid #dbe3ed;
        border-radius:9px;
        display:flex;
        height:42px;
    }

    #reviewAdditionalDeductionModal .select2-container--default .select2-selection--single .select2-selection__rendered{
        line-height:40px;
        padding-left:12px;
        padding-right:32px;
    }

    #reviewAdditionalDeductionModal .select2-container--default .select2-selection--single .select2-selection__arrow{
        height:40px;
        right:7px;
    }

    .additional-review-note{
        background:#f8fafc;
        border:1px solid #e2e8f0;
        border-radius:10px;
        color:#64748b;
        flex-basis:100%;
        font-size:.86rem;
        line-height:1.5;
        padding:11px 13px;
    }

    .additional-review-note.is-warning{
        background:#fff8e6;
        border-color:#f6d98b;
        color:#8a5b00;
    }

    .additional-review-footer-help{
        color:#64748b;
        font-size:.82rem;
        margin-right:auto;
    }

    @media (max-width: 767.98px){
        #reviewAdditionalDeductionModal .modal-header,
        #reviewAdditionalDeductionModal .modal-body,
        #reviewAdditionalDeductionModal .modal-footer,
        #rejectAdditionalDeductionModal .modal-header,
        #rejectAdditionalDeductionModal .modal-body,
        #rejectAdditionalDeductionModal .modal-footer{
            padding-left:16px;
            padding-right:16px;
        }

        .additional-review-summary-amount{
            margin-left:58px;
            text-align:left;
            width:100%;
        }

        .additional-review-footer-help{
            flex-basis:100%;
            margin-bottom:4px;
        }
    }

    @media (max-width: 767.98px){
        #adminCashAdvanceDetailsModal .modal-header,
        #adminCashAdvanceDetailsModal .modal-body,
        #adminCashAdvanceDetailsModal .modal-footer{
            padding-left:16px;
            padding-right:16px;
        }

        #adminCashAdvanceDetailsModal .details-summary-grid{
            grid-template-columns:repeat(2,minmax(0,1fr));
        }

        #adminCashAdvanceDetailsModal .details-field--wide{
            grid-column:span 2;
        }
    }

    /* Details modal v2: information-first layout */
    #adminCashAdvanceDetailsModal .modal-dialog{
        max-width:1320px;
    }

    #adminCashAdvanceDetailsModal .modal-body{
        background:#f3f6fa;
        padding:18px 22px 24px;
    }

    #adminCashAdvanceDetailsModal .details-hero{
        align-items:center;
        background:linear-gradient(135deg,#edf5ff 0%,#ffffff 72%);
        border:1px solid #dbe8f8;
        border-radius:16px;
        display:flex;
        gap:16px;
        justify-content:space-between;
        margin-bottom:14px;
        padding:18px 20px;
    }

    #adminCashAdvanceDetailsModal .details-employee{
        align-items:center;
        display:flex;
        gap:14px;
        min-width:0;
    }

    #adminCashAdvanceDetailsModal .details-avatar{
        align-items:center;
        background:#1769ff;
        border-radius:14px;
        color:#fff;
        display:flex;
        flex:0 0 auto;
        font-size:1.15rem;
        font-weight:700;
        height:52px;
        justify-content:center;
        letter-spacing:.04em;
        width:52px;
    }

    #adminCashAdvanceDetailsModal .details-eyebrow{
        color:#55708f;
        font-size:.74rem;
        font-weight:700;
        letter-spacing:.08em;
        margin-bottom:3px;
        text-transform:uppercase;
    }

    #adminCashAdvanceDetailsModal .details-employee-name{
        color:#172033;
        font-size:1.25rem;
        font-weight:700;
        margin:0;
    }

    #adminCashAdvanceDetailsModal .details-employee-meta{
        color:#64748b;
        font-size:.88rem;
        margin-top:3px;
    }

    #adminCashAdvanceDetailsModal .details-hero-status{
        align-items:flex-end;
        display:flex;
        flex-direction:column;
        gap:5px;
        text-align:right;
    }

    #adminCashAdvanceDetailsModal .details-hero-status small{
        color:#64748b;
        font-size:.8rem;
    }

    #adminCashAdvanceDetailsModal .details-stat-grid{
        display:grid;
        gap:12px;
        grid-template-columns:repeat(4,minmax(0,1fr));
        margin-bottom:14px;
    }

    #adminCashAdvanceDetailsModal .details-stat{
        background:#fff;
        border:1px solid #e2e8f0;
        border-radius:13px;
        min-height:94px;
        padding:14px 16px;
    }

    #adminCashAdvanceDetailsModal .details-stat-label{
        color:#64748b;
        font-size:.82rem;
        font-weight:600;
        margin-bottom:8px;
    }

    #adminCashAdvanceDetailsModal .details-stat-value{
        color:#172033;
        font-size:1.25rem;
        font-weight:700;
    }

    #adminCashAdvanceDetailsModal .details-stat-hint{
        color:#94a3b8;
        font-size:.76rem;
        margin-top:2px;
    }

    #adminCashAdvanceDetailsModal .details-stat--primary{
        border-color:#bcd5ff;
        box-shadow:inset 3px 0 0 #1769ff;
    }

    #adminCashAdvanceDetailsModal .details-content-grid{
        align-items:start;
        display:grid;
        gap:14px;
        grid-template-columns:minmax(0,1.35fr) minmax(300px,.8fr);
        margin-bottom:14px;
    }

    #adminCashAdvanceDetailsModal .details-column{
        display:grid;
        gap:14px;
    }

    #adminCashAdvanceDetailsModal .details-card{
        background:#fff;
        border:1px solid #e2e8f0;
        border-radius:14px;
        overflow:hidden;
    }

    #adminCashAdvanceDetailsModal .details-card-header{
        align-items:center;
        background:#fbfdff;
        border-bottom:1px solid #e2e8f0;
        display:flex;
        gap:11px;
        padding:14px 16px;
    }

    #adminCashAdvanceDetailsModal .details-card-icon{
        align-items:center;
        background:#eaf2ff;
        border-radius:9px;
        color:#1769ff;
        display:inline-flex;
        flex:0 0 auto;
        height:34px;
        justify-content:center;
        width:34px;
    }

    #adminCashAdvanceDetailsModal .details-card-title{
        color:#172033;
        font-size:1rem;
        font-weight:700;
        margin:0;
    }

    #adminCashAdvanceDetailsModal .details-card-subtitle{
        color:#64748b;
        display:block;
        font-size:.8rem;
        margin-top:2px;
    }

    #adminCashAdvanceDetailsModal .details-card-body{
        padding:16px;
    }

    #adminCashAdvanceDetailsModal .details-info-grid{
        display:grid;
        gap:15px 20px;
        grid-template-columns:repeat(2,minmax(0,1fr));
    }

    #adminCashAdvanceDetailsModal .details-info-item--wide{
        grid-column:1 / -1;
    }

    #adminCashAdvanceDetailsModal .details-info-label{
        color:#64748b;
        font-size:.78rem;
        font-weight:600;
        margin-bottom:3px;
    }

    #adminCashAdvanceDetailsModal .details-info-value{
        color:#172033;
        font-size:.94rem;
        font-weight:600;
        min-height:22px;
    }

    #adminCashAdvanceDetailsModal .details-info-value--muted{
        color:#94a3b8;
        font-weight:500;
    }

    #adminCashAdvanceDetailsModal .details-balance-card{
        background:linear-gradient(160deg,#f7fbff 0%,#fff 100%);
    }

    #adminCashAdvanceDetailsModal .details-balance-head{
        align-items:flex-start;
        display:flex;
        justify-content:space-between;
        margin-bottom:18px;
    }

    #adminCashAdvanceDetailsModal .details-balance-total{
        color:#172033;
        font-size:1.45rem;
        font-weight:700;
    }

    #adminCashAdvanceDetailsModal .details-balance-caption{
        color:#64748b;
        font-size:.78rem;
    }

    #adminCashAdvanceDetailsModal .details-progress{
        background:#e8eef6;
        border-radius:999px;
        height:9px;
        overflow:hidden;
    }

    #adminCashAdvanceDetailsModal .details-progress-bar{
        background:#20a36a;
        border-radius:999px;
        height:100%;
        transition:width .2s ease;
    }

    #adminCashAdvanceDetailsModal .details-progress-label{
        color:#64748b;
        display:flex;
        font-size:.78rem;
        justify-content:space-between;
        margin-top:8px;
    }

    #adminCashAdvanceDetailsModal .details-balance-list{
        border-top:1px solid #e2e8f0;
        display:grid;
        gap:9px;
        margin-top:16px;
        padding-top:14px;
    }

    #adminCashAdvanceDetailsModal .details-balance-row{
        align-items:center;
        display:flex;
        font-size:.86rem;
        justify-content:space-between;
    }

    #adminCashAdvanceDetailsModal .details-balance-row span:first-child{
        color:#64748b;
    }

    #adminCashAdvanceDetailsModal .details-balance-row span:last-child{
        color:#172033;
        font-weight:700;
    }

    #adminCashAdvanceDetailsModal .details-table-card{
        margin-bottom:14px;
    }

    #adminCashAdvanceDetailsModal .details-table-wrap{
        max-height:340px;
        overflow:auto;
    }

    #adminCashAdvanceDetailsModal .details-table{
        margin:0;
        min-width:900px;
    }

    #adminCashAdvanceDetailsModal .details-table th{
        background:#f8fafc;
        color:#475569;
        font-size:.72rem;
        letter-spacing:.04em;
        position:sticky;
        text-transform:uppercase;
        top:0;
        white-space:nowrap;
        z-index:1;
    }

    #adminCashAdvanceDetailsModal .details-table td,
    #adminCashAdvanceDetailsModal .details-table th{
        border-color:#e2e8f0;
        padding:10px 11px;
        vertical-align:middle;
    }

    #adminCashAdvanceDetailsModal .details-table tbody tr:last-child td{
        border-bottom:0;
    }

    #adminCashAdvanceDetailsModal .details-empty{
        color:#94a3b8;
        padding:24px 12px;
        text-align:center;
    }

    @media (max-width: 900px){
        #adminCashAdvanceDetailsModal .details-stat-grid{
            grid-template-columns:repeat(2,minmax(0,1fr));
        }

        #adminCashAdvanceDetailsModal .details-content-grid{
            grid-template-columns:1fr;
        }
    }

    @media (max-width: 575.98px){
        #adminCashAdvanceDetailsModal .details-hero{
            align-items:flex-start;
            flex-direction:column;
        }

        #adminCashAdvanceDetailsModal .details-hero-status{
            align-items:flex-start;
            text-align:left;
        }

        #adminCashAdvanceDetailsModal .details-stat-grid,
        #adminCashAdvanceDetailsModal .details-info-grid{
            grid-template-columns:1fr;
        }

        #adminCashAdvanceDetailsModal .details-info-item--wide{
            grid-column:auto;
        }
    }

    #cashAdvancePageShell {
        display:flex;
        flex:1 1 auto;
        min-width:0;
        min-height:0;
        overflow:hidden;
    }

    #cashAdvancePageShell > .card-body {
        display:flex;
        flex:1 1 auto;
        flex-direction:column;
        min-width:0;
        min-height:0;
        overflow:hidden;
        padding:1rem 1.25rem 1.25rem;
    }

    #cashAdvancePageShell .cash-advance-view-panel {
        display:flex;
        flex:1 1 auto;
        flex-direction:column;
        min-width:0;
        min-height:0;
    }

    #cashAdvancePageShell .cash-advance-tabs {
        flex:0 0 auto;
        margin-bottom:14px;
        border-bottom-color:#dee2e6;
    }

    #cashAdvancePageShell .cash-advance-tabs .nav-link {
        color:#0d6efd;
    }

    #cashAdvancePageShell .cash-advance-tabs .nav-link.active {
        color:#212529;
    }

    #cashAdvancePageShell .cash-advance-tabs .badge {
        vertical-align:middle;
    }

    #cashAdvancePageShell .cash-advance-table-shell {
        display:flex;
        flex:1 1 auto;
        flex-direction:column;
        width:100%;
        max-width:100%;
        min-width:0;
        min-height:220px;
        overflow:hidden;
        border:1px solid var(--bs-border-color);
        border-radius:.65rem;
        background:#fff;
    }

    #cashAdvancePageShell .cash-advance-table-responsive {
        display:flex;
        flex:1 1 auto;
        flex-direction:column;
        width:100%;
        max-width:100%;
        min-width:0;
        min-height:0;
        overflow:hidden;
    }

    #cashAdvancePageShell .cash-advance-table-scroll {
        position:relative;
        display:block;
        flex:1 1 0;
        width:100%;
        height:0;
        min-width:0;
        min-height:0;
        overflow-x:auto;
        overflow-y:auto;
        scrollbar-gutter:stable;
        -webkit-overflow-scrolling:touch;
    }

    #cashAdvancePageShell .cash-advance-table-shell .dataTables_wrapper,
    #cashAdvancePageShell .cash-advance-table-shell .dt-container,
    #cashAdvancePageShell .cash-advance-table-shell .dt-scroll {
        display:block;
        width:max-content;
        min-width:100%;
        overflow:visible;
    }

    #cashAdvancePageShell .cash-advance-table-shell .dataTables_wrapper,
    #cashAdvancePageShell .cash-advance-table-shell .dt-container {
        display:flex;
        flex-direction:column;
    }

    #cashAdvancePageShell .cash-advance-table-shell table {
        table-layout:auto;
        border-collapse:separate;
        border-spacing:0;
        width:max-content !important;
        min-width:100% !important;
        margin:0 !important;
    }

    #cashAdvancePageShell .cash-advance-table-shell th,
    #cashAdvancePageShell .cash-advance-table-shell td {
        padding:.65rem .75rem;
        vertical-align:middle;
        white-space:nowrap;
    }

    #cashAdvancePageShell .cash-advance-table-shell th {
        position:sticky;
        top:0;
        z-index:30;
        color:#1f2937;
        font-size:.875rem;
        font-weight:700;
        letter-spacing:normal;
        line-height:1.25;
        background:#f8fafc;
        background-clip:padding-box;
        border-bottom:1px solid #cfd7e1;
    }

    #cashAdvancePageShell .cash-advance-table-shell td {
        background:#fff;
        color:#27364d;
        font-size:.9rem;
        line-height:1.3;
    }

    #cashAdvancePageShell .cash-advance-table-shell tbody tr:hover td {
        background:#f8fafc;
    }

    #cashAdvancePageShell .cash-advance-table-shell tbody tr:nth-child(even) td {
        background:#fcfcfd;
    }

    #cashAdvancePageShell .cash-advance-table-shell tbody tr td.dataTables_empty,
    #cashAdvancePageShell .cash-advance-table-shell tbody tr td.dt-empty {
        width:100%;
        min-width:0 !important;
        height:52px;
        padding:12px 16px !important;
        text-align:center !important;
        vertical-align:middle;
        line-height:1.4;
        white-space:normal !important;
    }

    #cashAdvancePageShell .cash-advance-table-shell td:last-child,
    #cashAdvancePageShell .cash-advance-table-shell th:last-child {
        text-align:right;
    }

    #cashAdvancePageShell .cash-advance-table-shell .btn {
        min-height:34px;
        padding:.25rem .65rem;
        white-space:nowrap;
    }

    #cashAdvancePageShell .dt-bottom-host {
        flex:0 0 auto;
        width:100%;
        max-width:100%;
        min-width:0;
        overflow:hidden;
        border-top:1px solid rgba(15,23,42,.08);
        background:#fff;
    }

    #cashAdvancePageShell .dt-bottom-host:empty {
        display:none;
    }

    #cashAdvancePageShell .dt-bottom {
        display:grid;
        grid-template-columns:max-content 1fr max-content;
        align-items:center;
        width:100%;
        box-sizing:border-box;
        column-gap:16px;
        row-gap:8px;
        padding:8px 10px;
    }

    #cashAdvancePageShell .dt-footer__label {
        display:inline-flex;
        align-items:center;
        gap:8px;
        margin:0;
        color:#374151;
        font-size:13px;
        font-weight:500;
        white-space:nowrap;
    }

    #cashAdvancePageShell .dt-footer__select {
        width:70px;
        min-width:70px;
        height:38px;
        padding:0 30px 0 12px;
        border:1px solid rgba(15,23,42,.14);
        border-radius:8px;
        background-color:#fff;
        box-shadow:none !important;
        font-size:14px;
        font-weight:500;
    }

    #cashAdvancePageShell .dt-footer__info {
        min-width:0;
        color:#374151;
        font-size:14px;
        font-weight:500;
        text-align:center;
        white-space:nowrap;
    }

    #cashAdvancePageShell .dt-footer__paginate {
        display:flex;
        align-items:center;
        justify-self:end;
        gap:4px;
        white-space:nowrap;
    }

    #cashAdvancePageShell .dt-page-btn {
        display:inline-flex;
        align-items:center;
        justify-content:center;
        min-width:34px;
        height:38px;
        padding:0 10px;
        border:1px solid transparent;
        border-radius:8px;
        background:#fff;
        color:#475569;
        font-size:14px;
        font-weight:500;
        line-height:1;
        cursor:pointer;
    }

    #cashAdvancePageShell .dt-page-btn:hover:not(.is-disabled):not(.is-active),
    #cashAdvancePageShell .dt-page-btn.is-active {
        border-color:rgba(15,23,42,.14);
        background:#f8fafc;
        color:#111827;
    }

    #cashAdvancePageShell .dt-page-btn.is-disabled {
        cursor:not-allowed;
        opacity:.45;
    }

    @media (max-width:767.98px) {
        #cashAdvancePageShell > .card-body {
            padding:.75rem !important;
        }

        #cashAdvancePageShell .cash-advance-tabs {
            overflow-x:auto;
            flex-wrap:nowrap;
        }

        #cashAdvancePageShell .cash-advance-tabs .nav-link {
            white-space:nowrap;
        }

        #cashAdvancePageShell .dt-bottom {
            grid-template-columns:1fr;
            justify-items:center;
        }

        #cashAdvancePageShell .dt-footer__paginate {
            justify-self:center;
        }
    }
</style>
<link rel="stylesheet" href="{{ asset('assets/css/shared/utility_filter_grid.css') }}?v={{ filemtime(public_path('assets/css/shared/utility_filter_grid.css')) }}">
@endpush

@section('content')
<div class="page-section" id="cashAdvanceAdminPage">
    <div class="card border-0 shadow-sm mb-3" id="cashAdvancePageShell">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2" id="cashAdvancePageHeader">
            <div>
                <h5 class="mb-0 fw-semibold" id="cashAdvancePageTitle" tabindex="-1">Cash Advance Management</h5>
                <small class="text-muted" id="cashAdvancePageSubtitle">Review employee requests and configure amortization before approval.</small>
            </div>
            <div class="cash-advance-page-toolbar" id="cashAdvanceMainToolbar">
                <span id="cashAdvanceMainOnlyControls" class="cash-advance-page-toolbar gap-2">
                    @can('transaction cash advance setup manage')<button type="button" class="btn btn-outline-primary btn-sm" id="btnCashAdvanceSetup"><i class="fas fa-sliders-h me-1" aria-hidden="true"></i>Cash Advance Setup</button>@endcan
                    @can('cash advance print settings manage')<button type="button" class="btn btn-outline-primary btn-sm" id="btnValePrintSettings">Print Settings</button>@endcan
                    <input type="text" class="form-control form-control-sm table-search" id="adminCashAdvanceSearch" placeholder="Search cash advances..." aria-label="Search cash advances">
                </span>
                <span id="cashAdvanceAdditionalOnlyControls" class="cash-advance-page-toolbar gap-2 d-none">
                    <input type="text" class="form-control form-control-sm table-search" id="additionalRequestSearch" placeholder="Search requests..." aria-label="Search additional deduction requests">
                </span>
            </div>
        </div>

        <div class="card-body" id="cashAdvancePageBody">
            <div class="admin-cash-advance-filters hrmis-utility-filter-grid hrmis-utility-filter-grid--6" id="cashAdvanceMainFilters" aria-hidden="false">
                    <div class="cash-advance-filter-field">
                        <label class="form-label fw-semibold mb-1">Status</label>
                        <select class="form-select" id="adminCashAdvanceStatus">
                            <option value="">All</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="ongoing">Ongoing</option>
                            <option value="fully_paid">Fully Paid</option>
                            <option value="rejected">Disapproved</option>
                        </select>
                    </div>
                    <div class="cash-advance-filter-field">
                        <label class="form-label fw-semibold mb-1">Requested From</label>
                        <input type="date" class="form-control" id="adminCashAdvanceDateFrom">
                    </div>
                    <div class="cash-advance-filter-field">
                        <label class="form-label fw-semibold mb-1">To</label>
                        <input type="date" class="form-control" id="adminCashAdvanceDateTo">
                    </div>
                    <div class="cash-advance-filter-field">
                        <label class="form-label fw-semibold mb-1" for="adminCashAdvanceBranch">Branch</label>
                        <select class="form-select" id="adminCashAdvanceBranch">
                            <option value="">All Branches</option>
                            @foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="cash-advance-filter-field">
                        <label class="form-label fw-semibold mb-1" for="adminCashAdvanceDepartment">Department</label>
                        <select class="form-select" id="adminCashAdvanceDepartment">
                            <option value="">All Departments</option>
                            @foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach
                        </select>
                    </div>
                    <button type="button" class="btn btn-outline-secondary hrmis-filter-reset" id="adminCashAdvanceResetFilters">Reset Filters</button>
            </div>

            <ul class="nav nav-tabs cash-advance-tabs mb-3" id="cashAdvanceViewTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link active" id="cashAdvanceManagementTab" role="tab" aria-controls="cashAdvanceManagementView" aria-selected="true" data-live-notification-category="cash_advance">
                        Cash Advance Requests
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link position-relative" id="additionalDeductionTab" role="tab" aria-controls="additionalDeductionRequestsView" aria-selected="false" data-live-notification-category="cash_advance_additional">
                        Additional Deduction Requests
                        @if($additionalDeductionHasUnread ?? false)
                            <span class="rb-tile-dot" data-notification-dot-category="cash_advance_additional" aria-label="New additional deduction requests"></span>
                        @endif
                    </button>
                </li>
            </ul>

            <div class="cash-advance-view-panel" id="cashAdvanceManagementView" role="tabpanel" aria-hidden="false">
                <div class="cash-advance-table-shell">
                    <div class="cash-advance-table-responsive">
                        <div class="cash-advance-table-scroll" role="region" aria-label="Cash advance requests" tabindex="0">
                            <table class="table table-hover align-middle w-100" id="adminCashAdvanceTable">
                                <thead class="table-light text-uppercase small">
                                    <tr>
                                        <th>No.</th>
                                        <th>Employee</th>
                                        <th>Requested</th>
                                        <th>Approved</th>
                                        <th>Balance</th>
                                        <th>Authorized</th>
                                        <th>Requested At</th>
                                        <th>Status</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="dt-bottom-host" data-table-host="adminCashAdvanceTable" data-page-window="adjacent"></div>
                </div>
            </div>

            <div class="cash-advance-view-panel d-none" id="additionalDeductionRequestsView" role="tabpanel" aria-hidden="true">
                <div class="cash-advance-table-shell">
                    <div class="cash-advance-table-responsive">
                        <div class="cash-advance-table-scroll" role="region" aria-label="Additional deduction requests" tabindex="0">
                            <table class="table table-hover align-middle mb-0 w-100" id="additionalDeductionRequestTable">
                                <thead class="table-light text-uppercase small">
                                    <tr>
                                        <th>No.</th>
                                        <th>Request</th>
                                        <th>Employee</th>
                                        <th>Cash Advance</th>
                                        <th>Charge</th>
                                        <th>Approved CA</th>
                                        <th>Balance</th>
                                        <th>Base</th>
                                        <th>Current Additional</th>
                                        <th>Requested</th>
                                        <th>Effective Cut-off</th>
                                        <th>Status</th>
                                        <th>Request Date</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="dt-bottom-host" data-table-host="additionalDeductionRequestTable" data-page-window="adjacent"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="cashAdvanceSetupModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <div class="setup-modal-title">
                    <div class="setup-modal-icon">
                        <i class="fas fa-sliders-h" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Cash Advance Setup</h4>
                        <small class="text-muted">Control employee filing availability, approval routing, and cash advance purposes.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-lg-5">
                        <section class="setup-card">
                            <div class="setup-card-header">
                                <div class="setup-card-heading">
                                    <div class="setup-card-icon">
                                        <i class="fas fa-door-open" aria-hidden="true"></i>
                                    </div>
                                    <div>
                                        <h6 class="fw-semibold mb-0">Employee Filing Availability</h6>
                                        <small class="text-muted">Control whether employees can open and submit the request form.</small>
                                    </div>
                                </div>
                            </div>
                            <div class="setup-card-body">
                                <form id="cashAdvanceFilingSettingsForm">
                                    @csrf
                                    <label class="form-label fw-semibold" for="cashAdvanceFilingStatus">Employee filing</label>
                                    <select class="form-select" name="filing_status" id="cashAdvanceFilingStatus" required>
                                        <option value="open" @selected($cashAdvanceEmployeeFilingStatus === 'open')>Open</option>
                                        <option value="closed" @selected($cashAdvanceEmployeeFilingStatus === 'closed')>Closed</option>
                                    </select>
                                    <div class="setup-help mt-3">
                                        Closed prevents employees from starting or submitting any new request, including priority purposes. Existing requests and repayments are not affected.
                                    </div>
                                    <div class="text-end mt-2">
                                        <button class="btn btn-primary" type="submit">
                                            <i class="fas fa-save me-1" aria-hidden="true"></i>Save Employee Filing
                                        </button>
                                    </div>
                                </form>

                                <div class="mt-3 pt-3 border-top">
                                    <div class="mb-2">
                                        <h6 class="fw-semibold mb-0">Approval Queue Gate</h6>
                                        <small class="text-muted">Control whether submitted requests can reach approvers.</small>
                                    </div>
                                    <form id="cashAdvanceApprovalGateSettingsForm">
                                        @csrf
                                        <label class="form-label fw-semibold" for="cashAdvanceApprovalGateStatus">Approval queue</label>
                                        <select class="form-select" name="approval_gate_status" id="cashAdvanceApprovalGateStatus" required>
                                            <option value="open" @selected($cashAdvanceApprovalGateStatus === 'open')>Open</option>
                                            <option value="closed" @selected($cashAdvanceApprovalGateStatus === 'closed')>Closed</option>
                                        </select>
                                        <div class="setup-help mt-2">
                                            Closed holds new non-priority requests. Priority purposes can still go to approvers when employee filing is open. Reopening releases held pending requests; it does not approve them.
                                        </div>
                                        <div class="text-end mt-2">
                                            <button class="btn btn-primary" type="submit">
                                                <i class="fas fa-save me-1" aria-hidden="true"></i>Save Approval Queue Gate
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </section>
                    </div>

                    <div class="col-lg-7">
                        <section class="setup-card">
                            <div class="setup-card-header">
                                <div class="setup-card-heading">
                                    <div class="setup-card-icon">
                                        <i class="fas fa-list-alt" aria-hidden="true"></i>
                                    </div>
                                    <div>
                                        <h6 class="fw-semibold mb-0">Cash Advance Purposes</h6>
                                        <small class="text-muted">Maintain the choices available when employees file.</small>
                                    </div>
                                </div>
                            </div>
                            <div class="setup-card-body">
                                <form id="cashAdvancePurposeForm">
                                    @csrf
                                    <input type="hidden" name="id" id="cashAdvancePurposeId">
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label fw-semibold" for="cashAdvancePurposeCode">Code</label>
                                            <input class="form-control" name="code" id="cashAdvancePurposeCode" pattern="[a-z0-9_-]+" required>
                                        </div>
                                        <div class="col-md-8">
                                            <label class="form-label fw-semibold" for="cashAdvancePurposeName">Label / Name</label>
                                            <input class="form-control" name="name" id="cashAdvancePurposeName" required>
                                        </div>
                                        <div class="col-12">
                                            <div class="row g-2">
                                                <div class="col-md-4"><label class="setup-option"><input class="form-check-input mt-0" type="checkbox" name="is_active" value="1" id="cashAdvancePurposeActive" checked><span>Active</span></label></div>
                                                <div class="col-md-4"><label class="setup-option"><input class="form-check-input mt-0" type="checkbox" name="is_priority" value="1" id="cashAdvancePurposePriority"><span>Priority</span></label></div>
                                                <div class="col-md-4"><label class="setup-option"><input class="form-check-input mt-0" type="checkbox" name="requires_specify" value="1" id="cashAdvancePurposeSpecify"><span>Requires Specify</span></label></div>
                                            </div>
                                        </div>
                                        <div class="col-12 d-flex gap-2 justify-content-end">
                                            <button class="btn btn-primary" type="submit"><i class="fas fa-save me-1" aria-hidden="true"></i>Save Purpose</button>
                                            <button class="btn btn-outline-secondary" type="button" id="cashAdvancePurposeReset">New</button>
                                        </div>
                                    </div>
                                </form>

                                <div class="setup-purpose-table-wrap table-responsive mt-4">
                                    <table class="table table-hover align-middle mb-0">
                                        <thead class="text-uppercase small">
                                            <tr>
                                                <th>Purpose</th>
                                                <th>Code</th>
                                                <th>Active</th>
                                                <th>Priority</th>
                                                <th>Specify</th>
                                                <th class="text-end">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($cashAdvancePurposes ?? [] as $purpose)
                                                <tr>
                                                    <td class="fw-semibold">{{ $purpose->name }}</td>
                                                    <td>{{ $purpose->code }}</td>
                                                    <td>{{ $purpose->is_active ? 'Yes' : 'No' }}</td>
                                                    <td>{{ $purpose->is_priority ? 'Yes' : 'No' }}</td>
                                                    <td>{{ $purpose->requires_specify ? 'Yes' : 'No' }}</td>
                                                    <td class="text-end">
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-outline-primary btn-edit-cash-advance-purpose"
                                                            data-purpose-id="{{ $purpose->id ?? '' }}"
                                                            data-purpose-code="{{ $purpose->code }}"
                                                            data-purpose-name="{{ $purpose->name }}"
                                                            data-purpose-active="{{ $purpose->is_active ? '1' : '0' }}"
                                                            data-purpose-priority="{{ $purpose->is_priority ? '1' : '0' }}"
                                                            data-purpose-specify="{{ $purpose->requires_specify ? '1' : '0' }}"
                                                        >
                                                            <i class="fas fa-pen me-1" aria-hidden="true"></i>Edit
                                                        </button>
                                                        @if($purpose->id)
                                                            <button type="button" class="btn btn-sm btn-outline-danger btn-delete-cash-advance-purpose" data-purpose-id="{{ $purpose->id }}">
                                                                <i class="fas fa-trash me-1" aria-hidden="true"></i>Delete
                                                            </button>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="6" class="text-center text-muted py-4">No cash advance purposes configured.</td></tr>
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
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1" aria-hidden="true"></i>Close
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="approveCashAdvanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable cash-advance-approval-dialog">
        <form class="modal-content" id="approveCashAdvanceForm">
            @csrf
            <input type="hidden" id="approveCashAdvanceId">
            <div class="modal-header">
                <div class="approval-modal-title">
                    <div class="approval-modal-icon"><i class="fas fa-check-circle" aria-hidden="true"></i></div>
                    <div>
                        <h5 class="modal-title fw-semibold mb-0">Approve Cash Advance</h5>
                        <small>Review the request and confirm the repayment schedule.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="cash-advance-approval-summary" id="approveCashAdvanceInfo"></div>

                <div class="cash-advance-approval-layout">
                    <section class="cash-advance-approval-card">
                        <div class="approval-card-heading">
                            <div class="approval-card-icon"><i class="fas fa-sliders-h" aria-hidden="true"></i></div>
                            <div><h6>Repayment setup</h6><small>Choose how the approved amount will be collected.</small></div>
                        </div>
                        <div class="approval-card-body">
                            <div class="approval-field-grid">
                                <div class="approval-field">
                                    <label class="approval-field-label" for="approvedAmount">Approved amount</label>
                                    <input type="number" min="1" step="0.01" class="form-control" id="approvedAmount" name="approved_amount" required>
                                </div>
                                <div class="approval-field">
                                    <label class="approval-field-label" for="cashAdvanceCoverageType">Coverage type</label>
                                    <select class="form-select" id="cashAdvanceCoverageType" name="coverage_type" required>
                                        <option value="cutoff">Regular Cut-Off</option>
                                        <option value="weekly">Weekly</option>
                                    </select>
                                </div>
                                <div class="approval-field">
                                    <label class="approval-field-label" for="cashAdvancePayableTerm">Payable term</label>
                                    <select class="form-select" id="cashAdvancePayableTerm" name="payable_term_months" required>
                                        <option value="">Select an eligible term</option>
                                    </select>
                                    <small class="text-muted" id="cashAdvanceTermOptionsMessage">Maximum term is limited to the remaining eligible payroll months of the current year.</small>
                                </div>
                                <input type="hidden" name="end_year" id="cashAdvanceEndYearValue">
                                <input type="hidden" name="end_month" id="cashAdvanceEndMonthValue">
                                <input type="hidden" name="end_pay_period" id="cashAdvanceEndPayPeriodValue">
                                <div class="approval-field approval-field--full" id="regularPeriodSelection">
                                    <div class="approval-period-box">
                                        <label class="approval-field-label">Regular cut-off periods</label>
                                        <div class="approval-period-options">
                                            <label class="form-check"><input class="form-check-input" type="checkbox" name="regular_periods[]" value="1"> <span>15th Cut-Off</span></label>
                                            <label class="form-check"><input class="form-check-input" type="checkbox" name="regular_periods[]" value="2"> <span>30th Cut-Off</span></label>
                                        </div>
                                    </div>
                                </div>
                                <div class="approval-field approval-field--full d-none" id="weeklyPeriodSelection">
                                    <div class="approval-period-box">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <label class="approval-field-label mb-0">Weekly periods</label>
                                            <label class="form-check approval-select-all"><input class="form-check-input" type="checkbox" id="cashAdvanceSelectAllWeeks"> Select all</label>
                                        </div>
                                        <div class="approval-period-options">
                                            @foreach([1 => '1st Week', 2 => '2nd Week', 3 => '3rd Week', 4 => '4th Week'] as $week => $label)
                                                <label class="form-check"><input class="form-check-input cash-advance-week" type="checkbox" name="weekly_periods[]" value="{{ $week }}"> <span>{{ $label }}</span></label>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="cash-advance-approval-card">
                        <div class="approval-card-heading">
                            <div class="approval-card-icon"><i class="fas fa-calendar-check" aria-hidden="true"></i></div>
                            <div><h6>Schedule preview</h6><small>Calculated from the selected payroll periods.</small></div>
                        </div>
                        <div class="approval-card-body">
                            <div class="approval-field approval-field--full mb-3">
                                <label class="approval-field-label" for="cashAdvanceAutoStartPeriod">Start period source</label>
                                <input type="hidden" name="auto_start_period" value="0">
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" name="auto_start_period" value="1" id="cashAdvanceAutoStartPeriod" checked>
                                    <label class="form-check-label" for="cashAdvanceAutoStartPeriod">Use automatic Start Period</label>
                                </div>
                                <div class="row g-2 d-none" id="cashAdvanceManualStartFields">
                                    <div class="col-md-6"><label class="approval-field-label" for="cashAdvanceStartMonth">Start Month</label><input class="form-control" type="month" name="start_month" id="cashAdvanceStartMonth"></div>
                                    <div class="col-md-6"><label class="approval-field-label" id="cashAdvanceStartPeriodLabel" for="cashAdvanceStartPayPeriod">Start Cut-off</label><select class="form-select" name="start_pay_period" id="cashAdvanceStartPayPeriod"></select></div>
                                    <div class="col-12"><small class="text-warning">Manual mode is intended for historical/testing records and can include released payroll periods.</small></div>
                                </div>
                            </div>
                            <div class="approval-schedule-grid">
                                <div class="approval-field approval-schedule-field"><label class="approval-field-label">Start of deduction</label><input class="form-control" id="cashAdvanceStartCutoff" value="Calculated from current payroll state" readonly></div>
                                <div class="approval-field approval-schedule-field"><label class="approval-field-label">End month</label><input class="form-control" id="cashAdvanceEndMonth" readonly></div>
                                <div class="approval-field approval-schedule-field"><label class="approval-field-label" id="cashAdvanceEndPeriodLabel">End cut-off / week</label><input class="form-control" id="cashAdvanceEndCutoff" readonly></div>
                                <div class="approval-field approval-schedule-field"><label class="approval-field-label">Installments</label><input class="form-control" id="cashAdvanceInstallmentCount" readonly></div>
                                <div class="approval-field approval-schedule-field"><label class="approval-field-label">Regular amortization</label><input class="form-control" id="cashAdvanceRegularAmortization" readonly></div>
                                <div class="approval-field approval-schedule-field"><label class="approval-field-label">Final amortization</label><input class="form-control" id="cashAdvanceFinalAmortization" readonly></div>
                            </div>
                            <div class="cash-advance-approval-preview" id="amortizationPreview">Select coverage, eligible payroll periods, and Payable Term. The server will calculate the next valid deduction and complete amortization schedule.</div>
                        </div>
                    </section>

                    <section class="cash-advance-approval-card cash-advance-approval-card--full">
                        <div class="approval-card-heading">
                            <div class="approval-card-icon"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></div>
                            <div><h6>Payroll deduction details</h6><small>Choose the deduction account and add any approval remarks.</small></div>
                        </div>
                        <div class="approval-card-body">
                            <div class="approval-field-grid">
                                <div class="approval-field">
                                    <label class="approval-field-label" for="cashAdvanceDeductionId">Deduction type</label>
                                    <select class="form-select" id="cashAdvanceDeductionId" name="deduction_id"></select>
                                </div>
                                <div class="approval-field">
                                    <label class="approval-field-label" for="approvalRemarks">Remarks</label>
                                    <textarea class="form-control" id="approvalRemarks" name="remarks" rows="2" placeholder="Add approval remarks if needed"></textarea>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i> Close</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-check-circle me-1" aria-hidden="true"></i> Approve Cash Advance</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="rejectCashAdvanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="rejectCashAdvanceForm">
            @csrf
            <input type="hidden" id="rejectCashAdvanceId">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold">Disapprove Cash Advance</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label fw-semibold">Disapproval Reason</label>
                <textarea class="form-control" id="rejectedReason" name="rejected_reason" rows="4" required></textarea>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-danger">Disapprove</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="adminCashAdvanceDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div class="details-modal-title">
                    <div class="details-modal-icon">
                        <i class="fas fa-file-invoice-dollar" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Cash Advance Details</h4>
                        <small class="text-muted">Review request information, approval status, and projected repayment.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="adminCashAdvanceDetailsBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1" aria-hidden="true"></i>Close
                </button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="reviewAdditionalDeductionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="reviewAdditionalDeductionForm">
            <div class="modal-header">
                <div class="additional-review-title">
                    <div class="additional-review-title-icon"><i class="fas fa-sliders-h" aria-hidden="true"></i></div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Review Additional Deduction</h4>
                        <small class="text-muted">Confirm the recurring deduction amount and the payroll cut-off where it begins.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="reviewAdditionalId">

                <div class="additional-review-summary" id="reviewAdditionalInfo" aria-live="polite"></div>

                <section class="additional-review-card">
                    <div class="additional-review-card-header">
                        <div class="additional-review-card-icon"><i class="fas fa-check-double" aria-hidden="true"></i></div>
                        <div>
                            <h6 class="additional-review-card-title">Review decision</h6>
                            <small class="additional-review-card-subtitle">Set the amount and effective payroll cut-off for the approved request.</small>
                        </div>
                    </div>
                    <div class="additional-review-card-body">
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label class="additional-review-field-label" for="reviewAdditionalAmount">Approved additional amount</label>
                                <input type="number" min="0.01" step="0.01" class="form-control" id="reviewAdditionalAmount" name="approved_amount" required>
                                <div class="additional-review-field-help">This amount will be added to the employee’s recurring deduction.</div>
                            </div>
                            <div class="col-md-7">
                                <label class="additional-review-field-label" for="reviewAdditionalCutoff">Effective payroll cut-off</label>
                                <select class="form-select" id="reviewAdditionalCutoff" name="approved_effective_cutoff" required>
                                    <option value="">Select an available cut-off</option>
                                </select>
                                <div class="additional-review-field-help">Only unposted and unreleased payroll cut-offs are available.</div>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="additional-review-card mt-3">
                    <div class="additional-review-card-header">
                        <div class="additional-review-card-icon"><i class="fas fa-comment-alt" aria-hidden="true"></i></div>
                        <div>
                            <h6 class="additional-review-card-title">Reviewer remarks</h6>
                            <small class="additional-review-card-subtitle">Add context for the approval decision if needed.</small>
                        </div>
                    </div>
                    <div class="additional-review-card-body">
                        <textarea class="form-control" id="reviewAdditionalRemarks" name="reviewer_remarks" rows="4" placeholder="Enter reviewer remarks (optional)"></textarea>
                    </div>
                </section>
            </div>
            <div class="modal-footer approval-decision-footer">
                <span class="additional-review-footer-help approval-decision-help">The approved amount will be included in future payroll deductions.</span>
                <button type="button" class="btn btn-outline-danger approval-decision-btn approval-decision-disapprove" id="btnRejectAdditional"><i class="fas fa-ban" aria-hidden="true"></i> Disapprove</button>
                <button type="submit" class="btn btn-success approval-decision-btn approval-decision-approve"><i class="fas fa-check" aria-hidden="true"></i> Approve</button>
                <button type="button" class="btn btn-outline-secondary approval-decision-btn approval-decision-close" data-bs-dismiss="modal"><i class="fas fa-times" aria-hidden="true"></i> Close</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="rejectAdditionalDeductionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="rejectAdditionalDeductionForm">
            <div class="modal-header">
                <div class="additional-review-title">
                    <div class="additional-review-title-icon"><i class="fas fa-ban" aria-hidden="true"></i></div>
                    <div>
                        <h5 class="modal-title fw-semibold mb-0">Disapprove Additional Deduction</h5>
                        <small class="text-muted">Record the reason for declining this request.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="rejectAdditionalId">
                <label class="additional-review-field-label" for="rejectAdditionalReason">Disapproval reason</label>
                <textarea class="form-control" id="rejectAdditionalReason" name="rejection_reason" required rows="5" placeholder="Explain why this request is being disapproved"></textarea>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-danger"><i class="fas fa-ban me-1" aria-hidden="true"></i>Disapprove</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Close</button>
            </div>
        </form>
    </div>
</div>
@include('pages.partials.cash_advance.print_settings_modal')
@endsection

@push('scripts')
<script>
window.pageConfig = {
    filterState: { userId: @json(auth()->id()), context: 'backoffice', pageKey: 'utilities.transaction.cash_advance' },
    routes: {
        list: @json(route('transaction.cash_advance.list')),
        show: @json(route('transaction.cash_advance.show', ['id' => '__ID__'])),
        approve: @json(route('transaction.cash_advance.approve', ['id' => '__ID__'])),
        preview: @json(route('transaction.cash_advance.preview', ['id' => '__ID__'])),
        termOptions: @json(route('transaction.cash_advance.term_options', ['id' => '__ID__'])),
        reject: @json(route('transaction.cash_advance.reject', ['id' => '__ID__'])),
        deductions: @json(route('transaction.cash_advance.deductions')),
        print: @json(route('transaction.cash_advance.print', ['id' => '__ID__'])),
        printSettings: @json(route('transaction.cash_advance.print_settings')),
        savePrintSettings: @json(route('transaction.cash_advance.print_settings.save'))
        ,setupFilingStatus: @json(route('transaction.cash_advance.setup.filing_status.save'))
        ,setupApprovalGateStatus: @json(route('transaction.cash_advance.setup.approval_gate_status.save'))
        ,setupPurpose: @json(route('transaction.cash_advance.setup.purposes.save'))
        ,setupPurposeDelete: @json(route('transaction.cash_advance.setup.purposes.delete', ['id' => '__ID__']))
        ,additionalRequests: @json(route('transaction.cash_advance.additional_deduction_requests'))
        ,additionalRead: @json(route('backoffice.notifications.cash-advance-additional.read'))
        ,additionalApprove: @json(route('transaction.cash_advance.additional_deduction_approve', ['id' => '__ID__']))
        ,additionalCutoffs: @json(route('transaction.cash_advance.additional_deduction_cutoffs', ['id' => '__ID__']))
        ,additionalReject: @json(route('transaction.cash_advance.additional_deduction_reject', ['id' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        approve: @json(auth()->user()?->can('transaction cash advance approve')),
        reject: @json(auth()->user()?->can('transaction cash advance reject')),
        print: @json(auth()->user()?->can('cash advance print')),
        managePrintSettings: @json(auth()->user()?->can('cash advance print settings manage'))
        ,additionalApprove: @json(auth()->user()?->can('transaction cash advance additional deduction approve'))
        ,additionalReject: @json(auth()->user()?->can('transaction cash advance additional deduction reject'))
    },
    cashAdvanceSetup: {
        open: @json($openCashAdvanceSetup ?? false),
        employeeFilingStatus: @json($cashAdvanceEmployeeFilingStatus),
        approvalGateStatus: @json($cashAdvanceApprovalGateStatus)
    }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/shared/filter_state.js') }}?v={{ filemtime(public_path('js/shared/filter_state.js')) }}"></script>
<script src="{{ asset('js/transaction/cash_advance.js') }}?v={{ filemtime(public_path('js/transaction/cash_advance.js')) }}"></script>
<script>window.cashAdvancePrintConfig=window.pageConfig;</script>
<script src="{{ asset('js/cash_advance/cash_advance_print.js') }}"></script>
@endpush
