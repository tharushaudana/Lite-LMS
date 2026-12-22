<a class="crumb" href="{{ url($c['id'] ? '/courses/' . $c['id'] : '/courses') }}">@icon('back')@t('nav.courses')</a>
<h1>@t($c['id'] ? 'course.edit' : 'course.new')</h1>
<form class="form" method="post" action="{{ url('/courses/save') }}" enctype="multipart/form-data">@csrf<input type="hidden" name="course_id" value="{{ $c['id'] }}">
@if($error)<p class="note note-bad" role="alert">{{ $error }}</p>@endif
<div class="field"><label for="code">@t('course.code')</label><input id="code" name="code" value="{{ $c['code'] }}" maxlength="30" required><p class="hint">@t('course.code_hint')</p></div>
<div class="field"><label for="title">@t('form.title')</label><input id="title" name="title" value="{{ $c['title'] }}" maxlength="200" required></div>
<div class="field"><label for="sum">@t('course.summary')</label><textarea id="sum" name="summary" rows="6">{{ \Lite\Html::edit($c['summary']) }}</textarea><p class="hint">@t('form.text_hint')</p></div>
<div class="field"><label for="banner">@t('course.banner')</label><input id="banner" type="file" name="banner" accept="image/jpeg,image/png,image/webp"><p class="hint">@t('course.banner_hint')</p></div>
<label class="check"><input type="checkbox" name="visible" value="1"{!! $c['visible'] ? ' checked' : '' !!}><span>@t('course.visible')</span></label>
<button class="btn">@t('form.save')</button></form>
@if($c['id'] && \Lite\Auth::atLeast('admin'))<hr><form method="post" action="{{ url("/courses/{$c['id']}/delete") }}" data-confirm="@t('course.delete_ask', ['course' => $c['code']])" data-word="DELETE" data-word-label="@t('form.type_delete')" data-yes="@t('form.delete')">@csrf<button class="btn btn-danger">@t('course.delete')</button></form>@endif
