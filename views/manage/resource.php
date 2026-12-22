<a class="crumb" href="{{ url('/courses/' . $c['id']) }}">@icon('back'){{ $c['code'] }}</a>
<h1>@t($i['id'] ? 'resource.edit' : 'resource.new')</h1>
<form class="form" method="post" action="{{ url("/courses/{$c['id']}/resource") }}" enctype="multipart/form-data">@csrf<input type="hidden" name="item" value="{{ $i['id'] }}">
@if($error)<p class="note note-bad" role="alert">{{ $error }}</p>@endif
@if($i['id'])<input type="hidden" name="kind" value="{{ $i['kind'] }}">
@else<div class="field"><label for="k">@t('resource.kind')</label><select id="k" name="kind" data-switch="kind">@foreach(['file', 'deck', 'link', 'page'] as $k)<option value="{{ $k }}"{!! $k === $i['kind'] ? ' selected' : '' !!}>@t("resource.kind_$k")</option>@endforeach</select></div>@endif
<div class="field"><label for="t">@t('form.title')</label><input id="t" name="title" value="{{ $i['title'] }}" maxlength="200" required></div>
<div class="field"><label for="s">@t('resource.section')</label><select id="s" name="section">@foreach($sections as $id => $n)<option value="{{ $id }}"{!! $id === (int)$i['section_id'] ? ' selected' : '' !!}>{{ $n }}</option>@endforeach</select></div>
@if(!$i['id'] || in_array($i['kind'], ['file', 'deck'], true))<div class="field" data-when="kind:file deck"><label for="f">@t($file ? 'resource.replace' : 'resource.file')</label><input id="f" type="file" name="file"><p class="hint">@if($file){{ $file['entry'] }}, {{ bytes((int)$file['size']) }}. @endif@t('resource.file_hint', ['mb' => \Lite\App::cfg('upload_mb')])</p></div>@endif
@if(!$i['id'] || $i['kind'] === 'link')<div class="field" data-when="kind:link"><label for="u">@t('resource.link')</label><input id="u" type="url" name="url" value="{{ $i['url'] }}" placeholder="https://"></div>@endif
@if(!$i['id'] || $i['kind'] === 'page')<div class="field" data-when="kind:page"><label for="b">@t('resource.body')</label><textarea id="b" name="body" rows="12">{{ \Lite\Html::edit($i['body']) }}</textarea><p class="hint">@t('form.text_hint')</p></div>@endif
<label class="check"><input type="checkbox" name="visible" value="1"{!! $i['visible'] ? ' checked' : '' !!}><span>@t('form.visible')</span></label>
<button class="btn">@t('form.save')</button></form>
@if($i['id'])<hr><form method="post" action="{{ url("/courses/{$c['id']}/resource") }}" data-confirm="@t('resource.delete_ask', ['title' => $i['title']])" data-yes="@t('form.delete')">@csrf<input type="hidden" name="item" value="{{ $i['id'] }}"><input type="hidden" name="delete" value="1"><button class="btn btn-danger">@t('form.delete')</button></form>@endif
