{{-- $k = class: at, until, live, title, code, url, manage_url, opens (when url appears) --}}
<section class="next{{ $k['live'] ? ' is-live' : '' }}" aria-label="@t('next.title')">
  <div class="next-when">
    @if($k['live'])<span class="next-time live-word">@t('next.live')</span>
    @else<span class="next-time num">{{ when($k['at'], 'g:i') }}<small>{{ when($k['at'], 'A') }}</small></span><span class="next-day">{{ day_label($k['at']) }}<span data-until="{{ $k['at'] }}" class="sr"></span></span>@endif
  </div>
  <p><b>{{ $k['title'] }}</b> <span class="muted">{{ $k['code'] }}</span></p>
  <div class="row">
    @if($k['url'])<a class="btn btn-lg{{ $k['live'] ? ' btn-live' : '' }}" href="{{ $k['url'] }}" rel="nofollow">@icon('video')@t('next.join')</a>
    @elseif(empty($k['manage_url']))<span class="muted">@t('next.join_opens')@if(($k['opens'] ?? 0) > time())<span data-reload="{{ $k['opens'] }}"></span>@endif</span>@endif
    @if(!empty($k['manage_url']))<a class="btn btn-quiet btn-lg" href="{{ $k['manage_url'] }}">@t('next.manage')</a>@endif
  </div>
</section>
