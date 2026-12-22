<a class="crumb" href="{{ url("/courses/{$c['id']}/news") }}">@icon('back')@t('news.title')</a>
<h1>@t($a['id'] ? 'news.edit' : 'news.new')</h1>
<form class="form" method="post" action="{{ url("/courses/{$c['id']}/news") }}">@csrf<input type="hidden" name="item" value="{{ $a['id'] }}">
@if($error)<p class="note note-bad" role="alert">{{ $error }}</p>@endif
<div class="field"><label for="t">@t('form.title')</label><input id="t" name="title" value="{{ $a['title'] }}" maxlength="200" required></div>
<div class="field"><label for="b">@t('news.body')</label><textarea id="b" name="body" rows="10">{{ \Lite\Html::edit($a['body']) }}</textarea><p class="hint">@t('form.text_hint')</p></div>
<div class="row"><button class="btn">@t('news.publish')</button>@if($a['id'])<button class="btn btn-danger" name="delete" value="1" formnovalidate>@t('form.delete')</button>@endif</div></form>
