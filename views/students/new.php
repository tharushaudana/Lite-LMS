<a class="crumb" href="{{ url('/students') }}">@icon('back')@t('nav.students')</a>
<h1>@t('students.add')</h1>
<form class="form" method="post" action="{{ url('/students/new') }}">@csrf
@if($error)<p class="note note-bad" role="alert">{{ $error }}</p>@endif
<div class="field"><label for="n">@t('students.name')</label><input id="n" name="name" value="{{ $d['name'] }}" maxlength="100" required autofocus></div>
<div class="field"><label for="p">@t('students.phone')</label><input id="p" type="tel" name="phone" value="{{ $d['phone'] }}" required><p class="hint">@t('students.phone_hint')</p></div>
<fieldset><legend>@t('students.courses')</legend>@foreach($courses as $id => $code)<label class="check"><input type="checkbox" name="courses[]" value="{{ $id }}"{!! in_array($id, $d['courses'], true) ? ' checked' : '' !!}><span>{{ $code }}</span></label>@endforeach</fieldset>
<button class="btn">@t('students.create')</button></form>
