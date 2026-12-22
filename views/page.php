<a class="crumb" href="{{ url('/courses/' . $c['id']) }}#s{{ $i['section_id'] }}">@icon('back'){{ $c['code'] }}</a>
<article class="stack"><h1>{{ $i['title'] }}</h1><div class="text">{!! $i['body'] !!}</div></article>
