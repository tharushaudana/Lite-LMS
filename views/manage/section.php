<a class="crumb" href="{{ url('/courses/' . $c['id']) }}">@icon('back'){{ $c['code'] }}</a>
<h1>@t($s['id'] ? 'section.edit' : 'section.new')</h1>
<form class="form" method="post" action="{{ url("/courses/{$c['id']}/section") }}">@csrf<input type="hidden" name="section" value="{{ $s['id'] }}">
@if($error)<p class="note note-bad" role="alert">{{ $error }}</p>@endif
<div class="field"><label for="t">@t('form.title')</label><input id="t" name="title" value="{{ $s['title'] }}" maxlength="200" required></div>
<div class="field"><label for="b">@t('section.summary')</label><textarea id="b" name="summary" rows="7">{{ \Lite\Html::edit($s['summary']) }}</textarea><p class="hint">@t('form.text_hint')</p></div>
<label class="check"><input type="checkbox" name="visible" value="1"{!! $s['visible'] ? ' checked' : '' !!}><span>@t('form.visible')</span></label>
<div class="row"><button class="btn">@t('form.save')</button>@if($s['id'])<button class="btn btn-danger" name="delete" value="1" formnovalidate>@t('form.delete')</button>@endif</div></form>
