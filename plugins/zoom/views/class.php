<a class="crumb" href="{{ url('/zoom') }}">@icon('back')@t('zoom.nav')</a>
<div class="stack">
<section class="next{{ $state === 'live' ? ' is-live' : '' }}">
<div class="next-when">@if($state === 'live')<span class="next-time live-word">@t('next.live')</span><span class="next-day">@t('zoom.since', ['time' => when($k['started_at'] ?: $k['starts_at'], 'time')])</span>
@else<span class="next-time num">{{ when($k['starts_at'], 'g:i') }}<small>{{ when($k['starts_at'], 'A') }}</small></span><span class="next-day">{{ day_label((int)$k['starts_at']) }}</span>@endif</div>
<h1 class="zoom-title">{{ $k['title'] }}</h1>
<p class="muted small"><a href="{{ url('/courses/' . $k['course_id']) }}">{{ $k['code'] }}</a>, {{ \LitePlugin\Zoom\Classes::length((int)$k['minutes']) }}@if($k['status'] === 'ended' && $k['started_at']), @t('zoom.ran', ['from' => when($k['started_at'], 'time'), 'to' => when($k['ended_at'], 'time')])@endif, @t('zoom.meeting', ['id' => trim(chunk_split($k['meeting_id'], 3, ' '))]) @if($state !== 'live' && $state !== 'scheduled')@include('zoom::tag', ['state' => $state])@endif</p>
@if($k['audience_label'] !== '')<p class="zoom-for"><span class="tag">{{ $k['audience_label'] }}</span></p>@endif
@if($open)<div class="row"><form method="post" action="{{ url('/zoom/' . $k['id']) }}" target="_blank">@csrf<button class="btn btn-lg" name="do" value="start">@icon('video')@t('zoom.start')</button></form><span class="muted small zoom-hint">@t('zoom.start_hint')</span></div>@endif
</section>
@if($practice)<p class="note note-warn">@t('zoom.practice_note')</p>@endif
@if($tabs)<nav class="tabs" aria-label="{{ $k['title'] }}">@foreach($tabs as $x)<a href="{{ url('/zoom/' . $k['id'], ['tab' => $x]) }}"{!! $x === $tab ? ' aria-current="page"' : '' !!}>@t("zoom.tab_$x")</a>@endforeach</nav>@endif
@if($tab === 'invite')@include('zoom::invite', ['k' => $k, 'links' => $links, 'guests' => $guests, 'cohosts' => $cohosts, 'wanted' => $wanted])
@elseif($tab === 'attendance')@include('zoom::attendance', ['k' => $k, 'a' => $a])
@elseif($tab === 'recordings')@include('zoom::class-recordings', ['k' => $k, 'recs' => $recs])
@elseif($tab === 'change')
<form class="form" method="post" action="{{ url("/zoom/{$k['id']}/edit") }}">@csrf@include('zoom::fields', ['d' => $k, 'new' => false])
@slot('zoom.fields', ['courses' => [$k['course_id'] => $k['code']], 'class' => $k, 'post' => []])
@if($k['announcement_id'])<p class="muted small">@t('zoom.change_news')</p>@endif<button class="btn">@t('form.save')</button></form>
<div class="zoom-more stack">
@if($k['starts_at'] < time())<form class="row" method="post" action="{{ url('/zoom/' . $k['id']) }}" data-confirm="@t('zoom.ask_end')" data-yes="@t('zoom.end')">@csrf<button class="btn btn-quiet" name="do" value="end">@t('zoom.end')</button><span class="muted small">@t('zoom.end_hint')</span></form>@endif
<form class="stack-s" method="post" action="{{ url('/zoom/' . $k['id']) }}" data-confirm="@t('zoom.ask_cancel', ['title' => $k['title']])" data-yes="@t('zoom.cancel')">@csrf<label class="check"><input type="checkbox" name="announce" value="1" checked><span>@t('zoom.cancel_news')</span></label><button class="btn btn-danger" name="do" value="cancel">@t('zoom.cancel')</button></form></div>
@else<p class="empty">@t('zoom.is_cancelled')</p>@endif
</div>
