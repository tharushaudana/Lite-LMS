<div class="stack-l">
@if($next)@include('partials/next', ['k' => $next])
@else<header><h1>@t('home.hello', ['name' => \Lite\Users::firstName($u)])</h1><p class="muted">@t($courses ? 'home.no_class' : 'home.no_course')</p></header>@endif
@if($later)
<section><h2>@t('home.later')</h2>
<ul class="items">@foreach($later as $k)<li><a class="item" href="{{ $k['manage_url'] ?? url('/courses/' . $k['course_id']) }}">@icon('clock')<span class="grow"><b>{{ $k['title'] }}</b><span class="muted small">{{ day_label($k['at']) }}, {{ when($k['at'], 'time') }}, {{ $k['code'] }}</span></span>@icon('next')</a></li>@endforeach</ul></section>
@endif
@if($todo)
<section><h2>@t('home.todo')</h2>
<ul class="items">@foreach($todo as $k)<li><a class="item" href="{{ $k['url'] }}">@icon($k['icon'])<b class="grow">{{ $k['text'] }}</b>@icon('next')</a></li>@endforeach</ul></section>
@endif
@if($courses)
<section class="stack"><h2>@t('home.courses')</h2>@include('partials/courses', ['courses' => array_slice($courses, 0, 6)])</section>
@endif
@if($feed)
<section><h2>@t('home.new')</h2>
<ul class="items">@foreach($feed as $f)<li><a class="item" href="{{ url($f['path']) }}"{!! in_array($f['icon'], ['file', 'link'], true) ? ' rel="nofollow"' : '' !!}>@icon($f['icon'])<span class="grow"><b>{{ $f['title'] }}</b><span class="muted small">{{ $f['code'] }}, {{ day_label($f['at']) }}</span></span>@icon('next')</a></li>@endforeach</ul></section>
@endif
</div>
