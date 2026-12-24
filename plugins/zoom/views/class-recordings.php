@if($recs)<ul class="items">@foreach($recs as $r)@include('zoom::rec-item', ['r' => $r + ['title' => $k['title']], 'staff' => true, 'back' => 'class', 'class' => $k['id']])@endforeach</ul><p class="muted small">@t('zoom.rec_help')@if($k['audience'] !== '') @t('zoom.links_listed', ['list' => $k['audience_label']])@endif</p>
@else<p class="empty">@t('zoom.rec_waiting')</p>@endif
<form method="post" action="{{ url('/zoom/' . $k['id']) }}">@csrf<button class="btn btn-quiet" name="do" value="find">@t('zoom.rec_find')</button></form>
