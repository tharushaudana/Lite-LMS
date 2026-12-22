@php $live = $k['status'] === 'live'; @endphp
<div class="stack">
<section class="next{{ $live ? ' is-live' : '' }}"><div class="next-when">@if($live)<span class="next-time live-word">@t('next.live')</span>@else<span class="next-time num">{{ when($k['starts_at'], 'g:i') }}<small>{{ when($k['starts_at'], 'A') }}</small></span><span class="next-day">{{ day_label((int)$k['starts_at']) }}</span>@endif</div>
<h1 class="zoom-title">{{ $k['title'] }}</h1><p class="muted small">{{ $k['code'] }}, {{ \LitePlugin\Zoom\Classes::length((int)$k['minutes']) }}</p></section>
@if($k['notes'])<p class="zoom-notes">{{ $k['notes'] }}</p>@endif
<form class="form" method="post" action="{{ url('/guest/' . $k['guest_token']) }}">@csrf
@if($error)<p class="note note-bad" role="alert">@t($error)</p>@endif
<div class="field"><label for="name">@t('zoom.guest_name')</label><input id="name" name="name" value="{{ $name }}" minlength="2" maxlength="60" autocomplete="name" required{!! $error ? ' aria-invalid="true"' : '' !!}><p class="hint">@t('zoom.guest_name_help')</p></div>
<div class="sr" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
<button class="btn btn-lg{{ $live ? ' btn-live' : '' }}">@icon('video')@t('next.join')</button></form>
<p class="muted small">@t('zoom.guest_howto')</p></div>
