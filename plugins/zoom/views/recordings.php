<a class="crumb" href="{{ url('/courses/' . $c['id']) }}">@icon('back'){{ $c['code'] }}</a>
<div class="stack"><h1>@t('zoom.recordings')</h1>
@if(!$rows)<p class="empty">@t('zoom.rec_empty')</p>
@else<ul class="items">@foreach($rows as $r)@include('zoom::rec-item', ['r' => $r, 'staff' => $staff, 'back' => 'course', 'class' => $r['class']])@endforeach</ul>@endif</div>
