<div class="stack">
<div class="row between"><h1>@t('nav.courses')</h1>@if(\Lite\Auth::isStaff())<a class="btn btn-quiet" href="{{ url('/courses/new') }}">@icon('plus')@t('course.new')</a>@endif</div>
@if($courses)@include('partials/courses', ['courses' => $courses])@else<p class="empty">@t('home.no_course')</p>@endif
</div>
