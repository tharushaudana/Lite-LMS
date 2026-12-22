<a class="crumb" href="{{ url('/courses/' . $c['id']) }}">@icon('back'){{ $c['code'] }}</a>
<div class="row between"><h1>@t('news.title')</h1>@if($staff)<a class="btn" href="{{ url("/courses/{$c['id']}/news/edit") }}">@icon('plus')@t('news.new')</a>@endif</div>
@if(!$news)<p class="empty">@t('news.none')</p>@endif
<div class="topics">
@foreach($news as $a)
<article class="topic has-items" id="n{{ $a['id'] }}"><h2>{{ $a['title'] }}</h2>
<p class="muted small">{{ when($a['created_at']) }}@if($a['author']), {{ $a['author'] }}@endif @if($staff)<a href="{{ url("/courses/{$c['id']}/news/edit", ['item' => $a['id']]) }}">@t('form.edit')</a>@endif</p>
<div class="text">{!! $a['body'] !!}</div>
@if($a['link'])<p class="row"><span></span><a class="btn btn-s" href="{{ str_starts_with($a['link'], '/') ? url($a['link']) : safe_url($a['link']) }}" rel="nofollow">@t('news.open')</a></p>@endif</article>
@endforeach
</div>
