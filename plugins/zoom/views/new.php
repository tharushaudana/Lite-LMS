<a class="crumb" href="{{ url('/zoom') }}">@icon('back')@t('zoom.nav')</a>
<div class="stack"><h1>@t('zoom.new')</h1>
@if(!$ready)<p class="note note-bad" role="alert">@t('zoom.not_set')</p>@endif
<form class="form" method="post" action="{{ url('/zoom/new') }}">@csrf
@if($error)<p class="note note-bad" role="alert">{{ $error }}</p>@endif
<div class="field"><label for="course">@t('students.course')</label><select id="course" name="course" data-switch="course" required>@foreach($courses as $id => $code)<option value="{{ $id }}"{!! $id === $d['course'] ? ' selected' : '' !!}>{{ $code }}</option>@endforeach</select></div>
@slot('zoom.fields', ['courses' => $courses, 'class' => null, 'post' => $post])
<div class="field"><label for="when">@t('zoom.when')</label><select id="when" name="when" data-switch="when"><option value="later">@t('zoom.when_later')</option><option value="now"{!! $d['when'] === 'now' ? ' selected' : '' !!}>@t('zoom.when_now')</option></select></div>
@include('zoom::fields', ['d' => $d, 'new' => true])
<label class="check"><input type="checkbox" name="announce" value="1"{!! $d['announce'] ? ' checked' : '' !!}><span>@t('zoom.announce')</span></label>
<button class="btn">@t('zoom.create')</button></form></div>
