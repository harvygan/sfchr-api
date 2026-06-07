<table class="ot-grid">
    <thead><tr><th>Date</th><th>Particulars</th><th>Time Out</th><th>Hours<br>Rendered</th></tr></thead>
    <tbody>
    @foreach(collect($rows)->take(9) as $row)
        <tr><td>{{ $row['date'] }}</td><td>{{ $row['particulars'] }}</td><td>{{ $row['time_out'] }}</td><td>{{ $row['hours'] }}</td></tr>
    @endforeach
    @for($i = collect($rows)->take(9)->count(); $i < 9; $i++)
        <tr><td></td><td></td><td></td><td></td></tr>
    @endfor
    <tr class="total"><td colspan="3">Total Hours:</td><td>{{ $totalHours }}</td></tr>
    </tbody>
</table>
