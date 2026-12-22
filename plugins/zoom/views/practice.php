<div class="stack"><h1>@t('zoom.practice')</h1>
@if($kind === 'host')
<p>@t('zoom.practice_host')</p>
<div class="row"><form method="post" action="{{ url('/zoom/practice/host/' . $k['id']) }}">@csrf<button class="btn" name="do" value="{{ $k['status'] === 'live' ? 'end' : 'start' }}">@t($k['status'] === 'live' ? 'zoom.practice_end' : 'zoom.practice_start')</button></form>
<a class="btn btn-quiet" href="{{ url('/zoom/' . $k['id']) }}">@t('zoom.to_class')</a></div>
@elseif($kind === 'file')<p>@t('zoom.practice_file')</p><p><a class="btn btn-quiet" href="{{ url('/zoom') }}">@t('zoom.nav')</a></p>
@else<p>@t('zoom.practice_join')</p>
@if($k)<dl class="facts"><div><dt>@t('zoom.name_in_zoom')</dt><dd>{{ $name }}</dd></div><div><dt>@t('zoom.class')</dt><dd>{{ $k['title'] }}</dd></div></dl>@endif
@if(\Lite\Auth::user())<p><a class="btn btn-quiet" href="{{ url('/') }}">@t('nav.home')</a></p>@endif @endif</div>
