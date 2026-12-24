{{-- A class that cannot be joined now. $state: scheduled, not_listed, ended, cancelled, error, invalid --}}
<div class="stack">
@if($state === 'scheduled')<section class="next"><div class="next-when"><span class="next-time num">{{ when($k['starts_at'], 'g:i') }}<small>{{ when($k['starts_at'], 'A') }}</small></span><span class="next-day">{{ day_label((int)$k['starts_at']) }}</span></div>
<h1 class="zoom-title">{{ $k['title'] }}</h1><p class="muted small">{{ $k['code'] }}</p></section>
<p>@t('zoom.opens', ['when' => day_label($opens) . ', ' . when($opens, 'time')])</p><p class="muted small">@t('zoom.opens_help')<span class="sr" data-until="{{ $opens }}"></span></p>
@else<h1>{{ $k['title'] ?? t('zoom.guest_title') }}</h1>@if($k)<p class="muted">{{ $k['code'] }}, {{ when($k['starts_at'], 'D, j M, g:i A') }}</p>@endif
<p class="note {{ $state === 'ended' ? '' : 'note-warn' }}" role="status">@if($state === 'not_listed'){{ \Lite\App::filter('zoom.not_listed', t('zoom.join_not_listed'), $k) }}@else@t(['ended' => 'zoom.join_ended', 'cancelled' => 'zoom.join_cancelled', 'error' => 'zoom.join_error'][$state] ?? 'zoom.guest_invalid')@endif</p>
@if($state === 'error')<p><a class="btn" href="{{ url('/class/' . $k['id']) }}" rel="nofollow">@t('zoom.again')</a></p>@endif @endif
@if($back)<p><a class="btn btn-quiet" href="{{ url($back) }}">@t('zoom.to_course')</a></p>@endif
</div>
