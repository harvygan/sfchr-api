@if($settings->auto_print && !request()->boolean('preview'))
<script>window.addEventListener('load', function () { window.print(); });</script>
@endif
