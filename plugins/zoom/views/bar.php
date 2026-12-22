@foreach($rows as $k)
<div class="livebar{{ $k['status'] === 'live' ? ' is-live' : '' }}"><span><b>@if($k['status'] === 'live')@t('next.live')@elseif($k['starts_at'] > time())<span data-until="{{ $k['starts_at'] }}">{{ when($k['starts_at'], 'time') }}</span>@else@t('zoom.starting')@endif</b> {{ $k['title'] }} <span class="muted code">{{ $k['code'] }}</span></span>
@if($staff)<a class="btn btn-quiet btn-s" href="{{ url('/zoom/' . $k['id']) }}">@t('next.manage')</a>@else<a class="btn btn-s{{ $k['status'] === 'live' ? ' btn-live' : '' }}" href="{{ url('/class/' . $k['id']) }}" rel="nofollow">@icon('video')@t('next.join')</a>@endif</div>
@endforeach
