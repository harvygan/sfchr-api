<!doctype html>
<html><head><meta charset="utf-8"><style>
@page{size:13in 8.5in;margin:.75in .7in .75in .33in}body{font-family:DejaVu Sans,Arial,sans-serif;font-size:9px;color:#000}h1{font-size:20px;margin:0 0 22px;font-weight:700;text-align:left;padding:0}table{width:100%;border-collapse:collapse;table-layout:fixed}thead{display:table-header-group}tr{page-break-inside:avoid}th,td{border:.5px solid #000;padding:4px 3px;height:21px;vertical-align:middle}th{background:#92CDDC;font-size:8px;text-align:center;font-weight:700;word-wrap:break-word}td{text-align:center}td:nth-child(1){text-align:left}td:nth-child(2){text-align:left}td:last-child{background:#92CDDC;font-weight:700}.leave-title{background:#92CDDC;font-weight:700}
</style></head><body>
<h1>{{ $company_name }}</h1>
@if(($settings['show_logo'] ?? false) && !empty($settings['logo_url']))<img src="{{ $settings['logo_url'] }}" alt="Logo" style="max-height:48px;max-width:180px">@endif
@if(!empty($settings['report_title']))<h2>{{ $settings['report_title'] }}</h2>@endif
@if(!empty($settings['subtitle']))<p>{{ $settings['subtitle'] }}</p>@endif
@if(($settings['show_address'] ?? false) && !empty($settings['address']))<p>{{ $settings['address'] }}</p>@endif
@if(($settings['show_email'] ?? false) && !empty($settings['email']))<p>{{ $settings['email'] }}</p>@endif
@if(($settings['show_contact_number'] ?? false) && !empty($settings['contact_number']))<p>{{ $settings['contact_number'] }}</p>@endif
@php
    $baseWidths = [10.1, 23.4, 17.9];
    $widths = array_merge($baseWidths, array_fill(0, max(0, count($headers) - count($baseWidths)), 21.3));
    $widthTotal = array_sum($widths);
@endphp
<table><colgroup>@foreach($widths as $width)<col style="width:{{ round($width / $widthTotal * 100, 4) }}%">@endforeach</colgroup><thead><tr>@foreach($headers as $header)<th class="{{ $header === 'LEAVE WITH PAY LEFT' ? 'leave-title' : '' }}">{{ $header }}</th>@endforeach</tr></thead><tbody>@foreach($rows as $row)<tr>@foreach($row as $value)<td class="{{ $loop->last ? 'leave-title' : '' }}">{{ $value }}</td>@endforeach</tr>@endforeach</tbody></table>
@if(!empty($settings['footer_notes']))<p>{{ $settings['footer_notes'] }}</p>@endif
</body></html>
