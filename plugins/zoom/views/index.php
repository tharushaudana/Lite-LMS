<div class="stack-l">
<div class="stack">
<div class="row between"><h1>@t('zoom.nav')</h1><a class="btn" href="{{ url('/zoom/new', $course ? ['course' => $course] : []) }}">@icon('plus')@t('zoom.new')</a></div>
@if(!$ready)<p class="note note-bad" role="alert">@t('zoom.not_set')</p>@endif
@if(count($courses) > 1)<form class="filters" method="get" action="{{ url('/zoom') }}"><select name="course" data-submit aria-label="@t('students.course')"><option value="">@t('students.all_courses')</option>@foreach($courses as $id => $code)<option value="{{ $id }}"{!! $id === $course ? ' selected' : '' !!}>{{ $code }}</option>@endforeach</select><noscript><button class="btn btn-quiet">@t('students.find')</button></noscript></form>@endif
</div>
<section><h2>@t('zoom.upcoming')</h2>
@if(!$open)<p class="empty">@t('zoom.none_upcoming')</p>@else
<ul class="items">@foreach($open as $k)@php $state = \LitePlugin\Zoom\Classes::state($k); $msg = \LitePlugin\Zoom\Classes::studentMessage($k); @endphp
<li class="row zoom-row"><a class="item grow" href="{{ url('/zoom/' . $k['id']) }}"><span class="zoom-at num"><b>{{ when($k['starts_at'], 'time') }}</b><span class="muted small">{{ day_label((int)$k['starts_at']) }}</span></span>
<span class="grow"><b>{{ $k['title'] }}</b><span class="muted small">{{ $k['code'] }}, {{ \LitePlugin\Zoom\Classes::length((int)$k['minutes']) }}, @if($k['audience_label'] !== ''){{ $k['audience_label'] }}, @endif @if($k['status'] === 'live')@t('zoom.online_now', ['n' => $k['online']])@else@t('zoom.links_ready', ['n' => $k['links'], 'of' => $k['students']])@endif</span></span></a>
<span class="row">@if($state !== 'scheduled')@include('zoom::tag', ['state' => $state])@endif<button type="button" class="btn btn-quiet btn-s" data-copy-text="{{ $msg }}" data-done="@t('form.copied')">@icon('copy')@t('students.copy')</button><a class="btn btn-wa btn-s" href="{{ \Lite\WhatsApp::link(null, $msg) }}" target="_blank" rel="noopener nofollow">@icon('chat')@t('zoom.share')</a></span></li>
@endforeach</ul>@endif</section>
<section><h2>@t('zoom.past')</h2>
@if(!$past)<p class="empty">@t('zoom.none_past')</p>@else
<table class="table stackable brief"><thead><tr><th>@t('zoom.when')</th><th>@t('zoom.class')</th><th>@t('zoom.att_title')</th><th>@t('zoom.recording')</th></tr></thead><tbody>
@foreach($past as $k)<tr><td class="nowrap num">{{ when($k['starts_at'], 'short') }}</td>
<td class="lead"><div><a href="{{ url('/zoom/' . $k['id']) }}"><b>{{ $k['title'] }}</b></a><br><span class="muted small">{{ $k['code'] }}</span></div></td>
<td>@if($k['status'] === 'cancelled')@include('zoom::tag', ['state' => 'cancelled'])@elseif(!empty($counts[$k['id']]['all']))<span class="num">@t('zoom.present_of', ['n' => $counts[$k['id']]['present'] ?? 0, 'of' => $counts[$k['id']]['all'] ?? 0])</span>@endif</td>
<td{!! $k['recs'] ? ' data-label="' . e(t('zoom.recording')) . '"' : '' !!}>@if($k['recs'])<span class="tag{{ $k['published'] ? ' tag-good' : ' tag-warn' }}">@t($k['published'] ? 'zoom.rec_published' : 'zoom.rec_draft')</span>@endif</td></tr>@endforeach
</tbody></table>
@include('partials/pager', ['page' => $page, 'more' => $more, 'path' => '/zoom', 'query' => array_filter(['course' => $course])])@endif</section>
</div>
