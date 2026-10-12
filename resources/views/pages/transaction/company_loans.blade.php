@extends('layouts.app')

@section('title', $isEmployeeApproval ? 'Company Loan Requests' : 'Company Loans')

@section('content')
@include('pages.transaction.partials.company_loan_requests')
@endsection
