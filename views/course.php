<a class="crumb" href="{{ url('/courses') }}">@icon('back')@t('nav.courses')</a>
<header class="course-head"><p class="muted">{{ $c['code'] }}@if(!$c['visible']) <span class="tag">@t('course.hidden')</span>@endif</p>
<h1>{{ $c['title'] }}</h1>
@if($staff)<p><a class="btn btn-quiet btn-s" href="{{ url("/courses/{$c['id']}/edit") }}">@icon('edit')@t('course.edit')</a></p>@endif</header>
@if($next)<div class="course-next">@include('partials/next', ['k' => $next])</div>@endif
<div class="split" id="content">
@slot('course.side', ['course' => $c, 'staff' => $staff])
<div class="split-main stack-l">
  @if($c['summary'])@php [$lead, $rest] = split_lead($c['summary'], 200); @endphp<div>@include('partials/text', ['lead' => $lead, 'rest' => $rest, 'more' => t('course.about')])</div>@endif
  <ol class="topics">
  @foreach($sections as $n => $s)
    @php $list = $items[$s['id']] ?? []; @endphp
    <li class="topic{{ $list ? ' has-items' : '' }}" id="s{{ $s['id'] }}">
      <div class="row between"><h2>{{ $s['title'] }}@if(!$s['visible']) <span class="tag">@t('course.hidden')</span>@endif</h2>
      @if($staff)<div class="row">@include('manage/move', ['c' => $c, 'what' => 'section', 'row' => $s['id'], 'first' => $n === 0, 'last' => $n === count($sections) - 1])<a class="btn btn-quiet btn-s" href="{{ url("/courses/{$c['id']}/section", ['section' => $s['id']]) }}">@t('form.edit')</a></div>@endif</div>
      @php [$lead, $rest] = split_lead((string)$s['summary']); @endphp
      @if($lead !== '')<div class="text muted">{!! $lead !!}</div>@endif
      @if($list)<ul class="items">
      @foreach($list as $k => $i)<li class="row">
        <a class="item grow{{ $i['visible'] ? '' : ' is-off' }}" href="{{ url('/open/' . $i['id']) }}"{!! $i['kind'] === 'link' ? ' target="_blank" rel="noopener nofollow"' : ($i['kind'] === 'file' ? ' rel="nofollow"' : '') !!}>@icon($i['kind'])
          <span class="grow"><b>{{ $i['title'] }}</b><span class="muted small">@t('kind.' . $i['kind'])@if($i['kind'] === 'file' && $i['size']) {{ strtoupper(pathinfo((string)$i['entry'], PATHINFO_EXTENSION)) }}, {{ bytes((int)$i['size']) }}@endif</span></span>
          @if(!$i['visible'])<span class="tag">@t('course.hidden')</span>@elseif($i['seen_at'])<span class="muted small row">@icon('check')@t('course.opened')</span>@elseif(!$staff)<span class="tag tag-good">@t('course.unopened')</span>@endif</a>
        @if($staff)@include('manage/move', ['c' => $c, 'what' => 'resource', 'row' => $i['id'], 'first' => $k === 0, 'last' => $k === count($list) - 1])<a class="btn btn-quiet btn-s" href="{{ url("/courses/{$c['id']}/resource", ['item' => $i['id']]) }}">@t('form.edit')</a>@endif
      </li>@endforeach</ul>@endif
      @if($rest !== '')@include('partials/text', ['lead' => '', 'rest' => $rest, 'more' => t('course.covers'), 'muted' => true])@endif
      @if($staff)<p><a class="btn btn-quiet btn-s" href="{{ url("/courses/{$c['id']}/resource", ['section' => $s['id']]) }}">@icon('plus')@t('resource.new')</a></p>@endif
    </li>
  @endforeach
  </ol>
  @if($staff)<p><a class="btn btn-quiet" href="{{ url("/courses/{$c['id']}/section") }}">@icon('plus')@t('section.new')</a></p>
  @elseif(!$sections)<p class="empty">@t('course.empty')</p>@endif
</div>
<section class="split-side"><div class="row between"><h3>@t('news.title')</h3>@if($staff)<a class="small" href="{{ url("/courses/{$c['id']}/news/edit") }}">@t('news.new')</a>@endif</div>
  @if($news)<ul class="items">@foreach($news as $a)<li><a class="item" href="{{ url("/courses/{$c['id']}/news") }}#n{{ $a['id'] }}"><span class="grow"><b>{{ $a['title'] }}</b><span class="muted small">{{ day_label((int)$a['created_at']) }}</span></span></a></li>@endforeach</ul>
  <p class="small"><a href="{{ url("/courses/{$c['id']}/news") }}">@t('news.all')</a></p>@else<p class="muted small">@t('news.none')</p>@endif</section>
</div>
