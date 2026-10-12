@extends('layouts.app')

@section('title', 'Company Loans')

@section('content')
@if($canViewCompanyLoans)
  @include('pages.transaction.partials.company_loan_requests')
@endif
@endsection
