<header class="institution">
  @if($brand_logo)<img src="{{ $brand_logo }}" alt="Branch logo">@endif
  <div class="name">{{ $brand_name }}</div><div class="address">{{ $brand_address }}</div>
</header>
<h1 class="form-title">{{ $form_title }}</h1>
<div style="height:15pt"><table class="date-applied"><tr><td>Date Applied</td><td><strong>{{ $formatted($leave->filingdate) }}</strong></td></tr></table></div>
<table>
  <colgroup><col style="width:31%"><col style="width:44%"><col style="width:25%"></colgroup>
  <tr class="person-name"><td>{{ $employee->lname }}</td><td>{{ $employee->fname }}</td><td>{{ $employee->mname }}</td></tr>
  <tr class="person-head"><th>LAST NAME</th><th>FIRST NAME</th><th>MIDDLE NAME</th></tr>
</table>
<table class="person-extra"><colgroup><col style="width:31%"><col style="width:24%"><col style="width:45%"></colgroup>
  <tr class="person-values"><td>{{ $employee->ecode }}</td><td>{{ $employee->department?->name }}</td><td>{{ $employee->displayPositionTitle() }}</td></tr>
  <tr class="person-labels"><th>EMPLOYEE ID NO.</th><th>DEPARTMENT</th><th>POSITION</th></tr>
</table>
