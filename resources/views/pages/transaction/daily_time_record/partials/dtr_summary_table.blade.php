<table class="dtr-table summary-table">
    <thead>
        <tr>
            <th rowspan="2" class="date-col">DATE</th>
            <th rowspan="2" class="day-col">DAY</th>
            <th colspan="2">AM</th>
            <th colspan="2">PM</th>
            <th colspan="3">REMARKS</th>
        </tr>
        <tr>
            <th class="time-col">IN</th>
            <th class="time-col">OUT</th>
            <th class="time-col">IN</th>
            <th class="time-col">OUT</th>
            <th class="remark-col">LATE</th>
            <th class="remark-col">UT</th>
            <th class="remark-col">OT</th>
        </tr>
    </thead>
    <tbody>
        @foreach($days as $row)
            <tr>
                <td>{{ $row['date_label'] }}</td>
                <td>{{ $row['weekday'] }}</td>
                <td class="{{ !empty($row['is_rest_day']) && !empty($row['am_in_is_biometric']) ? 'red-text' : '' }}">{{ $row['am_in'] }}</td>
                <td class="{{ !empty($row['is_rest_day']) && !empty($row['am_out_is_biometric']) ? 'red-text' : '' }}">{{ $row['am_out'] }}</td>
                <td class="{{ !empty($row['is_rest_day']) && !empty($row['pm_in_is_biometric']) ? 'red-text' : '' }}">{{ $row['pm_in'] }}</td>
                <td class="{{ !empty($row['is_rest_day']) && !empty($row['pm_out_is_biometric']) ? 'red-text' : '' }}">{{ $row['pm_out'] }}</td>
                <td class="red-text">{{ $row['summary_late'] }}</td>
                <td class="red-text">{{ $row['summary_undertime'] }}</td>
                <td class="red-text">{{ $row['summary_ot'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
