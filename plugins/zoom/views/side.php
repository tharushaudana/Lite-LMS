<div class="split-side split-first stack">@if($rows)<section><h3>@t('zoom.recordings')</h3>
<ul class="items">@foreach($rows as $r)<li><a class="item" href="{{ url('/zoom/watch/' . $r['id']) }}" rel="nofollow">@icon('play')<span class="grow"><b>{{ day_label((int)$r['started_at']) }}</b><span class="muted small">{{ $r['title'] }}, {{ \LitePlugin\Zoom\Recordings::length((int)$r['seconds']) }}</span></span></a></li>@endforeach</ul>
@if($rows[0]['n'] > 3 || $staff)<p class="small"><a href="{{ url("/courses/{$c['id']}/recordings") }}">@t('zoom.recordings_all')</a></p>@endif</section>@endif
@if($staff)<p><a class="btn btn-quiet" href="{{ url('/zoom/new', ['course' => $c['id']]) }}">@icon('video')@t('zoom.new')</a></p>@endif</div>
