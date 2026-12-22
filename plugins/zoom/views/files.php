<a class="crumb" href="{{ url('/zoom/' . $rec['class'], ['tab' => 'recordings']) }}">@icon('back'){{ $rec['title'] }}</a>
<div class="stack"><header><h1>@t('zoom.download')</h1><p class="muted">{{ $rec['code'] }}, {{ when($rec['started_at'], 'D, j M Y') }}</p></header>
@if($error)<p class="note note-bad" role="alert">{{ $error }}</p>@elseif(!$files)<p class="empty">@t('zoom.files_none')</p>@endif
@php $n = []; @endphp
@if($files)<ul class="items">@foreach($files as $f)@php $n[$f['type']] = ($n[$f['type']] ?? 0) + 1; @endphp<li><form class="item" method="post" action="{{ url('/zoom/files/' . $rec['id']) }}" target="_blank">@csrf<input type="hidden" name="file" value="{{ $f['id'] }}">@icon($f['type'] === 'MP4' ? 'video' : 'file')<span class="grow"><b>@t('zoom.file_' . strtolower($f['type']))@if($n[$f['type']] > 1) {{ $n[$f['type']] }}@endif</b><span class="muted small">{{ strtoupper($f['ext']) }}, {{ bytes($f['size']) }}</span></span><button class="btn btn-quiet btn-s">@icon('download')@t('zoom.download')</button></form></li>@endforeach</ul>@endif
<p class="muted small">@t('zoom.files_help')</p></div>
