@php
$C = \LitePlugin\Zoom\Classes::class;
$allowed = array_filter($links, static fn($u) => $u['access'] === 'active' && $u['listed']);
$ready = count(array_filter($allowed, static fn($u) => $u['status'] === 'active'));
$waiting = count($cohosts) < count($wanted);
@endphp
<section class="stack-s"><h2>@t('zoom.for_students')</h2><p class="muted">@t('zoom.for_students_help')</p>
@include('zoom::message', ['id' => 'msg', 'text' => $C::studentMessage($k)])</section>
<div class="zoom-more" id="links"@if(($waiting || $ready < count($allowed)) && !$k['links_error']) data-refresh="3"@endif>
<details><summary>@t('zoom.links_ready', ['n' => $ready, 'of' => count($allowed)])@if($k['links_error']) <span class="tag tag-bad">@t('zoom.links_problem')</span>@endif</summary><div class="stack">
@if($k['links_error'])<p class="note note-bad">{{ $k['links_error'] }}</p>@endif
<p class="muted">@t('zoom.links_help')@if($k['audience'] !== '') @t('zoom.links_listed', ['list' => $k['audience_label']])@endif</p>
<form method="post" action="{{ url('/zoom/' . $k['id']) }}">@csrf<button class="btn btn-quiet" name="do" value="links">@t('zoom.links_make')</button></form>
@if($links)<table class="table stackable brief"><thead><tr><th>@t('students.student')</th><th>@t('zoom.link')</th><th>@t('zoom.opened')</th></tr></thead><tbody>
@foreach($links as $u)<tr><td class="lead"><div><a href="{{ url('/students/' . $u['id']) }}">{{ $u['name'] }}</a> <span class="muted small num">{{ $u['student_id'] }}</span></div></td>
<td class="res">@if($u['access'] !== 'active')<span class="tag tag-warn">@t('students.revoked')</span>@elseif(!$u['listed'])<span class="tag">@t('zoom.not_listed')</span>@elseif($u['status'] === 'active')<span class="tag tag-good">@t('zoom.link_ready')</span>@else<span class="tag">@t('zoom.link_waiting')</span>@endif</td>
<td data-label="@t('zoom.opened')" class="num small">{{ $u['clicks'] ? t('zoom.opened_last', ['n' => $u['clicks'], 'time' => when($u['last_click'], 'short')]) : '' }}</td></tr>@endforeach</tbody></table>@endif</div></details>
<details><summary>@t('zoom.guest_link')<span class="muted">, @t($k['guest_token'] ? 'zoom.on' : 'zoom.off')</span></summary><div class="stack">
<p class="muted">@t('zoom.guest_help')</p>
@if($k['guest_token'])@include('zoom::message', ['id' => 'guest', 'text' => $C::guestMessage($k)])
<div class="row"><form method="post" action="{{ url('/zoom/' . $k['id']) }}" data-confirm="@t('zoom.ask_guest_new')" data-yes="@t('zoom.guest_new')">@csrf<button class="btn btn-quiet btn-s" name="do" value="guest_new">@t('zoom.guest_new')</button></form>
<form method="post" action="{{ url('/zoom/' . $k['id']) }}" data-confirm="@t('zoom.ask_guest_off')" data-yes="@t('zoom.guest_off')">@csrf<button class="btn btn-danger btn-s" name="do" value="guest_off">@t('zoom.guest_off')</button></form></div>
@else<form method="post" action="{{ url('/zoom/' . $k['id']) }}">@csrf<button class="btn btn-quiet" name="do" value="guest_new">@t('zoom.guest_on')</button></form>@endif
@if($guests)<p class="small">@t('zoom.guest_count', ['n' => $guests])</p>@endif</div></details>
<details><summary>@t('zoom.cohosts')<span class="muted">, {{ count($cohosts) }}</span></summary><div class="stack">
<p class="muted">@t('zoom.cohosts_help')</p>
@foreach($cohosts as $i => $h)<section class="stack-s"><h3>{{ $h['name'] }}</h3>@include('zoom::message', ['id' => 'cohost' . $i, 'text' => $C::cohostMessage($k, $h)])</section>@endforeach
@if(!$wanted)<p>@t('zoom.cohosts_none')</p>@elseif($waiting && $k['links_error'])<p class="note note-bad">{{ $k['links_error'] }}</p>@elseif($waiting)<p>@t('zoom.cohosts_waiting')</p>@endif</div></details>
</div>
