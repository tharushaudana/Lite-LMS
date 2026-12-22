<div class="stack"><h1>@t('nav.students')</h1>
@include('students/tabs', ['tab' => 'sheet'])
<p>@t('google-sheets.about')</p>
@if($problem)<p class="note note-warn">{{ $problem }}</p>@endif
<div id="sheet"@if($working) data-refresh="4"@endif><div class="stack">
@if(!$problem)<div class="row">@if($working)<button class="btn" type="button" disabled aria-busy="true">@t('google-sheets.working')</button>
@else<form method="post" action="{{ url('/students/sheet') }}">@csrf<button class="btn">@t('google-sheets.sync')</button></form>@endif
<a class="btn btn-quiet" href="{{ \LitePlugin\GoogleSheets\Google::link() }}" target="_blank" rel="noopener">@icon('sheet')@t('google-sheets.open')</a></div>
<p class="muted small">@t('google-sheets.last') {{ $last ? when($last, 'short') : t('system.never') }}. @t($nightly ? 'google-sheets.nightly_on' : 'google-sheets.nightly_off')</p>@endif
@if(!$rows)<p class="empty">@t('google-sheets.no_log')</p>
@else<table class="table stackable"><thead><tr><th>@t('log.when')</th><th>@t('google-sheets.result')</th><th>@t('google-sheets.copied')</th><th>@t('log.by')</th></tr></thead><tbody>
@foreach($rows as $l)<tr><td class="nowrap num">{{ when($l['at'], 'short') }}</td>
<td data-label="@t('google-sheets.result')"><span class="tag {{ $l['ok'] ? 'tag-good' : 'tag-bad' }}">@t($l['ok'] ? 'google-sheets.ok' : 'google-sheets.failed')</span></td>
<td data-label="@t('google-sheets.copied')">{{ $l['message'] }}</td>
<td data-label="@t('log.by')">{{ $l['name'] ?? t('google-sheets.by_' . $l['source']) }}</td></tr>@endforeach
</tbody></table>@endif
</div></div>
@include('partials/pager', ['page' => $page, 'more' => $more, 'path' => '/students/sheet', 'query' => []])
</div>
