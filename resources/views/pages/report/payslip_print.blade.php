<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Payslip</title>

<style>
@page{
    size:A4;
    margin:10mm;
}

body{
    font-family:Arial, Helvetica, sans-serif;
    font-size:12px;
}

.page{
    width:100%;
    display:flex;
}

.slip{
    width:50%;
    padding:20px;
    box-sizing:border-box;
}

.slip.left{
    border-right:1px solid #000;
}

.header{
    text-align:center;
}

.header h3{
    margin:0;
    font-size:14px;
}

.header small{
    display:block;
}

.title{
    text-align:center;
    margin:10px 0;
    font-weight:bold;
}

.name{
    text-align:center;
    font-weight:bold;
}

.position{
    text-align:center;
    margin-bottom:10px;
}

.table{
    width:100%;
}

.table td{
    padding:2px 0;
}

.amount{
    text-align:right;
}

.line{
    border-top:1px solid #000;
}

.net{
    font-weight:bold;
}

.page-break{
    page-break-after:always;
}
</style>
</head>
<body>

@php
$chunks = array_chunk($slips, 2);
@endphp

@foreach($chunks as $pair)
<div class="page">

    @php $left = $pair[0] ?? null; @endphp
    <div class="slip left">
        @if($left)
        <div class="header">
            <h3>RURAL BANK OF CAUAYAN, INC.</h3>
            <small>DJC Avenue, District 1, Cauayan City, Isabela</small>
            <small>Telefax: (078) 652-0017</small>
        </div>

        <div class="title">
            {{ $left['period_display'] }}
        </div>

        <div class="name">
            {{ $left['employee_name'] }}
        </div>

        <div class="position">
            {{ $left['position_name'] }}
        </div>

        <table class="table">
            @foreach($left['earnings'] as $earning)
            <tr>
                <td>{{ $earning['label'] }}</td>
                <td class="amount">{{ number_format($earning['amount'], 2) }}</td>
            </tr>
            @endforeach

            <tr>
                <td></td>
                <td class="amount line">{{ number_format($left['earnings_total'], 2) }}</td>
            </tr>

            <tr>
                <td colspan="2">Deductions:</td>
            </tr>

            @foreach($left['deductions'] as $deduction)
            <tr>
                <td>{{ $deduction['label'] }}</td>
                <td class="amount">{{ number_format($deduction['amount'], 2) }}</td>
            </tr>
            @endforeach

            <tr>
                <td></td>
                <td class="amount line">{{ number_format($left['deductions_total'], 2) }}</td>
            </tr>

            <tr class="net">
                <td>Net Amount</td>
                <td class="amount line">{{ number_format($left['net_amount'], 2) }}</td>
            </tr>
        </table>
        @endif
    </div>

    @php $right = $pair[1] ?? null; @endphp
    <div class="slip">
        @if($right)
        <div class="header">
            <h3>RURAL BANK OF CAUAYAN, INC.</h3>
            <small>DJC Avenue, District 1, Cauayan City, Isabela</small>
            <small>Telefax: (078) 652-0017</small>
        </div>

        <div class="title">
            {{ $right['period_display'] }}
        </div>

        <div class="name">
            {{ $right['employee_name'] }}
        </div>

        <div class="position">
            {{ $right['position_name'] }}
        </div>

        <table class="table">
            @foreach($right['earnings'] as $earning)
            <tr>
                <td>{{ $earning['label'] }}</td>
                <td class="amount">{{ number_format($earning['amount'], 2) }}</td>
            </tr>
            @endforeach

            <tr>
                <td></td>
                <td class="amount line">{{ number_format($right['earnings_total'], 2) }}</td>
            </tr>

            <tr>
                <td colspan="2">Deductions:</td>
            </tr>

            @foreach($right['deductions'] as $deduction)
            <tr>
                <td>{{ $deduction['label'] }}</td>
                <td class="amount">{{ number_format($deduction['amount'], 2) }}</td>
            </tr>
            @endforeach

            <tr>
                <td></td>
                <td class="amount line">{{ number_format($right['deductions_total'], 2) }}</td>
            </tr>

            <tr class="net">
                <td>Net Amount</td>
                <td class="amount line">{{ number_format($right['net_amount'], 2) }}</td>
            </tr>
        </table>
        @endif
    </div>

</div>

@if(!$loop->last)
<div class="page-break"></div>
@endif
@endforeach

<script src="{{ asset('js/report/payslip_print.js') }}"></script>
</body>
</html>