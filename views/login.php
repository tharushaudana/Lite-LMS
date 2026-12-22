<h1>@t('login.title')</h1>
<form class="form" method="post" action="{{ url('/login') }}">
@csrf<input type="hidden" name="to" value="{{ $to }}">
@if($error)<p class="note note-bad" role="alert">{{ $error }}</p>@endif
<div class="field"><label for="l">@t('login.name')</label><input id="l" name="login" value="{{ $login }}" autocomplete="username" autocapitalize="none" spellcheck="false" required{!! $login === '' ? ' autofocus' : '' !!}><p class="hint">@t('login.name_hint')</p></div>
<div class="field"><label for="p">@t('login.password')</label><div class="pw"><input id="p" type="password" name="password" autocomplete="current-password" required{!! $login !== '' ? ' autofocus' : '' !!}><button type="button" class="link" data-show-password>@t('login.show')</button></div></div>
<button class="btn btn-lg">@t('login.button')</button>
<details><summary>@t('login.forgot')</summary><p>{{ \Lite\App::cfg('contact') ?: t('login.forgot_help') }}</p></details>
@slot('login.bottom')
</form>
