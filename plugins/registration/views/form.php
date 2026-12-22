@php $first = array_key_first($errors); $langs = array_diff_key(\Lite\App::cfg('langs'), [$lang => 1]); @endphp
<div class="stack">
@if($langs)<p class="row small">@foreach($langs as $k => $n)<a href="{{ url('/register', ['lang' => $k]) }}" lang="{{ $k }}">{{ $n }}</a>@endforeach</p>@endif
<h1>@t('registration.title')</h1>
@if(!$courses)
<p>@t('registration.closed')</p>
<p><a class="btn btn-quiet" href="{{ url('/login') }}">@t('login.button')</a></p>
@else
<div class="stack-s">@foreach($intro as $l)<p>{{ $l }}</p>@endforeach</div>
@if($notice)<div class="note stack-s">@foreach($notice as $l)<p>{{ $l }}</p>@endforeach</div>@endif
<form class="form register" method="post" action="{{ url('/register', ['lang' => $lang]) }}">@csrf<input type="hidden" name="seen" value="{{ $d['seen'] }}">
@if($errors)<p class="note note-bad" role="alert">{{ $errors[''] ?? t('registration.check') }}</p>@endif
<div class="field"><label for="n">@t('registration.name')</label><input id="n" name="name" value="{{ $d['name'] }}" maxlength="100" autocomplete="name" required{!! isset($errors['name']) ? ' aria-invalid="true" aria-describedby="n-e"' : '' !!}{!! $first === 'name' ? ' autofocus' : '' !!}>
@if(isset($errors['name']))<p class="err" id="n-e">{{ $errors['name'] }}</p>@endif</div>
<div class="field"><label for="p">@t('registration.phone')</label><input id="p" type="tel" name="phone" value="{{ $d['phone'] }}" maxlength="30" autocomplete="tel" required aria-describedby="p-h{{ isset($errors['phone']) ? ' p-e' : '' }}"{!! isset($errors['phone']) ? ' aria-invalid="true"' : '' !!}{!! $first === 'phone' ? ' autofocus' : '' !!}>
@if(isset($errors['phone']))<p class="err" id="p-e">{{ $errors['phone'] }}</p>@endif<p class="hint" id="p-h">@t('registration.phone_hint')</p></div>
<fieldset><legend>@t($many ? 'registration.courses' : 'registration.course')</legend>
@foreach($courses as $id => $c)@php $k = 'registration.about.' . $c['code']; $about = t($k); @endphp<label class="check choice"><input type="{{ $many ? 'checkbox' : 'radio' }}" name="courses[]" value="{{ $id }}"{!! $many ? '' : ' required' !!}{!! in_array($id, $d['courses'], true) ? ' checked' : '' !!}><span><b>{{ $c['title'] }}</b><span class="muted small">{{ $about === $k ? $c['code'] : $about }}</span></span></label>@endforeach
@if(isset($errors['courses']))<div class="field"><p class="err">{{ $errors['courses'] }}</p></div>@endif</fieldset>
<fieldset><legend>@t('registration.agree_title')</legend>
<ul class="points small">@foreach($agreement as $l)<li>{{ $l }}</li>@endforeach</ul>
<label class="check"><input type="checkbox" name="agree" value="1" required><span>@t('registration.agree')</span></label>
@if(isset($errors['agree']))<div class="field"><p class="err">{{ $errors['agree'] }}</p></div>@endif</fieldset>
<div class="sr" aria-hidden="true"><label for="w">Website</label><input id="w" name="website" tabindex="-1" autocomplete="off"></div>
<button class="btn btn-lg">@t('registration.send')</button>
<p>@t('registration.have_account') <a href="{{ url('/login') }}">@t('login.button')</a></p>
</form>
@endif
</div>
