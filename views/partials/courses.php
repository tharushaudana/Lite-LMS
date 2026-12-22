<ul class="courses">
@foreach($courses as $c)
<li><a class="course{{ $c['my_status'] === 'revoked' ? ' is-paused' : '' }}" href="{{ url('/courses/' . $c['id']) }}" data-likely>
  <div class="course-pic">@if($c['banner'])<img src="{{ url('/_build/' . $c['banner']) }}" alt="" loading="lazy" decoding="async" width="640" height="320">@else{{ $c['code'] }}@endif</div>
  <h3>{{ $c['title'] }}</h3>
  <p class="row small muted"><span>{{ $c['code'] }}</span>
  @if($c['my_status'] === 'revoked')<span class="tag tag-warn">@t('course.paused_tag')</span>@endif
  @if(!$c['visible'])<span class="tag">@t('course.hidden')</span>@endif</p>
</a></li>
@endforeach
</ul>
